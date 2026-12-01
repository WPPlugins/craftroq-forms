<?php
/**
 * A saved form.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable form definition: title, ordered fields and per-form settings.
 */
final class Form {

	/**
	 * Constructor.
	 *
	 * @param int                              $id         Form ID.
	 * @param string                           $title      Form title.
	 * @param string                           $status     'publish', 'draft' or 'trash'.
	 * @param array<int, array<string, mixed>> $fields     Ordered field definitions.
	 * @param array<string, mixed>             $settings   Form settings.
	 * @param string                           $created_at MySQL datetime, GMT.
	 * @param string                           $updated_at MySQL datetime, GMT.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $title,
		public readonly string $status,
		public readonly array $fields,
		public readonly array $settings,
		public readonly string $created_at = '',
		public readonly string $updated_at = ''
	) {}

	/**
	 * Default per-form settings. Translated, so call after init.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		$defaults = array(
			'description'          => '',
			'submit_text'          => __( 'Submit', 'craftroq-forms' ),
			'submit_progress_text' => __( 'Sending…', 'craftroq-forms' ),
			'css_class'            => '',
			'label_placement'      => 'top',
			'confirmation_type'    => 'message',
			'confirmation_message' => __( 'Thanks for getting in touch! We will get back to you shortly.', 'craftroq-forms' ),
			'confirmation_page'    => 0,
			'confirmation_url'     => '',
			'hide_form'            => true,
			'store_entries'        => true,
			'honeypot'             => true,
			'time_check'           => true,
			'captcha'              => false,
			'progress_style'       => 'bar',
			'first_step_title'     => __( 'Your details', 'craftroq-forms' ),
			'save_resume'          => false,
			'save_resume_text'     => __( 'Save and continue later', 'craftroq-forms' ),
			'notifications'        => array(
				array(
					'enabled'    => true,
					'name'       => __( 'Admin notification', 'craftroq-forms' ),
					'to'         => '{admin_email}',
					'subject'    => __( 'New entry: {form_title}', 'craftroq-forms' ),
					'from_name'  => '',
					'from_email' => '',
					'reply_to'   => '',
					'cc'         => '',
					'bcc'        => '',
					'message'    => '{all_fields}',
				),
			),
			'field_counter'        => 0,
		);

		/**
		 * Filters the default settings of new forms. Add-ons add defaults for their settings here.
		 *
		 * @param array<string, mixed> $defaults Default settings.
		 */
		return (array) apply_filters( 'crforms_form_default_settings', $defaults );
	}

	/**
	 * One setting, falling back to the default.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Returned when neither the form nor the defaults set it.
	 */
	public function setting( string $key, mixed $fallback = null ): mixed {
		if ( array_key_exists( $key, $this->settings ) ) {
			return $this->settings[ $key ];
		}

		$defaults = self::default_settings();

		return $defaults[ $key ] ?? $fallback;
	}

	/**
	 * One field by ID.
	 *
	 * @param int $field_id Field ID.
	 * @return array<string, mixed>|null
	 */
	public function field( int $field_id ): ?array {
		foreach ( $this->fields as $field ) {
			if ( (int) ( $field['id'] ?? 0 ) === $field_id ) {
				return $field;
			}
		}

		return null;
	}

	/**
	 * Whether visitors can see and submit the form.
	 */
	public function is_published(): bool {
		return 'publish' === $this->status;
	}

	/**
	 * Whether the current visitor may see and send the form: it is active, or
	 * it is inactive and they manage forms (so they can test it in the preview).
	 */
	public function is_viewable(): bool {
		return 'trash' !== $this->status && ( $this->is_published() || current_user_can( crforms_capability() ) );
	}

	/**
	 * The message an add-on shows in place of the form (closed, full, scheduled), or '' when it is open.
	 */
	public function unavailable_message(): string {
		/**
		 * Filters whether a form is open. Return a message to show it instead of the form.
		 *
		 * @param string|null $message Null when the form is open.
		 * @param Form        $form    Form.
		 */
		$message = apply_filters( 'crforms_form_availability', null, $this );

		return is_string( $message ) ? $message : '';
	}

	/**
	 * Shortcode that embeds the form.
	 */
	public function shortcode(): string {
		return sprintf( '[crforms id="%d"]', $this->id );
	}

	/**
	 * Array form for the builder, REST responses and exports.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'         => $this->id,
			'title'      => $this->title,
			'status'     => $this->status,
			'fields'     => array_values( $this->fields ),
			'settings'   => array_merge( self::default_settings(), $this->settings ),
			'created_at' => $this->created_at,
			'updated_at' => $this->updated_at,
		);
	}
}
