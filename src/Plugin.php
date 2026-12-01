<?php
/**
 * Wires the plugin's services into WordPress.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms;

use CraftRoq\CRForms\Admin\Admin;
use CraftRoq\CRForms\Block\Block;
use CraftRoq\CRForms\Entries\EntryRepository;
use CraftRoq\CRForms\Entries\Retention;
use CraftRoq\CRForms\Fields\Registry;
use CraftRoq\CRForms\Forms\FormRepository;
use CraftRoq\CRForms\Forms\FormSanitizer;
use CraftRoq\CRForms\Forms\Templates;
use CraftRoq\CRForms\Frontend\Preview;
use CraftRoq\CRForms\Frontend\Renderer;
use CraftRoq\CRForms\Notifications\Mailer;
use CraftRoq\CRForms\Notifications\SmartTags;
use CraftRoq\CRForms\Privacy\Privacy;
use CraftRoq\CRForms\Rest\FormsController;
use CraftRoq\CRForms\Spam\Captcha;
use CraftRoq\CRForms\Submission\Handler;
use CraftRoq\CRForms\Uploads\Uploads;
use CraftRoq\CRForms\Notifications\Smtp;

defined( 'ABSPATH' ) || exit;

/**
 * Service container and hook registration.
 */
final class Plugin {

	private static ?Plugin $instance = null;

	private Settings $settings;
	private Registry $fields;
	private FormRepository $forms;
	private EntryRepository $entries;
	private Templates $templates;
	private SmartTags $smart_tags;
	private Captcha $captcha;
	private Renderer $renderer;
	private Handler $handler;
	private FormSanitizer $sanitizer;
	private Uploads $uploads;

	/**
	 * Builds the services. Use boot() rather than calling this directly.
	 *
	 * @param string $file Main plugin file.
	 */
	private function __construct( private string $file ) {
		global $wpdb;

		$this->settings   = new Settings();
		$this->fields     = new Registry();
		$this->forms      = new FormRepository( $wpdb );
		$this->entries    = new EntryRepository( $wpdb );
		$this->templates  = new Templates();
		$this->smart_tags = new SmartTags( $this->fields );
		$this->captcha    = new Captcha( $this->settings );
		$this->sanitizer  = new FormSanitizer( $this->fields );
		$this->renderer   = new Renderer( $this );
		$this->handler    = new Handler( $this );
		$this->uploads    = new Uploads();
	}

	/**
	 * Creates the instance and registers hooks. Safe to call more than once.
	 *
	 * @param string $file Main plugin file.
	 */
	public static function boot( string $file ): self {
		if ( null === self::$instance ) {
			self::$instance = new self( $file );
			self::$instance->register();
		}

		return self::$instance;
	}

	/**
	 * The running instance, or null before boot().
	 */
	public static function instance(): ?self {
		return self::$instance;
	}

	/**
	 * Hooks everything up.
	 */
	private function register(): void {
		global $wpdb;

		( new Installer( $wpdb ) )->maybe_upgrade();
		EntryRepository::register_meta_table();

		// Cached settings and the CAPTCHA provider go stale when the option changes.
		$flush = function (): void {
			$this->settings->flush();
			$this->captcha->flush();
		};
		foreach ( array( 'add_option_', 'update_option_', 'delete_option_' ) as $hook ) {
			add_action( $hook . Settings::OPTION, $flush, 1, 0 );
		}

		add_action( 'init', array( $this, 'register_fields' ), 5 );

		$this->renderer->register();
		$this->handler->register();
		( new Mailer( $this ) )->register();
		( new Smtp( $this->settings ) )->register();
		( new Calculations\Calculations() )->register();
		$this->uploads->register( $this );
		( new Preview( $this ) )->register();
		( new Block( $this ) )->register();
		( new Retention( $this->entries, $this->settings ) )->register();
		( new Privacy( $this ) )->register();
		( new Drafts\SaveResume( $this ) )->register();
		( new Spam\SiteCaptcha( $this ) )->register();

		add_action(
			'rest_api_init',
			function (): void {
				( new FormsController( $this ) )->register_routes();
			}
		);

		if ( is_admin() ) {
			( new Admin( $this ) )->register();
		}

		/**
		 * Fires once CraftRoq Forms has loaded. Add-ons hook in here.
		 *
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'crforms_loaded', $this );
	}


	/**
	 * Registers the built-in field types, then lets add-ons register theirs.
	 */
	public function register_fields(): void {
		$this->fields->register_defaults( $this->uploads );

		/**
		 * Fires when field types are registered.
		 *
		 * @param Registry $registry Field type registry.
		 */
		do_action( 'crforms_register_fields', $this->fields );
	}

	/**
	 * URL of a file inside the plugin.
	 *
	 * @param string $path Path relative to the plugin root.
	 */
	public function url( string $path = '' ): string {
		return plugins_url( $path, $this->file );
	}

	/**
	 * Absolute path of a file inside the plugin.
	 *
	 * @param string $path Path relative to the plugin root.
	 */
	public function path( string $path = '' ): string {
		return dirname( $this->file ) . '/' . ltrim( $path, '/' );
	}

	/**
	 * Main plugin file.
	 */
	public function file(): string {
		return $this->file;
	}

	/**
	 * Renders a template from the templates directory.
	 *
	 * @param string               $template Template path without extension, e.g. 'admin/forms'.
	 * @param array<string, mixed> $vars     Variables made available to the template.
	 */
	public function template( string $template, array $vars = array() ): void {
		$file = $this->path( 'templates/' . $template . '.php' );

		if ( ! is_readable( $file ) ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Templates receive a known, internal set of variables.
		extract( $vars, EXTR_SKIP );
		require $file;
	}

	/**
	 * Global settings.
	 */
	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * Field type registry.
	 */
	public function fields(): Registry {
		return $this->fields;
	}

	/**
	 * Form storage.
	 */
	public function forms(): FormRepository {
		return $this->forms;
	}

	/**
	 * Entry storage.
	 */
	public function entries(): EntryRepository {
		return $this->entries;
	}

	/**
	 * Form templates.
	 */
	public function templates(): Templates {
		return $this->templates;
	}

	/**
	 * Smart tag replacement.
	 */
	public function smart_tags(): SmartTags {
		return $this->smart_tags;
	}

	/**
	 * CAPTCHA providers.
	 */
	public function captcha(): Captcha {
		return $this->captcha;
	}

	/**
	 * Front-end form renderer.
	 */
	public function renderer(): Renderer {
		return $this->renderer;
	}

	/**
	 * Submission handler.
	 */
	public function handler(): Handler {
		return $this->handler;
	}

	/**
	 * Storage for uploaded files and signatures.
	 */
	public function uploads(): Uploads {
		return $this->uploads;
	}

	/**
	 * Cleans form definitions sent by the builder or an import.
	 */
	public function sanitizer(): FormSanitizer {
		return $this->sanitizer;
	}
}
