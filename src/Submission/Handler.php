<?php
/**
 * Processes form submissions.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Submission;

use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Plugin;
use CraftRoq\CRForms\Uploads\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * Validates a submission, saves the entry and runs the follow-up actions.
 *
 * Forms submit with fetch() to admin-ajax.php, which knows the logged-in user
 * without a nonce, so cached pages keep working. Without JavaScript the form
 * posts to the page itself and is handled on template_redirect.
 *
 * Visitors who are not logged in need no nonce: anyone may submit a public
 * form, there is no session for a forged request to abuse, and nonces in
 * cached pages expire. Spam is handled by the honeypot, the signed time token
 * and the optional CAPTCHA.
 *
 * Logged-in visitors get a nonce in the form. A submission without a valid
 * one is processed as a guest, so another site cannot submit a form in a
 * user's name or with a manager's privileges.
 */
final class Handler {

	/**
	 * Results of no-JavaScript submissions in this request, keyed by form ID.
	 *
	 * @var array<int, Result>
	 */
	private array $results = array();

	/**
	 * Seconds a person needs at least to fill in a form. The browser waits
	 * out the rest before sending, so quick visitors (autofill) are not refused.
	 */
	public const MIN_SECONDS = 2;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Hooks the submission endpoints.
	 */
	public function register(): void {
		add_action( 'wp_ajax_crforms_submit', array( $this, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_crforms_submit', array( $this, 'ajax' ) );
		add_action( 'template_redirect', array( $this, 'post' ) );
	}

	/**
	 * Handles a fetch() submission.
	 */
	public function ajax(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in verify_user(); see class comment.
		$form_id = isset( $_POST['crforms_form_id'] ) ? absint( $_POST['crforms_form_id'] ) : 0;
		$this->verify_user( $form_id );
		$result = $this->handle( $form_id, $this->post_data(), $this->files() );

		// Always 200: a rejected submission is an expected outcome, not an HTTP error.
		wp_send_json( $result->to_array() );
	}

	/**
	 * Handles a submission without JavaScript.
	 */
	public function post(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in verify_user(); see class comment.
		if ( empty( $_POST['crforms_form_id'] ) || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in verify_user(); see class comment.
		$form_id = absint( $_POST['crforms_form_id'] );
		$this->verify_user( $form_id );
		$result = $this->handle( $form_id, $this->post_data(), $this->files() );

		if ( $result->success && '' !== $result->redirect ) {
			wp_redirect( $result->redirect ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The site owner sets this URL in the form settings.
			exit;
		}

		$this->results[ $form_id ] = $result;
	}

	/**
	 * Name of the nonce action for a form.
	 *
	 * @param int $form_id Form ID.
	 */
	public static function nonce_action( int $form_id ): string {
		return 'crforms_submit_' . $form_id;
	}

	/**
	 * Treats a logged-in visitor as a guest for this request unless the form
	 * carried a valid nonce, so a forged cross-site request never acts as them.
	 *
	 * @param int $form_id Form ID.
	 */
	private function verify_user( int $form_id ): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$nonce = isset( $_POST['crforms_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['crforms_nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::nonce_action( $form_id ) ) ) {
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Shows a result for a form in this request, e.g. after a payment page
	 * sends the visitor back. The renderer displays it like a no-JavaScript result.
	 *
	 * @param int    $form_id Form ID.
	 * @param Result $result  Result.
	 */
	public function remember( int $form_id, Result $result ): void {
		$this->results[ $form_id ] = $result;
	}

	/**
	 * The no-JavaScript result for a form in this request, if any.
	 *
	 * @param int $form_id Form ID.
	 */
	public function result( int $form_id ): ?Result {
		return $this->results[ $form_id ] ?? null;
	}

	/**
	 * Processes a submission.
	 *
	 * @param int                  $form_id Form ID.
	 * @param array<string, mixed> $post    Unslashed POST data.
	 * @param array<int, mixed>    $files   Uploaded files keyed by field ID.
	 */
	public function handle( int $form_id, array $post, array $files = array() ): Result {
		$form = $this->plugin->forms()->find( $form_id );

		// Managers may submit inactive forms so they can test them in the preview.
		if ( ! $form || 'trash' === $form->status || ( ! $form->is_published() && ! current_user_can( crforms_capability() ) ) ) {
			return Result::failure( __( 'This form is not available.', 'craftroq-forms' ) );
		}

		/** This filter is documented in src/Frontend/Renderer.php */
		$unavailable = apply_filters( 'crforms_form_availability', null, $form );
		if ( is_string( $unavailable ) && '' !== $unavailable ) {
			return Result::failure( wp_strip_all_tags( $unavailable ) );
		}

		$input = isset( $post['crforms'] ) && is_array( $post['crforms'] ) ? $post['crforms'] : array();
		$input = array_combine( array_map( 'intval', array_keys( $input ) ), array_values( $input ) );
		$ip    = $this->ip();

		$spam = $this->check_spam( $form, $post, $ip );
		if ( is_wp_error( $spam ) ) {
			return Result::failure( $spam->get_error_message(), array(), $input );
		}

		$values = array();
		$errors = array();

		foreach ( $form->fields as $field ) {
			$type = $this->plugin->fields()->for_field( $field );
			$id   = (int) ( $field['id'] ?? 0 );

			if ( null === $type || ! $type->is_input() || ! $this->is_visible( $field, $form, $input ) ) {
				continue;
			}

			$raw   = $type->accepts_files() ? ( $files[ $id ] ?? null ) : ( $input[ $id ] ?? null );
			$value = $type->sanitize( $raw );

			if ( $type->is_empty( $value ) ) {
				if ( ! empty( $field['required'] ) ) {
					$errors[ $id ] = $this->required_message( $field );
				}
				$values[ $id ] = $value;
				continue;
			}

			$valid = $type->validate( $field, $value, $form );

			if ( is_wp_error( $valid ) ) {
				$errors[ $id ] = $valid->get_error_message();
				$values[ $id ] = $value;
				continue;
			}

			$values[ $id ] = $valid;
		}

		/**
		 * Filters the validated values before they are checked as a whole.
		 * Calculation and total fields are filled in here.
		 *
		 * @param array<int, mixed> $values Clean values keyed by field ID; fields hidden by conditional logic are missing.
		 * @param Form              $form   Form.
		 */
		$values = (array) apply_filters( 'crforms_submission_values', $values, $form );

		/**
		 * Filters the field errors of a submission. Add errors keyed by field ID
		 * to reject it.
		 *
		 * @param array<int, string> $errors Errors.
		 * @param Form               $form   Form.
		 * @param array<int, mixed>  $values Clean values keyed by field ID.
		 */
		$errors = (array) apply_filters( 'crforms_validate_submission', $errors, $form, $values );

		if ( array() !== $errors ) {
			return Result::failure( __( 'Please correct the highlighted fields.', 'craftroq-forms' ), $errors, $input );
		}

		$data = array();
		foreach ( $form->fields as $field ) {
			$id   = (int) ( $field['id'] ?? 0 );
			$type = $this->plugin->fields()->for_field( $field );

			if ( null === $type || ! array_key_exists( $id, $values ) ) {
				continue;
			}

			$value = $type->is_empty( $values[ $id ] ) ? $values[ $id ] : $type->persist( $field, $values[ $id ], $form );

			if ( is_wp_error( $value ) ) {
				// Nothing is saved, so remove files that earlier fields already stored.
				foreach ( $data as $saved ) {
					foreach ( Uploads::files_in( $saved['value'] ) as $file ) {
						$this->plugin->uploads()->delete( (string) $file['file'] );
					}
				}
				return Result::failure( __( 'Please correct the highlighted fields.', 'craftroq-forms' ), array( $id => $value->get_error_message() ), $input );
			}

			$data[ $id ] = array(
				'label' => (string) ( $field['label'] ?? '' ),
				'type'  => (string) $field['type'],
				'value' => $value,
			);
		}

		/**
		 * Filters the entry data before it is saved and sent.
		 *
		 * @param array<int, array<string, mixed>> $data Values keyed by field ID: label, type, value.
		 * @param Form                             $form Form.
		 */
		$data = (array) apply_filters( 'crforms_entry_data', $data, $form );

		$settings            = $this->plugin->settings();
		$context             = array(
			'user_id'    => get_current_user_id(),
			'ip'         => $settings->get( 'store_ip' ) ? $ip : '',
			'user_agent' => $settings->get( 'store_user_agent' ) && isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'source_url' => isset( $post['crforms_page_url'] ) && is_string( $post['crforms_page_url'] ) ? esc_url_raw( $post['crforms_page_url'] ) : '',
		);
		$context['page_url'] = $context['source_url'];

		$entry_id = 0;
		if ( $form->setting( 'store_entries' ) ) {
			$entry_id = $this->plugin->entries()->create( $form->id, $data, $context );
		}

		/**
		 * Fires after a valid submission is saved. Notifications and integrations run here.
		 *
		 * @param int                              $entry_id Entry ID, or 0 when the form does not store entries.
		 * @param Form                             $form     Form.
		 * @param array<int, array<string, mixed>> $data     Values keyed by field ID: label, type, value.
		 * @param array<string, mixed>             $context  user_id, ip, user_agent, source_url.
		 */
		do_action( 'crforms_submission_complete', $entry_id, $form, $data, $context );

		return $this->confirmation( $form, $data, $context + array( 'entry_id' => $entry_id ), $entry_id );
	}

	/**
	 * Builds the success result from the confirmation settings.
	 *
	 * @param Form                 $form     Form.
	 * @param array<int, mixed>    $data     Entry values.
	 * @param array<string, mixed> $context  Context.
	 * @param int                  $entry_id Entry ID.
	 */
	private function confirmation( Form $form, array $data, array $context, int $entry_id ): Result {
		$redirect = '';

		switch ( $form->setting( 'confirmation_type' ) ) {
			case 'page':
				$redirect = (string) get_permalink( (int) $form->setting( 'confirmation_page' ) );
				break;

			case 'url':
				$redirect = esc_url_raw( (string) $form->setting( 'confirmation_url' ) );
				break;
		}

		$message = wpautop(
			wp_kses_post(
				$this->plugin->smart_tags()->replace( (string) $form->setting( 'confirmation_message' ), $form, $data, array_merge( $context, array( 'html' => true ) ) )
			)
		);

		/**
		 * Filters the result shown after a successful submission.
		 *
		 * @param Result $result Result.
		 * @param Form   $form   Form.
		 * @param array  $data   Entry values.
		 */
		return apply_filters(
			'crforms_submission_result',
			new Result( true, $message, array(), $redirect, $entry_id, array(), (bool) $form->setting( 'hide_form' ) ),
			$form,
			$data
		);
	}

	/**
	 * Runs the honeypot, time and CAPTCHA checks.
	 *
	 * @param Form                 $form Form.
	 * @param array<string, mixed> $post POST data.
	 * @param string               $ip   Visitor IP.
	 * @return true|\WP_Error
	 */
	private function check_spam( Form $form, array $post, string $ip ): bool|\WP_Error {
		$blocked = new \WP_Error( 'spam', __( 'Your submission could not be processed. Please try again.', 'craftroq-forms' ) );

		if ( $form->setting( 'honeypot' ) && ! empty( $post['crforms_hp'] ) ) {
			return $blocked;
		}

		if ( $form->setting( 'time_check' ) ) {
			$started = self::read_time_token( (string) ( $post['crforms_ts'] ?? '' ), $form->id );
			if ( null === $started || time() - $started < self::MIN_SECONDS ) {
				return $blocked;
			}
		}

		if ( $this->plugin->captcha()->enabled_for( $form ) ) {
			$captcha = $this->plugin->captcha()->verify( $post, $ip );
			if ( is_wp_error( $captcha ) ) {
				return $captcha;
			}
		}

		/**
		 * Filters the spam verdict. Return a WP_Error to reject the submission,
		 * e.g. after an Akismet check.
		 *
		 * @param true|\WP_Error       $verdict True when the submission passed.
		 * @param Form                 $form    Form.
		 * @param array<string, mixed> $post    POST data.
		 */
		return apply_filters( 'crforms_spam_check', true, $form, $post );
	}

	/**
	 * A signed token holding the time the form was shown.
	 *
	 * @param int $form_id Form ID.
	 */
	public static function time_token( int $form_id ): string {
		$time = (string) time();

		return $time . '.' . substr( wp_hash( $time . '|' . $form_id, 'nonce' ), 0, 16 );
	}

	/**
	 * Token for a form shown again after a failed submission: the one the
	 * visitor already has, so fixing a field quickly does not look like a bot.
	 *
	 * @param int $form_id Form ID.
	 */
	public static function retry_token( int $form_id ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Re-uses the visitor's own token; it is verified on submit.
		$posted = isset( $_POST['crforms_ts'] ) && is_string( $_POST['crforms_ts'] ) ? sanitize_text_field( wp_unslash( $_POST['crforms_ts'] ) ) : '';

		return null !== self::read_time_token( $posted, $form_id ) ? $posted : self::time_token( $form_id );
	}

	/**
	 * The time from a token, or null when it is forged.
	 *
	 * @param string $token   Token.
	 * @param int    $form_id Form ID.
	 */
	private static function read_time_token( string $token, int $form_id ): ?int {
		$parts = explode( '.', $token );

		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return null;
		}

		$expected = substr( wp_hash( $parts[0] . '|' . $form_id, 'nonce' ), 0, 16 );

		return hash_equals( $expected, $parts[1] ) ? (int) $parts[0] : null;
	}

	/**
	 * Whether a field takes part in this submission. Conditional logic hooks in here.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param Form                 $form  Form.
	 * @param array<int, mixed>    $input Raw submitted values.
	 */
	private function is_visible( array $field, Form $form, array $input ): bool {
		/**
		 * Filters whether a field is shown for this submission. Hidden fields are
		 * neither validated nor saved.
		 *
		 * @param bool                 $visible Default true.
		 * @param array<string, mixed> $field   Field.
		 * @param Form                 $form    Form.
		 * @param array<int, mixed>    $input   Raw submitted values keyed by field ID.
		 */
		return (bool) apply_filters( 'crforms_field_visible', true, $field, $form, $input );
	}

	/**
	 * Error for an empty required field.
	 *
	 * @param array<string, mixed> $field Field.
	 */
	private function required_message( array $field ): string {
		/**
		 * Filters the error shown for an empty required field.
		 *
		 * @param string               $message Message.
		 * @param array<string, mixed> $field   Field.
		 */
		return (string) apply_filters( 'crforms_required_message', __( 'This field is required.', 'craftroq-forms' ), $field );
	}

	/**
	 * Unslashed POST data.
	 *
	 * @return array<string, mixed>
	 */
	private function post_data(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in verify_user(); each value is sanitised by its field type.
		return wp_unslash( $_POST );
	}

	/**
	 * Uploaded files regrouped by field ID: one file array, or a list for multi-file fields.
	 *
	 * @return array<int, mixed>
	 */
	private function files(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in verify_user(); see class comment.
		if ( empty( $_FILES['crforms'] ) || ! is_array( $_FILES['crforms']['name'] ?? null ) ) {
			return array();
		}

		$upload = $_FILES['crforms']; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- Validated by the file field type.
		$files  = array();

		foreach ( $upload['name'] as $field_id => $name ) {
			if ( is_array( $name ) ) {
				$list = array();
				foreach ( array_keys( $name ) as $index ) {
					$file = $this->upload_item( $upload, $field_id, $index );
					if ( null !== $file ) {
						$list[] = $file;
					}
				}
				$files[ (int) $field_id ] = $list;
			} else {
				$file = $this->upload_item( $upload, $field_id );
				if ( null !== $file ) {
					$files[ (int) $field_id ] = $file;
				}
			}
		}

		return $files;
	}

	/**
	 * One file from $_FILES, or null when a part is missing or not a plain value,
	 * as happens when a request nests the field name deeper than the form does.
	 *
	 * @param array<string, mixed> $upload   $_FILES['crforms'].
	 * @param int|string           $field_id Field ID.
	 * @param int|string|null      $index    Position for a multiple file field.
	 * @return array{name: string, type: string, tmp_name: string, error: int, size: int}|null
	 */
	private function upload_item( array $upload, int|string $field_id, int|string|null $index = null ): ?array {
		$file = array();

		foreach ( array( 'name', 'type', 'tmp_name', 'error', 'size' ) as $key ) {
			$part = $upload[ $key ][ $field_id ] ?? null;
			if ( null !== $index ) {
				$part = is_array( $part ) ? ( $part[ $index ] ?? null ) : null;
			}
			if ( ! is_scalar( $part ) ) {
				return null;
			}
			$file[ $key ] = in_array( $key, array( 'error', 'size' ), true ) ? (int) $part : (string) $part;
		}

		return $file;
	}

	/**
	 * The visitor's IP address.
	 */
	private function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the visitor IP. Sites behind a trusted proxy can read a forwarded header here.
		 *
		 * @param string $ip IP address from REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'crforms_visitor_ip', $ip );

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}
}
