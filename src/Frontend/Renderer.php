<?php
/**
 * Renders forms on the page.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Frontend;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Plugin;
use CraftRoq\CRForms\Submission\Handler;
use CraftRoq\CRForms\Submission\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Builds form markup for the shortcode, the block and crforms_render().
 */
final class Renderer {

	/**
	 * How many times each form has been rendered in this request, for unique IDs.
	 *
	 * @var array<int, int>
	 */
	private array $instances = array();

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Registers the shortcode and assets.
	 */
	public function register(): void {
		add_shortcode( 'crforms', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'enqueue_block_assets', array( $this, 'register_assets' ), 5 );
	}

	/**
	 * Registers the front-end script and stylesheet. They are enqueued only on pages with a form.
	 */
	public function register_assets(): void {
		if ( wp_script_is( 'crforms', 'registered' ) ) {
			return;
		}

		wp_register_style( 'crforms', $this->plugin->url( 'assets/css/form.css' ), array(), CRFORMS_VERSION );
		wp_register_script( 'crforms', $this->plugin->url( 'assets/js/form.js' ), array(), CRFORMS_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script(
			'crforms',
			'window.crformsConfig = ' . wp_json_encode(
				array(
					'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
					'resumeArg'  => \CraftRoq\CRForms\Drafts\SaveResume::QUERY_ARG,
					'minSeconds' => \CraftRoq\CRForms\Submission\Handler::MIN_SECONDS,
					'currency'   => \CraftRoq\CRForms\Payments\Currency::config(),
					'i18n'       => array(
						'required'   => __( 'This field is required.', 'craftroq-forms' ),
						'error'      => __( 'Something went wrong. Please try again.', 'craftroq-forms' ),
						'fix'        => __( 'Please correct the highlighted fields.', 'craftroq-forms' ),
						'next'       => __( 'Next', 'craftroq-forms' ),
						'previous'   => __( 'Previous', 'craftroq-forms' ),
						/* translators: 1: current step, 2: total steps */
						'step'       => __( 'Step %1$d of %2$d', 'craftroq-forms' ),
						/* translators: %s: maximum file size */
						'tooLarge'   => __( 'This file is larger than %s.', 'craftroq-forms' ),
						/* translators: %d: maximum number of files */
						'tooMany'    => __( 'Please choose no more than %d files.', 'craftroq-forms' ),
						'wrongType'  => __( 'This file type is not allowed.', 'craftroq-forms' ),
						'remove'     => __( 'Remove file', 'craftroq-forms' ),
						'saving'     => __( 'Saving…', 'craftroq-forms' ),
						'copy'       => __( 'Copy link', 'craftroq-forms' ),
						'copied'     => __( 'Copied!', 'craftroq-forms' ),
						'linkLabel'  => __( 'Your private link', 'craftroq-forms' ),
						'emailMe'    => __( 'Email me the link', 'craftroq-forms' ),
						'emailLabel' => __( 'Your email address', 'craftroq-forms' ),
						'send'       => __( 'Send', 'craftroq-forms' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Shortcode handler: [crforms id="1" title="yes" description="yes"].
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'          => 0,
				'title'       => 'no',
				'description' => 'no',
			),
			(array) $atts,
			'crforms'
		);

		return $this->render(
			absint( $atts['id'] ),
			array(
				'title'       => self::truthy( $atts['title'] ),
				'description' => self::truthy( $atts['description'] ),
			)
		);
	}

	/**
	 * Whether a shortcode attribute is switched on: yes, true, 1 or on.
	 *
	 * @param mixed $value Attribute value.
	 */
	private static function truthy( mixed $value ): bool {
		return in_array( strtolower( trim( (string) $value ) ), array( '1', 'yes', 'true', 'on' ), true );
	}

	/**
	 * Markup of a form.
	 *
	 * @param int                  $form_id Form ID.
	 * @param array<string, mixed> $atts    title, description (bools); preview (bool) shows drafts to managers.
	 */
	public function render( int $form_id, array $atts = array() ): string {
		$form       = $this->plugin->forms()->find( $form_id );
		$can_manage = current_user_can( crforms_capability() );

		if ( ! $form || 'trash' === $form->status || ( ! $form->is_published() && ! $can_manage ) ) {
			return $can_manage ? '<p class="crforms-notice">' . esc_html__( 'CraftRoq Forms: this form does not exist or is inactive.', 'craftroq-forms' ) . '</p>' : '';
		}

		/**
		 * Filters whether a form is open. Return a message to show it instead of the form.
		 *
		 * @param string|null $message Null when the form is open.
		 * @param Form        $form    Form.
		 */
		$unavailable = apply_filters( 'crforms_form_availability', null, $form );
		if ( is_string( $unavailable ) && '' !== $unavailable ) {
			return '<div class="crforms-wrap"><div class="crforms-message crforms-message--info">' . wp_kses_post( wpautop( $unavailable ) ) . '</div></div>';
		}

		$this->enqueue( $form );

		$instance                    = ( $this->instances[ $form_id ] ?? 0 ) + 1;
		$this->instances[ $form_id ] = $instance;
		$prefix                      = 'crforms-' . $form_id . ( $instance > 1 ? '-' . $instance : '' );
		$result                      = 1 === $instance ? $this->plugin->handler()->result( $form_id ) : null;

		$wrap_classes = array( 'crforms-wrap', 'crforms-wrap--' . $form_id );
		if ( 'left' === $form->setting( 'label_placement' ) ) {
			$wrap_classes[] = 'crforms-labels-left';
		}

		/**
		 * Filters the attributes of the element wrapping a form.
		 *
		 * @param array<string, mixed> $attributes Attributes.
		 * @param Form                 $form       Form.
		 */
		$wrap_attributes = (array) apply_filters(
			'crforms_wrapper_attributes',
			array(
				'class' => implode( ' ', $wrap_classes ),
				'id'    => $prefix,
			),
			$form
		);

		$html = '<div' . FieldType::attributes( $wrap_attributes ) . '>';

		if ( ! empty( $atts['title'] ) ) {
			$html .= '<h2 class="crforms-title">' . esc_html( $form->title ) . '</h2>';
		}
		if ( ! empty( $atts['description'] ) && '' !== (string) $form->setting( 'description' ) ) {
			$html .= '<p class="crforms-description crforms-form-description">' . esc_html( (string) $form->setting( 'description' ) ) . '</p>';
		}

		$html .= $this->message( $result );

		if ( $result && $result->success && $result->hide ) {
			return $html . '</div>';
		}

		$html .= $this->form( $form, $prefix, $result && ! $result->success ? $result : null );

		return $html . '</div>';
	}

	/**
	 * Enqueues the assets a form needs.
	 *
	 * @param Form $form Form.
	 */
	private function enqueue( Form $form ): void {
		$this->register_assets();

		if ( $this->plugin->settings()->get( 'load_css' ) ) {
			wp_enqueue_style( 'crforms' );
		}

		wp_enqueue_script( 'crforms' );

		if ( $this->plugin->captcha()->enabled_for( $form ) ) {
			$this->plugin->captcha()->enqueue();
		}

		/**
		 * Fires when a form's assets are enqueued. Add-ons enqueue their own here.
		 *
		 * @param Form $form Form.
		 */
		do_action( 'crforms_enqueue_form_assets', $form );
	}

	/**
	 * Status message area. Also the live region the script writes to.
	 *
	 * @param Result|null $result No-JavaScript result, if any.
	 */
	private function message( ?Result $result ): string {
		if ( ! $result ) {
			return '<div class="crforms-message" role="status" aria-live="polite" hidden></div>';
		}

		$class = $result->success ? 'crforms-message--success' : 'crforms-message--error';
		$body  = $result->success ? wp_kses_post( $result->message ) : esc_html( $result->message );

		return '<div class="crforms-message ' . $class . '" role="status" aria-live="polite" tabindex="-1">' . $body . '</div>';
	}

	/**
	 * The form element.
	 *
	 * @param Form        $form   Form.
	 * @param string      $prefix Unique ID prefix.
	 * @param Result|null $failed Failed no-JavaScript result, to refill values and show errors.
	 */
	private function form( Form $form, string $prefix, ?Result $failed ): string {
		$classes = array_filter( array_merge( array( 'crforms-form' ), explode( ' ', (string) $form->setting( 'css_class' ) ) ) );

		/**
		 * Filters the attributes of the form element.
		 *
		 * @param array<string, mixed> $attributes Attributes.
		 * @param Form                 $form       Form.
		 */
		$attributes = (array) apply_filters(
			'crforms_form_attributes',
			array(
				'class'          => implode( ' ', array_map( 'sanitize_html_class', $classes ) ),
				'method'         => 'post',
				'action'         => '#' . $prefix,
				'enctype'        => 'multipart/form-data',
				'data-form-id'   => $form->id,
				'data-hide-form' => $form->setting( 'hide_form' ) ? '1' : '0',
				'data-progress'  => (string) $form->setting( 'submit_progress_text' ),
			),
			$form
		);

		foreach ( $form->fields as $field ) {
			if ( 'page_break' === ( $field['type'] ?? '' ) ) {
				$attributes['data-progress-style'] = (string) $form->setting( 'progress_style', 'bar' );
				$attributes['data-first-title']    = (string) $form->setting( 'first_step_title', '' );
				break;
			}
		}

		$html = '<form' . FieldType::attributes( $attributes ) . '><div class="crforms-fields">';

		foreach ( $form->fields as $field ) {
			$html .= $this->field( $form, $field, $prefix, $failed );
		}

		$html .= '</div>';

		if ( $form->setting( 'honeypot' ) ) {
			// Off-screen rather than display:none, which some bots detect.
			$html .= sprintf(
				'<div class="crforms-hp" aria-hidden="true"><label for="%1$s-hp">%2$s</label><input type="text" id="%1$s-hp" name="crforms_hp" value="" tabindex="-1" autocomplete="off"></div>',
				esc_attr( $prefix ),
				esc_html__( 'Leave this field empty', 'craftroq-forms' )
			);
		}

		$html .= sprintf( '<input type="hidden" name="crforms_form_id" value="%d">', $form->id );

		// Logged-in visitors only: guests have no session to protect, and their pages are often cached.
		if ( is_user_logged_in() ) {
			$html .= sprintf( '<input type="hidden" name="crforms_nonce" value="%s">', esc_attr( wp_create_nonce( Handler::nonce_action( $form->id ) ) ) );
		}

		$html .= sprintf( '<input type="hidden" name="crforms_ts" value="%s">', esc_attr( $failed ? Handler::retry_token( $form->id ) : Handler::time_token( $form->id ) ) );
		$html .= sprintf( '<input type="hidden" name="crforms_page_url" value="%s">', esc_attr( $this->current_url() ) );

		if ( $this->plugin->captcha()->enabled_for( $form ) ) {
			$html .= $this->plugin->captcha()->widget();
		}

		/**
		 * Fires before the submit button. Echo extra markup here.
		 *
		 * @param Form $form Form.
		 */
		ob_start();
		do_action( 'crforms_before_submit', $form );
		$html .= (string) ob_get_clean();

		$html .= sprintf(
			'<div class="crforms-submit-wrap"><button type="submit" class="crforms-submit">%s</button></div>',
			esc_html( (string) $form->setting( 'submit_text' ) )
		);

		// Needs JavaScript, so it starts hidden and the script reveals it.
		if ( \CraftRoq\CRForms\Drafts\SaveResume::enabled_for( $form ) ) {
			$html .= sprintf(
				'<div class="crforms-save-wrap" hidden><button type="button" class="crforms-save-later">%s</button><div class="crforms-save-panel" hidden></div></div>',
				esc_html( (string) $form->setting( 'save_resume_text' ) )
			);
		}

		return $html . '</form>';
	}

	/**
	 * One field with its label, description and error.
	 *
	 * @param Form                 $form   Form.
	 * @param array<string, mixed> $field  Field.
	 * @param string               $prefix Unique ID prefix.
	 * @param Result|null          $failed Failed result.
	 */
	public function field( Form $form, array $field, string $prefix, ?Result $failed = null ): string {
		$type = $this->plugin->fields()->for_field( $field );

		if ( null === $type ) {
			return '';
		}

		$id       = (int) ( $field['id'] ?? 0 );
		$input_id = $prefix . '-' . $id;
		$error    = $failed->errors[ $id ] ?? '';
		$value    = $failed ? ( $failed->values[ $id ] ?? '' ) : $this->initial_value( $type, $field, $form );
		$required = $type->is_input() && ! empty( $field['required'] );
		$fieldset = $type->uses_fieldset( $field );

		$described = array();
		if ( '' !== (string) ( $field['description'] ?? '' ) && 'section' !== $field['type'] ) {
			$described[] = $input_id . '-desc';
		}
		if ( '' !== $error ) {
			$described[] = $input_id . '-error';
		}

		$describedby = array() !== $described ? implode( ' ', $described ) : null;

		$aria = array(
			'required'         => $required && ! $fieldset,
			'aria-invalid'     => '' !== $error ? 'true' : null,
			'aria-describedby' => $fieldset ? null : $describedby,
		);

		$ctx = array(
			'id'   => $input_id,
			'name' => 'crforms[' . $id . ']',
			'aria' => $fieldset ? array(
				'required'         => $required,
				'aria-describedby' => $describedby,
			) : $aria,
			'form' => $form,
		);

		$input = $type->render_input( $field, $value, $ctx );

		if ( ! $type->has_wrapper() ) {
			return $input;
		}

		$width   = (string) ( $field['width'] ?? '100' );
		$classes = array(
			'crforms-field',
			'crforms-field--' . $field['type'],
			'crforms-w-' . ( in_array( $width, array( '100', '75', '66', '50', '33', '25' ), true ) ? $width : '100' ),
		);
		if ( $required ) {
			$classes[] = 'is-required';
		}
		if ( '' !== $error ) {
			$classes[] = 'has-error';
		}
		foreach ( explode( ' ', (string) ( $field['css_class'] ?? '' ) ) as $class ) {
			if ( '' !== $class ) {
				$classes[] = sanitize_html_class( $class );
			}
		}

		/**
		 * Filters the attributes of a field's wrapper. Conditional logic adds its rules here.
		 *
		 * @param array<string, mixed> $attributes Attributes.
		 * @param array<string, mixed> $field      Field.
		 * @param Form                 $form       Form.
		 */
		$attributes = (array) apply_filters(
			'crforms_field_wrapper_attributes',
			array(
				'class'         => implode( ' ', $classes ),
				'data-field-id' => $id,
				'data-type'     => $field['type'],
			),
			$field,
			$form
		);

		$tag  = $fieldset ? 'fieldset' : 'div';
		$html = '<' . $tag . FieldType::attributes( $attributes ) . '>';

		if ( $type->is_input() ) {
			$label_class = 'crforms-label' . ( ! empty( $field['hide_label'] ) ? ' crforms-sr-only' : '' );
			$label_text  = esc_html( (string) ( $field['label'] ?? '' ) );
			if ( $required ) {
				$label_text .= ' <span class="crforms-required" aria-hidden="true">*</span>';
			}

			$html .= $fieldset
				? '<legend class="' . esc_attr( $label_class ) . '">' . $label_text . '</legend>'
				: '<label class="' . esc_attr( $label_class ) . '" for="' . esc_attr( $input_id ) . '">' . $label_text . '</label>';
			$html .= '<div class="crforms-input-wrap">';
		}

		$html .= $input;

		if ( in_array( $input_id . '-desc', $described, true ) ) {
			$html .= '<p class="crforms-field-description" id="' . esc_attr( $input_id . '-desc' ) . '">' . esc_html( (string) $field['description'] ) . '</p>';
		}

		if ( $type->is_input() ) {
			$html .= '<p class="crforms-error" id="' . esc_attr( $input_id . '-error' ) . '"' . ( '' === $error ? ' hidden' : '' ) . '>' . esc_html( $error ) . '</p>';
			$html .= '</div>';
		}

		return $html . '</' . $tag . '>';
	}

	/**
	 * Value shown when the form loads, with render-time smart tags filled in.
	 *
	 * @param FieldType            $type  Field type.
	 * @param array<string, mixed> $field Field.
	 * @param Form                 $form  Form.
	 */
	private function initial_value( FieldType $type, array $field, Form $form ): mixed {
		$value = $type->initial_value( $field );

		return is_string( $value ) ? $this->plugin->smart_tags()->replace( $value, $form ) : $value;
	}

	/**
	 * URL of the current page.
	 */
	private function current_url(): string {
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return '';
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$port = wp_parse_url( home_url(), PHP_URL_PORT );

		return esc_url_raw( ( is_ssl() ? 'https://' : 'http://' ) . $host . ( $port ? ':' . $port : '' ) . $uri );
	}
}
