<?php
/**
 * Save and continue later.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Drafts;

use CraftRoq\CRForms\Entries\Retention;
use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Lets visitors save a partly filled form and come back to it with a private
 * link, which they can also have emailed to them.
 *
 * Saved answers are filled in by the browser after the page loads, never in
 * the page's HTML, so a page cache can never hand one visitor's answers to
 * another. Files and signatures are not saved: the visitor adds them again.
 */
final class SaveResume {

	/**
	 * Query argument that carries the resume token.
	 */
	public const QUERY_ARG = 'crforms_resume';

	private const MAX_PAIRS        = 500;
	private const PAIRS_PER_FIELD  = 20;
	private const MAX_BYTES        = 65536;
	private const MAX_VALUE_LENGTH = 10000;
	private const SAVES_PER_HOUR   = 30;
	private const EMAILS_PER_HOUR  = 5;
	private const EMAILS_PER_DRAFT = 3;
	private const EMAILS_PER_SITE  = 50;

	private DraftRepository $drafts;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {
		global $wpdb;

		$this->drafts = new DraftRepository( $wpdb );
	}

	/**
	 * Hooks the endpoints, cleanup and privacy tools.
	 */
	public function register(): void {
		foreach ( array( 'save', 'load', 'email' ) as $endpoint ) {
			add_action( 'wp_ajax_crforms_draft_' . $endpoint, array( $this, $endpoint ) );
			add_action( 'wp_ajax_nopriv_crforms_draft_' . $endpoint, array( $this, $endpoint ) );
		}

		add_action( 'crforms_submission_complete', array( $this, 'forget_submitted' ) );
		add_action( 'crforms_before_delete_form', array( $this->drafts, 'delete_form_drafts' ) );
		add_action( Retention::HOOK, array( $this->drafts, 'purge_expired' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
	}

	/**
	 * Whether a form offers save and continue later.
	 *
	 * @param Form $form Form.
	 */
	public static function enabled_for( Form $form ): bool {
		return (bool) $form->setting( 'save_resume' );
	}

	/**
	 * Days a draft is kept.
	 */
	public static function days(): int {
		/**
		 * Filters how many days a saved form can be resumed.
		 *
		 * @param int $days Default 30.
		 */
		return max( 1, (int) apply_filters( 'crforms_draft_days', 30 ) );
	}

	/**
	 * Saves the visitor's answers and returns the resume link.
	 */
	public function save(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Public endpoint like the submission itself; see Handler. The token is the secret.
		$form = $this->form( isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0 );

		// No time token here: drafts have no retry step, so an expired token on a long-cached page would
		// stop visitors saving. The per-IP limit and the size caps below bound what a bot can store.
		if ( ! empty( $_POST['crforms_hp'] ) || ! crforms_rate_limit( 'draft_save', self::SAVES_PER_HOUR, HOUR_IN_SECONDS ) ) {
			$this->fail( __( 'Your answers could not be saved. Please try again later.', 'craftroq-forms' ) );
		}

		$max_bytes = self::max_bytes();
		$draft     = isset( $_POST['draft'] ) && is_string( $_POST['draft'] ) ? wp_unslash( $_POST['draft'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; each pair is checked in clean_pairs().

		// Escaping can make the sent JSON longer than the stored one, so allow some room before decoding.
		$too_long = strlen( $draft ) > $max_bytes * 4;
		$raw      = $too_long ? null : json_decode( $draft, true );
		$pairs    = $this->clean_pairs( $form, is_array( $raw ) ? $raw : array() );

		if ( $too_long || strlen( (string) wp_json_encode( $pairs ) ) > $max_bytes ) {
			$this->fail( __( 'Your answers are too long to save. Please send the form instead.', 'craftroq-forms' ) );
		}

		$page_url = isset( $_POST['page_url'] ) && is_string( $_POST['page_url'] ) ? $this->page_url( esc_url_raw( wp_unslash( $_POST['page_url'] ) ) ) : '';
		if ( '' === $page_url ) {
			$this->fail( __( 'Your answers could not be saved. Please try again later.', 'craftroq-forms' ) );
		}

		$token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$existing = '' !== $token ? $this->drafts->find( $token ) : null;
		if ( ! $existing || $existing['form_id'] !== $form->id ) {
			$token = DraftRepository::new_token();
		}

		if ( ! $this->drafts->save( $token, $form->id, $pairs, $page_url, self::days() ) ) {
			$this->fail( __( 'Your answers could not be saved. Please try again later.', 'craftroq-forms' ) );
		}

		wp_send_json(
			array(
				'success' => true,
				'token'   => $token,
				'url'     => add_query_arg( self::QUERY_ARG, $token, $page_url ),
				'message' => sprintf(
					/* translators: %s: date the link stops working */
					__( 'Your answers are saved. Use this private link to finish the form before %s. Anyone with the link can see your answers.', 'craftroq-forms' ),
					wp_date( (string) get_option( 'date_format' ), time() + self::days() * DAY_IN_SECONDS )
				),
			)
		);
	}

	/**
	 * Returns the saved answers for a resume link.
	 */
	public function load(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The token is the secret.
		$form  = $this->form( isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0 );
		$token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$draft = $this->drafts->find( $token );

		if ( ! $draft || $draft['form_id'] !== $form->id ) {
			$this->fail( __( 'This link has expired or the form was already sent. Please fill in the form again.', 'craftroq-forms' ) );
		}

		wp_send_json(
			array(
				'success' => true,
				'pairs'   => $draft['data'],
				'message' => __( 'Welcome back! Your saved answers are filled in. Files and signatures need adding again.', 'craftroq-forms' ),
			)
		);
	}

	/**
	 * Emails the resume link to the visitor.
	 */
	public function email(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The token is the secret.
		$form  = $this->form( isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0 );
		$token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$email = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! is_email( $email ) ) {
			$this->fail( __( 'Please enter a valid email address.', 'craftroq-forms' ) );
		}

		$draft = $this->drafts->find( $token );

		if ( ! $draft || $draft['form_id'] !== $form->id ) {
			$this->fail( __( 'This link has expired. Please save the form again.', 'craftroq-forms' ) );
		}

		if ( $draft['emails_sent'] >= self::EMAILS_PER_DRAFT || ! crforms_rate_limit( 'draft_email', self::EMAILS_PER_HOUR, HOUR_IN_SECONDS ) || ! $this->within_site_limit() ) {
			$this->fail( __( 'Too many emails were sent for this form. Please copy the link instead.', 'craftroq-forms' ) );
		}

		$url  = add_query_arg( self::QUERY_ARG, $token, $draft['page_url'] );
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: 1: form title, 2: site name */
		$subject = sprintf( __( 'Finish "%1$s" on %2$s', 'craftroq-forms' ), $form->title, $site );
		$body    = implode(
			"\n\n",
			array(
				/* translators: 1: form title, 2: site name */
				sprintf( __( 'You saved your answers to "%1$s" on %2$s. Open this link to finish the form:', 'craftroq-forms' ), $form->title, $site ),
				$url,
				sprintf(
					/* translators: %s: date */
					__( 'The link works until %s. Anyone with it can see your answers, so please do not share it.', 'craftroq-forms' ),
					wp_date( (string) get_option( 'date_format' ), time() + self::days() * DAY_IN_SECONDS )
				),
				__( 'If you did not ask for this email, you can ignore it.', 'craftroq-forms' ),
			)
		);

		/**
		 * Filters the email with a resume link.
		 *
		 * @param array{to: string, subject: string, message: string} $mail Email.
		 * @param Form                                                 $form Form.
		 */
		$mail = (array) apply_filters(
			'crforms_draft_email',
			array(
				'to'      => $email,
				'subject' => $subject,
				'message' => $body,
			),
			$form
		);

		if ( ! wp_mail( (string) $mail['to'], (string) $mail['subject'], (string) $mail['message'] ) ) {
			$this->fail( __( 'The email could not be sent. Please copy the link instead.', 'craftroq-forms' ) );
		}

		$this->drafts->record_email( $draft['id'], strtolower( $email ) );

		wp_send_json(
			array(
				'success' => true,
				/* translators: %s: email address */
				'message' => sprintf( __( 'We sent the link to %s.', 'craftroq-forms' ), $email ),
			)
		);
	}

	/**
	 * Deletes the draft a visitor resumed once they send the form.
	 */
	public function forget_submitted(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Runs inside a verified submission; the token is the secret.
		$token = isset( $_POST['crforms_resume'] ) && is_string( $_POST['crforms_resume'] ) ? sanitize_text_field( wp_unslash( $_POST['crforms_resume'] ) ) : '';

		if ( '' !== $token ) {
			$this->drafts->delete_by_token( $token );
		}
	}

	/**
	 * The form for a request, or a JSON failure when it cannot take drafts.
	 *
	 * @param int $form_id Form ID.
	 */
	private function form( int $form_id ): Form {
		$form = $this->plugin->forms()->find( $form_id );

		if ( ! $form || ! $form->is_viewable() || ! self::enabled_for( $form ) ) {
			$this->fail( __( 'This form is not available.', 'craftroq-forms' ) );
		}

		$unavailable = $form->unavailable_message();
		if ( '' !== $unavailable ) {
			$this->fail( wp_strip_all_tags( $unavailable ) );
		}

		return $form;
	}

	/**
	 * Keeps the name/value pairs that belong to the form's own fields.
	 *
	 * @param Form  $form Form.
	 * @param array $raw  Pairs sent by the browser.
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function clean_pairs( Form $form, array $raw ): array {
		$allowed = array();
		$budget  = 0;
		foreach ( $form->fields as $field ) {
			$type = $this->plugin->fields()->for_field( $field );
			if ( $type && $type->is_input() && ! $type->accepts_files() && 'signature' !== $type->type() ) {
				$allowed[ (int) ( $field['id'] ?? 0 ) ] = true;

				// A repeater sends one value per cell, a checkbox list one per ticked choice; other fields a few (address parts).
				$budget += 'repeater' === $type->type()
					? max( 1, min( 50, (int) ( $field['max_rows'] ?? 10 ) ) ) * max( 1, count( (array) ( $field['columns'] ?? array() ) ) )
					: max( self::PAIRS_PER_FIELD, count( (array) ( $field['choices'] ?? array() ) ) );
			}
		}

		/**
		 * Filters how many name/value pairs a saved draft of a form may hold.
		 *
		 * @param int  $max  Default: 20 per field, a repeater's rows times its columns, at most 500.
		 * @param Form $form Form.
		 */
		$max = max( 0, (int) apply_filters( 'crforms_draft_max_pairs', min( self::MAX_PAIRS, $budget ), $form ) );

		$pairs = array();
		foreach ( $raw as $pair ) {
			if ( count( $pairs ) >= $max ) {
				break;
			}

			if ( ! is_array( $pair ) || ! isset( $pair[0], $pair[1] ) || ! is_string( $pair[0] ) || ! is_scalar( $pair[1] ) ) {
				continue;
			}

			if ( ! preg_match( '/^crforms\[(\d+)\](?:\[[A-Za-z0-9_]*\]){0,3}$/', $pair[0], $match ) || ! isset( $allowed[ (int) $match[1] ] ) ) {
				continue;
			}

			$pairs[] = array( $pair[0], mb_substr( sanitize_textarea_field( (string) $pair[1] ), 0, self::MAX_VALUE_LENGTH ) );
		}

		return $pairs;
	}

	/**
	 * The page a form is on, without an old resume token, if it is on this site.
	 *
	 * @param string $url URL sent by the browser.
	 */
	private function page_url( string $url ): string {
		$url = (string) wp_validate_redirect( $url, '' );

		return '' !== $url ? remove_query_arg( self::QUERY_ARG, $url ) : '';
	}

	/**
	 * Largest saved draft, in bytes of JSON.
	 */
	private static function max_bytes(): int {
		/**
		 * Filters the largest draft that can be saved, in bytes.
		 *
		 * @param int $bytes Default 65536 (64 KB).
		 */
		return max( 1024, (int) apply_filters( 'crforms_draft_max_bytes', self::MAX_BYTES ) );
	}

	/**
	 * Counts a resume email for the whole site and says whether it is under the hourly limit,
	 * so visitors switching IP addresses cannot use the form to send mail in bulk.
	 */
	private function within_site_limit(): bool {
		/**
		 * Filters how many resume-link emails the site sends per hour, across all visitors.
		 *
		 * @param int $limit Emails per hour. Default 50.
		 */
		$limit = max( 1, (int) apply_filters( 'crforms_draft_emails_per_hour', self::EMAILS_PER_SITE ) );

		return crforms_rate_limit( 'draft_email_site', $limit, HOUR_IN_SECONDS, false );
	}

	/**
	 * Sends a failure and stops.
	 *
	 * @param string $message Message for the visitor.
	 * @return never
	 */
	private function fail( string $message ): never {
		wp_send_json(
			array(
				'success' => false,
				'message' => $message,
			)
		);
	}

	/**
	 * Registers the privacy exporter for drafts.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public function add_exporter( array $exporters ): array {
		$exporters['craftroq-forms-drafts'] = array(
			'exporter_friendly_name' => __( 'CraftRoq Forms saved forms', 'craftroq-forms' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Registers the privacy eraser for drafts.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public function add_eraser( array $erasers ): array {
		$erasers['craftroq-forms-drafts'] = array(
			'eraser_friendly_name' => __( 'CraftRoq Forms saved forms', 'craftroq-forms' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Exports the drafts whose resume link was emailed to an address.
	 *
	 * @param string $email Email address.
	 * @return array{data: array<int, mixed>, done: bool}
	 */
	public function export( string $email ): array {
		$data = array();

		foreach ( $this->drafts->find_by_email( strtolower( trim( $email ) ) ) as $draft ) {
			$form   = $this->plugin->forms()->find( $draft['form_id'] );
			$data[] = array(
				'group_id'    => 'crforms-drafts',
				'group_label' => __( 'Saved forms', 'craftroq-forms' ),
				'item_id'     => 'crforms-draft-' . $draft['id'],
				'data'        => array(
					array(
						'name'  => __( 'Form', 'craftroq-forms' ),
						'value' => $form ? $form->title : '#' . $draft['form_id'],
					),
					array(
						'name'  => __( 'Saved', 'craftroq-forms' ),
						'value' => $draft['created_at'],
					),
					array(
						'name'  => __( 'Expires', 'craftroq-forms' ),
						'value' => $draft['expires_at'],
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erases the drafts whose resume link was emailed to an address.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( string $email ): array {
		$removed = $this->drafts->delete_by_email( strtolower( trim( $email ) ) );

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
