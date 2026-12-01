<?php
/**
 * Admin screens.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Admin;

use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Forms\SettingsSchema;
use CraftRoq\CRForms\Frontend\Preview;
use CraftRoq\CRForms\Plugin;
use CraftRoq\CRForms\Rest\FormsController;

defined( 'ABSPATH' ) || exit;

/**
 * Menus, page routing, assets and notices.
 */
final class Admin {

	/**
	 * Hook suffixes of the plugin's pages.
	 *
	 * @var array<string, string>
	 */
	private array $pages = array();

	private ReviewNotice $review_notice;

	/**
	 * Unread entries, counted once per request for the menu and the header.
	 */
	private int $unread = 0;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {
		$this->review_notice = new ReviewNotice( $plugin );
	}

	/**
	 * Hooks the admin.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_action( 'in_admin_header', array( $this, 'header' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( $this->plugin->file() ), array( $this, 'action_links' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );

		foreach ( array( 'crforms_forms_per_page', 'crforms_entries_per_page' ) as $option ) {
			add_filter( "set_screen_option_{$option}", fn( $keep, $name, $value ) => min( 200, max( 1, (int) $value ) ), 10, 3 );
		}

		( new Actions( $this->plugin ) )->register();
		$this->review_notice->register();
		( new DashboardWidget( $this->plugin ) )->register();
	}

	/**
	 * Adds the menu and sub-pages.
	 */
	public function menu(): void {
		$cap          = crforms_capability();
		$this->unread = current_user_can( $cap ) ? $this->plugin->entries()->unread_count() : 0;

		$this->pages['forms'] = (string) add_menu_page(
			__( 'CraftRoq Forms', 'craftroq-forms' ),
			__( 'CraftRoq Forms', 'craftroq-forms' ),
			$cap,
			'craftroq-forms',
			array( $this, 'forms_page' ),
			$this->menu_icon(),
			30
		);

		$this->pages['forms_sub'] = (string) add_submenu_page( 'craftroq-forms', __( 'All Forms', 'craftroq-forms' ), __( 'All Forms', 'craftroq-forms' ), $cap, 'craftroq-forms', array( $this, 'forms_page' ) );
		$this->pages['new']       = (string) add_submenu_page( 'craftroq-forms', __( 'Add New Form', 'craftroq-forms' ), __( 'Add New', 'craftroq-forms' ), $cap, 'craftroq-forms-new', array( $this, 'new_page' ) );
		$this->pages['entries']   = (string) add_submenu_page( 'craftroq-forms', __( 'Entries', 'craftroq-forms' ), __( 'Entries', 'craftroq-forms' ), $cap, 'craftroq-forms-entries', array( $this, 'entries_page' ) );
		$this->pages['settings']  = (string) add_submenu_page( 'craftroq-forms', __( 'Settings', 'craftroq-forms' ), __( 'Settings', 'craftroq-forms' ), $cap, 'craftroq-forms-settings', array( $this, 'settings_page' ) );
		$this->pages['tools']     = (string) add_submenu_page( 'craftroq-forms', __( 'Import & Export', 'craftroq-forms' ), __( 'Import & Export', 'craftroq-forms' ), $cap, 'craftroq-forms-tools', array( $this, 'tools_page' ) );

		if ( ! crforms_is_pro() ) {
			$this->pages['upgrade'] = (string) add_submenu_page( 'craftroq-forms', __( 'Upgrade to Pro', 'craftroq-forms' ), '<span class="crforms-upgrade-link">' . esc_html__( 'Upgrade to Pro', 'craftroq-forms' ) . '</span>', $cap, 'craftroq-forms-upgrade', array( $this, 'upgrade_page' ) );
		}

		$this->menu_counts();

		add_action( 'load-' . $this->pages['forms'], array( $this, 'load_forms_page' ) );
		add_action( 'load-' . $this->pages['entries'], array( $this, 'load_entries_page' ) );
	}

	/**
	 * Puts the unread count on Entries and a dot on the top-level item.
	 *
	 * The count is added after registering: WordPress builds every sub-page's screen ID from the
	 * menu title, so text in the title would change those IDs whenever the count changes. It is
	 * also run again when viewing an entry marks it read, after the menu was registered.
	 */
	private function menu_counts(): void {
		global $menu, $submenu;

		$unread = $this->unread;
		$badge  = $unread > 0 ? sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>', $unread, number_format_i18n( $unread ) ) : '';

		// The name leaves no room for a count beside it, so the top level shows a dot; the count is on Entries.
		$dot = $unread > 0 ? sprintf(
			' <span class="crforms-menu-dot"><span class="screen-reader-text">%s</span></span>',
			/* translators: %s: number of unread entries */
			esc_html( sprintf( _n( '%s unread entry', '%s unread entries', $unread, 'craftroq-forms' ), number_format_i18n( $unread ) ) )
		) : '';

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Sets the unread count in the menu titles.
		foreach ( (array) $menu as $index => $item ) {
			if ( 'craftroq-forms' === ( $item[2] ?? '' ) ) {
				$menu[ $index ][0] = __( 'CraftRoq Forms', 'craftroq-forms' ) . $dot;
			}
		}
		foreach ( (array) ( $submenu['craftroq-forms'] ?? array() ) as $index => $item ) {
			if ( 'craftroq-forms-entries' === ( $item[2] ?? '' ) ) {
				$submenu['craftroq-forms'][ $index ][0] = __( 'Entries', 'craftroq-forms' ) . $badge;
			}
		}
		// phpcs:enable
	}

	/**
	 * Menu icon as an SVG data URI so it takes the admin colour scheme.
	 */
	private function menu_icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M4 2h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm1 3v2h10V5H5zm0 4v2h10V9H5zm0 4v2h6v-2H5z"/></svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Data URI for the menu icon.
	}

	/**
	 * Whether the current screen is one of the plugin's.
	 */
	private function is_plugin_screen(): bool {
		$screen = get_current_screen();

		return $screen && in_array( $screen->id, $this->pages, true );
	}

	/**
	 * Whether the builder is open.
	 */
	private function is_builder(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only.
		return isset( $_GET['page'], $_GET['action'] ) && 'craftroq-forms' === $_GET['page'] && 'edit' === $_GET['action'];
	}

	/**
	 * Brand bar above the plugin's screens. Printed before the screen options
	 * so the two do not overlap. The builder has its own top bar.
	 */
	public function header(): void {
		if ( ! $this->is_plugin_screen() || $this->is_builder() ) {
			return;
		}

		$screen  = get_current_screen();
		$current = $screen ? (string) array_search( $screen->id, $this->pages, true ) : '';

		$this->plugin->template(
			'admin/header',
			array(
				'current' => 'forms_sub' === $current ? 'forms' : $current,
				'unread'  => $this->unread,
			)
		);
	}

	/**
	 * Body classes for the plugin's screens.
	 *
	 * @param string $classes Classes.
	 */
	public function body_class( string $classes ): string {
		if ( $this->is_plugin_screen() ) {
			$classes .= ' crforms-admin';
		}
		if ( $this->is_builder() ) {
			$classes .= ' crforms-builder-screen';
		}

		return $classes;
	}

	/**
	 * Enqueues admin assets.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( string $hook ): void {
		wp_enqueue_style( 'crforms-admin-menu', $this->plugin->url( 'assets/css/admin-menu.css' ), array(), CRFORMS_VERSION );

		if ( ! in_array( $hook, $this->pages, true ) ) {
			return;
		}

		wp_enqueue_style( 'crforms-admin', $this->plugin->url( 'assets/css/admin.css' ), array(), CRFORMS_VERSION );
		wp_enqueue_script( 'crforms-admin', $this->plugin->url( 'assets/js/admin.js' ), array(), CRFORMS_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script(
			'crforms-admin',
			'window.crformsAdmin = ' . wp_json_encode(
				array(
					'copied'             => __( 'Copied!', 'craftroq-forms' ),
					'confirmDelete'      => __( 'Delete permanently? This cannot be undone.', 'craftroq-forms' ),
					/* translators: 1: number of forms, 2: number of entries */
					'confirmDeleteForms' => __( 'Delete the selected forms (%1$s) and their entries (%2$s) permanently? This cannot be undone.', 'craftroq-forms' ),
				)
			) . ';',
			'before'
		);

		if ( $this->is_builder() ) {
			$this->builder_assets();
		}
	}

	/**
	 * Enqueues the builder and hands it the form and the field types.
	 */
	private function builder_assets(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only.
		$form = $this->plugin->forms()->find( isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0 );

		if ( ! $form ) {
			return;
		}

		wp_enqueue_style( 'crforms-builder', $this->plugin->url( 'assets/css/builder.css' ), array( 'crforms-admin', 'dashicons' ), CRFORMS_VERSION );
		wp_enqueue_script(
			'crforms-builder',
			$this->plugin->url( 'assets/js/builder.js' ),
			array( 'jquery', 'jquery-ui-sortable', 'jquery-ui-draggable', 'wp-api-fetch', 'wp-i18n' ),
			CRFORMS_VERSION,
			array( 'in_footer' => true )
		);
		wp_set_script_translations( 'crforms-builder', 'craftroq-forms' );

		wp_add_inline_script( 'crforms-builder', 'window.crformsBuilderData = ' . wp_json_encode( $this->builder_data( $form ) ) . ';', 'before' );

		/**
		 * Fires after the builder's assets are enqueued. Add-ons enqueue
		 * scripts that depend on 'crforms-builder' here.
		 *
		 * @param Form $form Form being edited.
		 */
		do_action( 'crforms_builder_enqueue', $form );
	}

	/**
	 * Everything the builder script needs.
	 *
	 * @param Form $form Form.
	 * @return array<string, mixed>
	 */
	private function builder_data( Form $form ): array {
		$types = array();
		foreach ( $this->plugin->fields()->all() as $type ) {
			$types[ $type->type() ] = $type->builder_config();
		}

		$pages = array();
		foreach ( $this->confirmation_pages( (int) ( $form->settings['confirmation_page'] ?? 0 ) ) as $page ) {
			$pages[] = array(
				'id'    => (int) $page->ID,
				'title' => '' !== $page->post_title ? $page->post_title : '#' . $page->ID,
			);
		}

		/**
		 * Filters the tabs of the field options panel.
		 *
		 * @param array<string, string> $tabs Tab key => label.
		 */
		$field_tabs = (array) apply_filters(
			'crforms_builder_field_tabs',
			array(
				'general'  => __( 'General', 'craftroq-forms' ),
				'advanced' => __( 'Advanced', 'craftroq-forms' ),
			)
		);

		// Option maps become lists: JavaScript reorders numeric object keys.
		foreach ( $types as $key => $config ) {
			$types[ $key ]['controls'] = $this->option_lists( $config['controls'] );
		}

		$sections = SettingsSchema::sections();
		foreach ( $sections as $key => $section ) {
			if ( isset( $section['controls'] ) ) {
				$sections[ $key ]['controls'] = $this->option_lists( (array) $section['controls'] );
			}
		}

		$data = array(
			'form'             => $form->to_array(),
			'fieldTypes'       => $types,
			'icons'            => Icons::all(),
			'groups'           => array(
				'standard' => __( 'Standard fields', 'craftroq-forms' ),
				'fancy'    => __( 'Advanced fields', 'craftroq-forms' ),
				'pricing'  => __( 'Pricing & calculations', 'craftroq-forms' ),
				'layout'   => __( 'Layout', 'craftroq-forms' ),
			),
			'fieldTabs'        => $field_tabs,
			'settingsSections' => $sections,
			'smartTags'        => array(
				'entry'  => $this->plugin->smart_tags()->available( 'entry' ),
				'render' => $this->plugin->smart_tags()->available( 'render' ),
			),
			'pages'            => $pages,
			'restPath'         => '/' . FormsController::NAMESPACE . '/forms/' . $form->id,
			'previewUrl'       => Preview::url( $form->id ),
			'formsUrl'         => admin_url( 'admin.php?page=craftroq-forms' ),
			'entriesUrl'       => admin_url( 'admin.php?page=craftroq-forms-entries&form_id=' . $form->id ),
			'settingsUrl'      => admin_url( 'admin.php?page=craftroq-forms-settings&tab=spam' ),
			'upgradeUrl'       => CRFORMS_PRO_URL,
			'isPro'            => crforms_is_pro(),
			'captchaProvider'  => $this->plugin->captcha()->provider(),
			'currency'         => \CraftRoq\CRForms\Payments\Currency::config(),
		);

		/**
		 * Filters the data handed to the builder script.
		 *
		 * @param array<string, mixed> $data Builder data.
		 * @param Form                 $form Form.
		 */
		return (array) apply_filters( 'crforms_builder_data', $data, $form );
	}

	/**
	 * Published pages for the confirmation page picker, by title, at most 500. The page the
	 * form already points at is always included.
	 *
	 * @param int $selected Page the form redirects to, or 0.
	 * @return object[] Rows with ID and post_title.
	 */
	private function confirmation_pages( int $selected ): array {
		global $wpdb;

		// Only ID and title: get_pages() would load every page in full.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$pages = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM %i WHERE post_type = 'page' AND post_status = 'publish' ORDER BY post_title ASC LIMIT %d", $wpdb->posts, 500 ) );

		if ( $selected > 0 && ! in_array( (string) $selected, array_column( $pages, 'ID' ), true ) ) {
			$page = get_post( $selected );
			if ( $page && 'page' === $page->post_type ) {
				array_unshift(
					$pages,
					(object) array(
						'ID'         => (string) $page->ID,
						'post_title' => $page->post_title,
					)
				);
			}
		}

		return $pages;
	}

	/**
	 * Turns 'options' maps into ordered lists of value/label pairs, recursively.
	 *
	 * @param array<string, array<string, mixed>> $controls Controls.
	 * @return array<string, array<string, mixed>>
	 */
	private function option_lists( array $controls ): array {
		foreach ( $controls as $key => $control ) {
			if ( isset( $control['options'] ) && is_array( $control['options'] ) ) {
				$list = array();
				foreach ( $control['options'] as $value => $label ) {
					$list[] = array(
						'value' => (string) $value,
						'label' => (string) $label,
					);
				}
				$controls[ $key ]['options'] = $list;
			}
			if ( isset( $control['controls'] ) && is_array( $control['controls'] ) ) {
				$controls[ $key ]['controls'] = $this->option_lists( $control['controls'] );
			}
		}

		return $controls;
	}

	/**
	 * Runs before the forms screen prints: list table bulk actions and screen options.
	 */
	public function load_forms_page(): void {
		if ( $this->is_builder() ) {
			return;
		}

		add_screen_option(
			'per_page',
			array(
				'default' => 20,
				'option'  => 'crforms_forms_per_page',
			)
		);
		( new FormsTable( $this->plugin ) )->process_bulk_action();
	}

	/**
	 * Runs before the entries screen prints.
	 */
	public function load_entries_page(): void {
		// Mark the entry read before anything prints, so the menu and header counts leave it out.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only.
		$entry = isset( $_GET['entry_id'] ) ? $this->plugin->entries()->find( absint( $_GET['entry_id'] ) ) : null;
		if ( $entry && 'unread' === $entry->status ) {
			$this->plugin->entries()->set_status( array( $entry->id ), 'read' );
			$this->unread = $this->plugin->entries()->unread_count();
			$this->menu_counts();
		}

		add_screen_option(
			'per_page',
			array(
				'default' => 20,
				'option'  => 'crforms_entries_per_page',
			)
		);
		( new EntriesTable( $this->plugin ) )->process_bulk_action();
	}

	/**
	 * Forms list, or the builder.
	 */
	public function forms_page(): void {
		if ( $this->is_builder() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only.
			$form = $this->plugin->forms()->find( isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0 );

			if ( ! $form ) {
				wp_die( esc_html__( 'Form not found.', 'craftroq-forms' ) );
			}

			$this->plugin->template( 'admin/builder', array( 'form' => $form ) );
			return;
		}

		$table = new FormsTable( $this->plugin );
		$table->prepare_items();

		$entries = $this->plugin->entries();
		$this->plugin->template(
			'admin/forms',
			array(
				'table' => $table,
				'stats' => array(
					'forms'   => $this->plugin->forms()->count( array( 'status' => array( 'publish', 'draft' ) ) ),
					'entries' => $entries->count(),
					'unread'  => $this->unread,
					'week'    => $entries->count( array( 'after' => gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ) ) ),
				),
			)
		);
	}

	/**
	 * Template picker.
	 */
	public function new_page(): void {
		$this->plugin->template( 'admin/new', array( 'templates' => $this->plugin->templates()->all() ) );
	}

	/**
	 * Entries list, or one entry.
	 */
	public function entries_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only.
		$entry_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0;

		if ( $entry_id ) {
			$entry = $this->plugin->entries()->find( $entry_id );

			if ( ! $entry ) {
				wp_die( esc_html__( 'Entry not found.', 'craftroq-forms' ) );
			}

			$this->plugin->template(
				'admin/entry',
				array(
					'entry'  => $entry,
					'form'   => $this->plugin->forms()->find( $entry->form_id ),
					'plugin' => $this->plugin,
				)
			);
			return;
		}

		$table = new EntriesTable( $this->plugin );
		$table->prepare_items();
		$this->plugin->template(
			'admin/entries',
			array(
				'table'  => $table,
				'forms'  => $this->plugin->forms()->query( array( 'status' => array( 'publish', 'draft' ) ) ),
				'plugin' => $this->plugin,
			)
		);
	}

	/**
	 * Settings.
	 */
	public function settings_page(): void {
		$schema = $this->plugin->settings()->schema();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general';
		$tab = isset( $schema[ $tab ] ) ? $tab : (string) array_key_first( $schema );

		$this->plugin->template(
			'admin/settings',
			array(
				'schema' => $schema,
				'tab'    => $tab,
				'values' => $this->plugin->settings()->all(),
			)
		);
	}

	/**
	 * Import and export.
	 */
	public function tools_page(): void {
		$this->plugin->template(
			'admin/tools',
			array(
				'forms' => $this->plugin->forms()->query( array( 'status' => array( 'publish', 'draft' ) ) ),
			)
		);
	}

	/**
	 * Pro feature overview.
	 */
	public function upgrade_page(): void {
		$this->plugin->template( 'admin/upgrade' );
	}

	/**
	 * Notices after admin actions, passed in the crforms_notice query arg,
	 * and the review request when it is due.
	 */
	public function notices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$notice = isset( $_GET['crforms_notice'] ) ? sanitize_key( $_GET['crforms_notice'] ) : '';

		if ( ! $this->is_plugin_screen() ) {
			return;
		}

		if ( ! $this->is_builder() ) {
			$this->review_notice->maybe_print();
		}

		if ( '' === $notice ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$count    = isset( $_GET['crforms_count'] ) ? absint( $_GET['crforms_count'] ) : 0;
		$messages = array(
			/* translators: %s: number of forms */
			'imported'         => array( 'success', sprintf( _n( '%s form imported.', '%s forms imported.', $count, 'craftroq-forms' ), number_format_i18n( $count ) ) ),
			'import_failed'    => array( 'error', __( 'The file could not be imported. Please choose a CraftRoq Forms export file (.json).', 'craftroq-forms' ) ),
			'settings_saved'   => array( 'success', __( 'Settings saved.', 'craftroq-forms' ) ),
			'form_duplicated'  => array( 'success', __( 'Form duplicated.', 'craftroq-forms' ) ),
			'form_trashed'     => array( 'success', __( 'Form moved to the trash.', 'craftroq-forms' ) ),
			'form_restored'    => array( 'success', __( 'Form restored.', 'craftroq-forms' ) ),
			'form_deleted'     => array( 'success', __( 'Form and its entries deleted permanently.', 'craftroq-forms' ) ),
			/* translators: %s: number of forms */
			'forms_updated'    => array( 'success', sprintf( _n( '%s form updated.', '%s forms updated.', $count, 'craftroq-forms' ), number_format_i18n( $count ) ) ),
			/* translators: %s: number of forms */
			'forms_trashed'    => array( 'success', sprintf( _n( '%s form moved to the trash.', '%s forms moved to the trash.', $count, 'craftroq-forms' ), number_format_i18n( $count ) ) ),
			/* translators: %s: number of forms */
			'forms_restored'   => array( 'success', sprintf( _n( '%s form restored.', '%s forms restored.', $count, 'craftroq-forms' ), number_format_i18n( $count ) ) ),
			/* translators: %s: number of forms */
			'forms_deleted'    => array( 'success', sprintf( _n( '%s form and its entries deleted permanently.', '%s forms and their entries deleted permanently.', $count, 'craftroq-forms' ), number_format_i18n( $count ) ) ),
			/* translators: %s: number of entries */
			'entries_updated'  => array( 'success', sprintf( _n( '%s entry updated.', '%s entries updated.', $count, 'craftroq-forms' ), number_format_i18n( $count ) ) ),
			/* translators: %s: number of entries */
			'entries_trashed'  => array( 'success', sprintf( _n( '%s entry moved to the trash.', '%s entries moved to the trash.', $count, 'craftroq-forms' ), number_format_i18n( $count ) ) ),
			/* translators: %s: number of entries */
			'entries_restored' => array( 'success', sprintf( _n( '%s entry restored.', '%s entries restored.', $count, 'craftroq-forms' ), number_format_i18n( $count ) ) ),
			/* translators: %s: number of entries */
			'entries_deleted'  => array( 'success', sprintf( _n( '%s entry deleted permanently.', '%s entries deleted permanently.', $count, 'craftroq-forms' ), number_format_i18n( $count ) ) ),
			'entry_trashed'    => array( 'success', __( 'Entry moved to the trash.', 'craftroq-forms' ) ),
			'nothing_selected' => array( 'warning', __( 'Nothing was selected.', 'craftroq-forms' ) ),
		);

		if ( isset( $messages[ $notice ] ) ) {
			wp_admin_notice(
				esc_html( $messages[ $notice ][1] ),
				array(
					'type'        => $messages[ $notice ][0],
					'dismissible' => true,
				)
			);
		}
	}

	/**
	 * Links on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=craftroq-forms' ) ), esc_html__( 'Forms', 'craftroq-forms' ) ),
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=craftroq-forms-settings' ) ), esc_html__( 'Settings', 'craftroq-forms' ) )
		);

		if ( ! crforms_is_pro() ) {
			$links[] = sprintf( '<a href="%s" target="_blank">%s</a>', esc_url( CRFORMS_PRO_URL ), esc_html__( 'Get Pro', 'craftroq-forms' ) );
		}

		return $links;
	}
}
