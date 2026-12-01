<?php
/**
 * SMTP delivery, test emails and the email log.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Notifications;

use CraftRoq\CRForms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Points WordPress's mailer (PHPMailer) at an SMTP server, optionally for
 * every email the site sends, and records what happened to notifications.
 */
final class Smtp {

	public const LOG_OPTION = 'crforms_email_log';
	private const LOG_SIZE  = 50;

	/**
	 * Whether a CraftRoq Forms email is being sent right now.
	 */
	private static bool $sending = false;

	/**
	 * SMTP conversation captured while sending a test email, or null when not testing.
	 */
	private static ?string $debug = null;

	/**
	 * PHPMailer settings from before SMTP was applied, restored once the email
	 * is sent, so other mail plugins keep their own set-up. Null when nothing is pending.
	 *
	 * @var array{mailer: object, props: array<string, mixed>}|null
	 */
	private static ?array $snapshot = null;

	/**
	 * PHPMailer properties configure() changes.
	 */
	private const PROPS = array( 'Mailer', 'Host', 'Port', 'SMTPSecure', 'SMTPAutoTLS', 'SMTPAuth', 'Username', 'Password', 'Timeout', 'SMTPDebug', 'Debugoutput' );

	/**
	 * Error from the last failed wp_mail() call.
	 */
	private static string $last_error = '';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( private Settings $settings ) {}

	/**
	 * Hooks the mailer.
	 */
	public function register(): void {
		add_action( 'phpmailer_init', array( $this, 'configure' ), 999 );
		add_action( 'wp_mail_failed', array( self::class, 'record_error' ) );
		add_filter( 'wp_mail_from', array( $this, 'from_email' ), 999 );
		add_filter( 'wp_mail_from_name', array( $this, 'from_name' ), 999 );
		add_action( 'admin_post_crforms_test_email', array( $this, 'send_test' ) );
		add_action( 'admin_post_crforms_clear_email_log', array( $this, 'clear_log' ) );
	}

	/**
	 * Marks the start of a CraftRoq Forms email, for "SMTP for notifications only".
	 */
	public static function begin(): void {
		self::$sending    = true;
		self::$last_error = '';
	}

	/**
	 * Marks the end of a CraftRoq Forms email and puts PHPMailer back as it was.
	 */
	public static function end(): void {
		self::$sending = false;
		self::restore();
	}

	/**
	 * Puts back the PHPMailer settings saved before SMTP was applied.
	 */
	private static function restore(): void {
		if ( null === self::$snapshot ) {
			return;
		}

		foreach ( self::$snapshot['props'] as $prop => $value ) {
			self::$snapshot['mailer']->$prop = $value;
		}

		self::$snapshot = null;
	}

	/**
	 * The error of the last failed send.
	 */
	public static function last_error(): string {
		return self::$last_error;
	}

	/**
	 * Keeps the error message of a failed send.
	 *
	 * @param \WP_Error $error Error.
	 */
	public static function record_error( \WP_Error $error ): void {
		self::$last_error = $error->get_error_message();
	}

	/**
	 * Whether SMTP should handle the email being sent now.
	 */
	private function active(): bool {
		if ( 'smtp' !== $this->settings->get( 'mailer' ) || '' === trim( (string) $this->settings->get( 'smtp_host' ) ) ) {
			return false;
		}

		return self::$sending || null !== self::$debug || (bool) $this->settings->get( 'smtp_all_mail' );
	}

	/**
	 * Configures PHPMailer for SMTP.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer Mailer.
	 */
	public function configure( $mailer ): void {
		if ( ! $this->active() ) {
			return;
		}

		// WordPress reuses one PHPMailer per request: keep what was there before, for end().
		if ( null === self::$snapshot || self::$snapshot['mailer'] !== $mailer ) {
			$props = array();
			foreach ( self::PROPS as $prop ) {
				$props[ $prop ] = $mailer->$prop;
			}
			self::$snapshot = array(
				'mailer' => $mailer,
				'props'  => $props,
			);
		}

		$encryption = (string) $this->settings->get( 'smtp_encryption' );

		$mailer->isSMTP();
		$mailer->Host        = trim( (string) $this->settings->get( 'smtp_host' ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$mailer->Port        = (int) $this->settings->get( 'smtp_port' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$mailer->SMTPSecure  = in_array( $encryption, array( 'ssl', 'tls' ), true ) ? $encryption : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$mailer->SMTPAutoTLS = 'none' !== $encryption || (bool) $this->settings->get( 'smtp_autotls' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$mailer->SMTPAuth    = (bool) $this->settings->get( 'smtp_auth' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		/**
		 * Filters the SMTP connection timeout.
		 *
		 * @param int $seconds Default 10.
		 */
		$mailer->Timeout     = max( 1, (int) apply_filters( 'crforms_smtp_timeout', 10 ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		if ( $mailer->SMTPAuth ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$mailer->Username = (string) $this->settings->get( 'smtp_username' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$mailer->Password = (string) $this->settings->get( 'smtp_password' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}

		if ( null !== self::$debug ) {
			$mailer->SMTPDebug   = 2; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$in_auth             = false;
			$mailer->Debugoutput = static function ( $line ) use ( &$in_auth ): void { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$line = (string) $line;

				// Hide the credentials of every AUTH method: what follows "AUTH <method>" (PLAIN, XOAUTH2)
				// and every client line until the server accepts or refuses (LOGIN, CRAM-MD5).
				if ( preg_match( '/^CLIENT -> SERVER: AUTH \S+/i', $line, $match ) ) {
					$in_auth = true;
					$line    = $match[0] . ( strlen( rtrim( $line ) ) > strlen( $match[0] ) ? ' [credentials hidden]' : '' ) . "\n";
				} elseif ( $in_auth && str_starts_with( $line, 'CLIENT -> SERVER: ' ) ) {
					$line = "CLIENT -> SERVER: [credentials hidden]\n";
				} elseif ( $in_auth && preg_match( '/^SERVER -> CLIENT: [245]\d\d /', $line ) && ! preg_match( '/^SERVER -> CLIENT: 334/', $line ) ) {
					$in_auth = false;
				}

				self::$debug .= $line;
			};
		}
	}

	/**
	 * Sender address for all mail, when "Force sender" is on.
	 *
	 * @param string $email Address WordPress would use.
	 */
	public function from_email( string $email ): string {
		$forced = (string) $this->settings->get( 'from_email' );

		return $this->settings->get( 'force_from' ) && is_email( $forced ) ? $forced : $email;
	}

	/**
	 * Sender name for all mail, when "Force sender" is on.
	 *
	 * @param string $name Name WordPress would use.
	 */
	public function from_name( string $name ): string {
		return $this->settings->get( 'force_from' ) ? $this->settings->from_name() : $name;
	}

	/**
	 * Adds a line to the email log.
	 *
	 * @param string[] $to      Recipients.
	 * @param string   $subject Subject.
	 * @param bool     $sent    Whether wp_mail() accepted it.
	 * @param string   $context What sent it, e.g. the form title.
	 */
	public static function log( array $to, string $subject, bool $sent, string $context ): void {
		$plugin = crforms();

		if ( ! $plugin || ! $plugin->settings()->get( 'email_log' ) ) {
			return;
		}

		$log   = get_option( self::LOG_OPTION, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			'time'    => time(),
			'to'      => implode( ', ', $to ),
			'subject' => mb_substr( $subject, 0, 200 ),
			'sent'    => $sent,
			'error'   => $sent ? '' : mb_substr( self::$last_error, 0, 300 ),
			'context' => $context,
			'mailer'  => 'smtp' === $plugin->settings()->get( 'mailer' ) ? 'smtp' : 'php',
		);

		update_option( self::LOG_OPTION, array_slice( $log, -self::LOG_SIZE ), false );
	}

	/**
	 * Sends a test email from the settings screen.
	 */
	public function send_test(): void {
		if ( ! current_user_can( crforms_capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'craftroq-forms' ), 403 );
		}

		check_admin_referer( 'crforms_test_email' );

		$to = isset( $_POST['test_to'] ) ? sanitize_email( wp_unslash( $_POST['test_to'] ) ) : '';

		if ( is_email( $to ) ) {
			self::$debug = '';
			self::begin();

			/* translators: %s: site title */
			$subject = sprintf( __( 'CraftRoq Forms test email from %s', 'craftroq-forms' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
			$message = '<p>' . esc_html__( 'Good news: this site can send email.', 'craftroq-forms' ) . '</p><p>' . esc_html(
				'smtp' === $this->settings->get( 'mailer' )
					/* translators: %s: SMTP host */
					? sprintf( __( 'Sent through %s.', 'craftroq-forms' ), (string) $this->settings->get( 'smtp_host' ) )
					: __( 'Sent with the server\'s default mailer.', 'craftroq-forms' )
			) . '</p>';

			$sent = wp_mail(
				$to,
				$subject,
				$message,
				array(
					'Content-Type: text/html; charset=UTF-8',
					sprintf( 'From: %s <%s>', $this->settings->from_name(), $this->settings->from_email() ),
				)
			);

			self::end();
			self::log( array( $to ), $subject, $sent, __( 'Test email', 'craftroq-forms' ) );

			$result      = array(
				'sent'  => $sent,
				'to'    => $to,
				'error' => $sent ? '' : self::$last_error,
				'debug' => (string) self::$debug,
			);
			self::$debug = null;
		} else {
			$result = array(
				'sent'  => false,
				'to'    => $to,
				'error' => __( 'Please enter a valid email address.', 'craftroq-forms' ),
				'debug' => '',
			);
		}

		set_transient( 'crforms_test_email_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );

		wp_safe_redirect( admin_url( 'admin.php?page=craftroq-forms-settings&tab=email#crforms-test-email' ) );
		exit;
	}

	/**
	 * Empties the email log.
	 */
	public function clear_log(): void {
		if ( ! current_user_can( crforms_capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'craftroq-forms' ), 403 );
		}

		check_admin_referer( 'crforms_clear_email_log' );
		delete_option( self::LOG_OPTION );

		wp_safe_redirect( admin_url( 'admin.php?page=craftroq-forms-settings&tab=email#crforms-email-log' ) );
		exit;
	}

	/**
	 * Prints the test email card and the log below the Email settings.
	 */
	public static function render_tools(): void {
		$plugin = crforms();

		if ( ! $plugin ) {
			return;
		}

		$key    = 'crforms_test_email_' . get_current_user_id();
		$result = get_transient( $key );
		delete_transient( $key );

		$log = get_option( self::LOG_OPTION, array() );
		$log = is_array( $log ) ? array_reverse( $log ) : array();

		$plugin->template(
			'admin/email-tools',
			array(
				'result' => is_array( $result ) ? $result : null,
				'log'    => $log,
				'user'   => wp_get_current_user(),
			)
		);
	}
}
