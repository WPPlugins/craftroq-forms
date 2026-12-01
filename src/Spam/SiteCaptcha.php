<?php
/**
 * The CAPTCHA on WordPress and WooCommerce forms outside the plugin.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Spam;

use CraftRoq\CRForms\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the configured CAPTCHA to the login, registration, lost password and
 * comment forms, and to WooCommerce's My Account forms and classic checkout,
 * each switched on under Settings › Spam protection.
 *
 * Only real form submissions are checked: logins through XML-RPC, the REST
 * API with application passwords, and comments added in the admin are left
 * alone, since they have no CAPTCHA to send.
 *
 * Define CRFORMS_DISABLE_SITE_CAPTCHA as true in wp-config.php to turn all of
 * this off, e.g. if a wrong secret key ever locks you out of the login page.
 */
final class SiteCaptcha {

	/**
	 * Places the CAPTCHA can be added, with their setting keys.
	 */
	public const CONTEXTS = array(
		'login'            => 'captcha_on_login',
		'register'         => 'captcha_on_register',
		'lostpassword'     => 'captcha_on_lostpassword',
		'comments'         => 'captcha_on_comments',
		'woo_login'        => 'captcha_on_woo_login',
		'woo_register'     => 'captcha_on_woo_register',
		'woo_lostpassword' => 'captcha_on_woo_lostpassword',
		'woo_checkout'     => 'captcha_on_woo_checkout',
	);

	/**
	 * Verdicts already reached in this request, keyed by context. A token can
	 * be checked only once, and WooCommerce runs core's login and lost
	 * password hooks too.
	 *
	 * @var array<string, true|\WP_Error>
	 */
	private array $verdicts = array();

	/**
	 * Whether the widget script was enqueued.
	 */
	private bool $enqueued = false;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Hooks the forms that are switched on.
	 */
	public function register(): void {
		if ( defined( 'CRFORMS_DISABLE_SITE_CAPTCHA' ) && CRFORMS_DISABLE_SITE_CAPTCHA ) {
			return;
		}

		if ( $this->enabled( 'login' ) ) {
			add_action( 'login_form', array( $this, 'render_login' ) );
		}
		if ( $this->enabled( 'login' ) || $this->enabled( 'woo_login' ) ) {
			add_filter( 'authenticate', array( $this, 'check_login' ), 30 );
		}

		// XML-RPC cannot show a CAPTCHA, so bots use it to get around the one on the login page.
		if ( $this->enabled( 'login' ) && $this->plugin->settings()->get( 'captcha_block_xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', array( $this, 'remove_multicall' ) );
		}

		if ( $this->enabled( 'register' ) ) {
			add_action( 'register_form', array( $this, 'render_login' ) );
			add_filter( 'registration_errors', array( $this, 'check_register' ) );
		}

		if ( $this->enabled( 'lostpassword' ) ) {
			add_action( 'lostpassword_form', array( $this, 'render_login' ) );
		}
		if ( $this->enabled( 'lostpassword' ) || $this->enabled( 'woo_lostpassword' ) ) {
			add_action( 'lostpassword_post', array( $this, 'check_lostpassword' ) );
		}

		if ( $this->enabled( 'comments' ) ) {
			add_filter( 'comment_form_submit_field', array( $this, 'render_comment' ) );
			add_filter( 'preprocess_comment', array( $this, 'check_comment' ), 1 );
		}

		if ( $this->enabled( 'woo_login' ) ) {
			add_action( 'woocommerce_login_form', array( $this, 'render_front' ) );
		}
		if ( $this->enabled( 'woo_register' ) ) {
			add_action( 'woocommerce_register_form', array( $this, 'render_front' ) );
			add_filter( 'woocommerce_process_registration_errors', array( $this, 'check_woo_register' ) );
		}
		if ( $this->enabled( 'woo_lostpassword' ) ) {
			add_action( 'woocommerce_lostpassword_form', array( $this, 'render_front' ) );
		}
		if ( $this->enabled( 'woo_checkout' ) ) {
			add_action( 'woocommerce_review_order_before_submit', array( $this, 'render_checkout' ) );
			add_action( 'woocommerce_after_checkout_validation', array( $this, 'check_checkout' ), 10, 2 );
		}
	}

	/**
	 * Whether the CAPTCHA is switched on for a context and a provider is set up.
	 *
	 * @param string $context Context key from CONTEXTS.
	 */
	public function enabled( string $context ): bool {
		if ( ! isset( self::CONTEXTS[ $context ] ) || 'none' === $this->plugin->captcha()->provider() ) {
			return false;
		}

		$on = (bool) $this->plugin->settings()->get( self::CONTEXTS[ $context ] );

		if ( str_starts_with( $context, 'woo_' ) && ! class_exists( 'WooCommerce' ) ) {
			$on = false;
		}

		/**
		 * Filters whether the CAPTCHA protects a WordPress or WooCommerce form.
		 *
		 * @param bool   $on      Whether it is switched on in the settings.
		 * @param string $context login, register, lostpassword, comments, woo_login, woo_register, woo_lostpassword or woo_checkout.
		 */
		return (bool) apply_filters( 'crforms_site_captcha_enabled', $on, $context );
	}

	/**
	 * Prints the widget on wp-login.php, sized for its narrow box.
	 */
	public function render_login(): void {
		$this->enqueue();
		echo $this->widget( 'compact', 'login' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in widget().
	}

	/**
	 * Prints the widget in a WooCommerce My Account form.
	 */
	public function render_front(): void {
		$this->enqueue();
		echo $this->widget( 'normal', 'login' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in widget().
	}

	/**
	 * Prints the widget above the Place order button, unless the customer is logged in and skipped.
	 */
	public function render_checkout(): void {
		if ( $this->skips_user() ) {
			return;
		}

		$this->enqueue();
		echo $this->widget( 'normal', 'checkout' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in widget().
	}

	/**
	 * Adds the widget above the comment form's submit button.
	 *
	 * @param string $field Submit field markup.
	 */
	public function render_comment( string $field ): string {
		if ( $this->skips_user() ) {
			return $field;
		}

		$this->enqueue();

		return $this->widget( 'normal', 'comment' ) . $field;
	}

	/**
	 * Checks the CAPTCHA on a login from wp-login.php or WooCommerce's My Account.
	 *
	 * @param \WP_User|\WP_Error|null $user Result so far.
	 * @return \WP_User|\WP_Error|null
	 */
	public function check_login( $user ) {
		$context = $this->login_context();

		if ( null === $context || ! $this->enabled( $context ) ) {
			return $user;
		}

		$verdict = $this->verify( $context, 'login', true );

		return is_wp_error( $verdict ) ? $verdict : $user;
	}

	/**
	 * Removes system.multicall, which lets one request try hundreds of passwords.
	 *
	 * @param array<string, mixed> $methods XML-RPC methods.
	 * @return array<string, mixed>
	 */
	public function remove_multicall( array $methods ): array {
		unset( $methods['system.multicall'] );

		return $methods;
	}

	/**
	 * Checks the CAPTCHA on wp-login.php registration.
	 *
	 * @param \WP_Error $errors Registration errors.
	 */
	public function check_register( \WP_Error $errors ): \WP_Error {
		return $this->add_error( $errors, $this->verify( 'register', 'login', false ) );
	}

	/**
	 * Checks the CAPTCHA on WooCommerce registration.
	 *
	 * @param \WP_Error $errors Registration errors.
	 */
	public function check_woo_register( $errors ) {
		return $errors instanceof \WP_Error ? $this->add_error( $errors, $this->verify( 'woo_register', 'login', false ) ) : $errors;
	}

	/**
	 * Checks the CAPTCHA on a lost password request from wp-login.php or WooCommerce.
	 *
	 * @param \WP_Error $errors Errors.
	 */
	public function check_lostpassword( $errors ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detects which form was sent.
		$context = isset( $_POST['wc_reset_password'] ) ? 'woo_lostpassword' : ( $this->is_login_page() ? 'lostpassword' : null );

		if ( null === $context || ! $this->enabled( $context ) || ! $errors instanceof \WP_Error ) {
			return;
		}

		$this->add_error( $errors, $this->verify( $context, 'login', false ) );
	}

	/**
	 * Checks the CAPTCHA on a comment posted through wp-comments-post.php.
	 *
	 * @param array<string, mixed> $comment Comment data.
	 * @return array<string, mixed>
	 */
	public function check_comment( array $comment ): array {
		// Admin replies, REST, XML-RPC and pingbacks have no CAPTCHA to send.
		$type = (string) ( $comment['comment_type'] ?? '' );
		if ( 'wp-comments-post.php' !== ( $GLOBALS['pagenow'] ?? '' ) || in_array( $type, array( 'pingback', 'trackback' ), true ) || $this->skips_user() ) {
			return $comment;
		}

		$verdict = $this->verify( 'comments', 'comment', false );

		if ( is_wp_error( $verdict ) ) {
			wp_die(
				esc_html( $verdict->get_error_message() ),
				esc_html__( 'Comment not posted', 'craftroq-forms' ),
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}

		return $comment;
	}

	/**
	 * Checks the CAPTCHA when an order is placed through the classic checkout.
	 *
	 * @param array<string, mixed> $data   Posted checkout data.
	 * @param \WP_Error            $errors Checkout errors.
	 */
	public function check_checkout( $data, $errors ): void {
		if ( $this->skips_user() || ! $errors instanceof \WP_Error ) {
			return;
		}

		$this->add_error( $errors, $this->verify( 'woo_checkout', 'checkout', false ) );
	}

	/**
	 * Verifies the token for a context, once per request.
	 *
	 * @param string $context   Context key.
	 * @param string $action    reCAPTCHA v3 action.
	 * @param bool   $fail_open Let the request through when the provider cannot be reached, so
	 *                          an outage at the CAPTCHA service never locks people out of their accounts.
	 * @return true|\WP_Error
	 */
	private function verify( string $context, string $action, bool $fail_open ): bool|\WP_Error {
		// WooCommerce's login and lost password forms also run core's hooks; their token is checked once.
		$key = str_replace( 'woo_', '', $context );

		if ( ! isset( $this->verdicts[ $key ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The CAPTCHA token is the check; each form keeps its own nonce.
			$verdict = $this->plugin->captcha()->verify( wp_unslash( $_POST ), $this->ip(), $action );

			if ( $fail_open && is_wp_error( $verdict ) && 'captcha_unreachable' === $verdict->get_error_code() ) {
				$verdict = true;
			}

			$this->verdicts[ $key ] = $verdict;
		}

		return $this->verdicts[ $key ];
	}

	/**
	 * Which login form was sent, or null for logins without a form (XML-RPC, REST, wp_signon() in code).
	 */
	private function login_context(): ?string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Only detects which form was sent.
		if ( isset( $_POST['woocommerce-login-nonce'] ) ) {
			return 'woo_login';
		}

		if ( $this->is_login_page() && isset( $_POST['log'], $_POST['pwd'] ) ) {
			return 'login';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return null;
	}

	/**
	 * Whether this request is wp-login.php.
	 */
	private function is_login_page(): bool {
		return 'wp-login.php' === ( $GLOBALS['pagenow'] ?? '' ) || ( function_exists( 'is_login' ) && is_login() );
	}

	/**
	 * Whether logged-in users skip the CAPTCHA on comments and checkout.
	 */
	private function skips_user(): bool {
		return is_user_logged_in() && (bool) $this->plugin->settings()->get( 'captcha_skip_logged_in' );
	}

	/**
	 * Adds a failed verdict to a set of errors.
	 *
	 * @param \WP_Error      $errors  Errors.
	 * @param true|\WP_Error $verdict Verdict.
	 */
	private function add_error( \WP_Error $errors, bool|\WP_Error $verdict ): \WP_Error {
		if ( is_wp_error( $verdict ) ) {
			$errors->add( 'crforms_captcha', $verdict->get_error_message() );
		}

		return $errors;
	}

	/**
	 * Widget placeholder the script turns into a CAPTCHA.
	 *
	 * @param string $size   normal or compact.
	 * @param string $action reCAPTCHA v3 action.
	 */
	private function widget( string $size, string $action ): string {
		$captcha  = $this->plugin->captcha();
		$provider = $captcha->provider();

		return sprintf(
			'<div class="crforms-site-captcha" data-provider="%1$s" data-sitekey="%2$s" data-size="%3$s" data-action="%4$s"></div>',
			esc_attr( $provider ),
			esc_attr( $captcha->site_key( $provider ) ),
			esc_attr( $size ),
			esc_attr( $action )
		);
	}

	/**
	 * Enqueues the widget script and the provider's script, once.
	 */
	private function enqueue(): void {
		if ( $this->enqueued ) {
			return;
		}

		$this->enqueued = true;
		$enqueue        = function (): void {
			wp_enqueue_style( 'crforms-site-captcha', $this->plugin->url( 'assets/css/site-captcha.css' ), array(), CRFORMS_VERSION );
			wp_enqueue_script( 'crforms-site-captcha', $this->plugin->url( 'assets/js/site-captcha.js' ), array(), CRFORMS_VERSION, array( 'in_footer' => true ) );
			$this->plugin->captcha()->enqueue( 'crforms-site-captcha' );
		};

		// The forms print after the head; footer scripts and late styles still go out.
		if ( did_action( 'wp_enqueue_scripts' ) || did_action( 'login_enqueue_scripts' ) ) {
			$enqueue();
		} else {
			add_action( 'wp_enqueue_scripts', $enqueue );
			add_action( 'login_enqueue_scripts', $enqueue );
		}
	}

	/**
	 * The visitor's IP address.
	 */
	private function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/** This filter is documented in src/Submission/Handler.php */
		$ip = (string) apply_filters( 'crforms_visitor_ip', $ip );

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}
}
