<?php
/**
 * CAPTCHA providers.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Spam;

use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Google reCAPTCHA v2 and v3, hCaptcha and Cloudflare Turnstile.
 */
final class Captcha {

	/**
	 * Provider definitions.
	 *
	 * @var array<string, array{key: string, script: string, verify: string, field: string}>
	 */
	private const PROVIDERS = array(
		'recaptcha_v2' => array(
			'key'    => 'recaptcha',
			'script' => 'https://www.google.com/recaptcha/api.js?onload=crformsCaptchaReady&render=explicit',
			'verify' => 'https://www.google.com/recaptcha/api/siteverify',
			'field'  => 'g-recaptcha-response',
		),
		'recaptcha_v3' => array(
			'key'    => 'recaptcha',
			'script' => 'https://www.google.com/recaptcha/api.js?render=%s',
			'verify' => 'https://www.google.com/recaptcha/api/siteverify',
			'field'  => 'g-recaptcha-response',
		),
		'hcaptcha'     => array(
			'key'    => 'hcaptcha',
			'script' => 'https://js.hcaptcha.com/1/api.js?onload=crformsCaptchaReady&render=explicit', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- The CAPTCHA service's own script, loaded only when the site owner turns it on; see "External services" in readme.txt.
			'verify' => 'https://api.hcaptcha.com/siteverify',
			'field'  => 'h-captcha-response',
		),
		'turnstile'    => array(
			'key'    => 'turnstile',
			'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js?onload=crformsCaptchaReady&render=explicit', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- As above.
			'verify' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Server-side verification endpoint, not a file.
			'field'  => 'cf-turnstile-response',
		),
	);

	/**
	 * Provider worked out in this request, or null.
	 */
	private ?string $provider = null;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( private Settings $settings ) {}

	/**
	 * The configured provider, or 'none' when it is missing keys.
	 */
	public function provider(): string {
		if ( null !== $this->provider ) {
			return $this->provider;
		}

		$provider = (string) $this->settings->get( 'captcha_provider' );

		if ( ! isset( self::PROVIDERS[ $provider ] ) || '' === $this->site_key( $provider ) || '' === $this->secret_key( $provider ) ) {
			$provider = 'none';
		}

		$this->provider = $provider;

		return $provider;
	}

	/**
	 * Forgets the provider worked out earlier, e.g. after the settings changed.
	 */
	public function flush(): void {
		$this->provider = null;
	}

	/**
	 * Whether a form shows a CAPTCHA.
	 *
	 * @param Form $form Form.
	 */
	public function enabled_for( Form $form ): bool {
		return (bool) $form->setting( 'captcha' ) && 'none' !== $this->provider();
	}

	/**
	 * Enqueues the provider's script.
	 *
	 * @param string $after Handle of the script that renders the widgets, loaded first.
	 */
	public function enqueue( string $after = 'crforms' ): void {
		$provider = $this->provider();

		if ( 'none' === $provider ) {
			return;
		}

		$src = self::PROVIDERS[ $provider ]['script'];
		if ( 'recaptcha_v3' === $provider ) {
			$src = sprintf( $src, rawurlencode( $this->site_key( $provider ) ) );
		}

		// Third-party scripts carry no version; a query string would break their caching.
		if ( wp_script_is( 'crforms-captcha', 'registered' ) ) {
			// Registered already for the other renderer: make sure this one loads first as well.
			$script = wp_scripts()->registered['crforms-captcha'];
			if ( ! in_array( $after, $script->deps, true ) ) {
				$script->deps[] = $after;
			}
			wp_enqueue_script( 'crforms-captcha' );
			return;
		}

		wp_enqueue_script( 'crforms-captcha', $src, array( $after ), null, array( 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
	}

	/**
	 * Placeholder the front-end script turns into a widget.
	 */
	public function widget(): string {
		$provider = $this->provider();

		return sprintf(
			'<div class="crforms-captcha" data-provider="%1$s" data-sitekey="%2$s"></div>',
			esc_attr( $provider ),
			esc_attr( $this->site_key( $provider ) )
		);
	}

	/**
	 * Checks the token sent with a submission.
	 *
	 * @param array<string, mixed> $post   Unslashed POST data.
	 * @param string               $ip     Visitor IP.
	 * @param string               $action reCAPTCHA v3 action the token must have been issued for.
	 * @return true|\WP_Error
	 */
	public function verify( array $post, string $ip, string $action = 'submit' ): bool|\WP_Error {
		$provider = $this->provider();

		if ( 'none' === $provider ) {
			return true;
		}

		$definition = self::PROVIDERS[ $provider ];
		$token      = isset( $post[ $definition['field'] ] ) && is_string( $post[ $definition['field'] ] ) ? $post[ $definition['field'] ] : '';
		$failed     = new \WP_Error( 'captcha', __( 'Please complete the CAPTCHA and try again.', 'craftroq-forms' ) );

		if ( '' === $token ) {
			return $failed;
		}

		$response = wp_remote_post(
			$definition['verify'],
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => $this->secret_key( $provider ),
					'response' => $token,
					'remoteip' => $ip,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'captcha_unreachable', __( 'The CAPTCHA could not be checked. Please try again in a moment.', 'craftroq-forms' ) );
		}

		$result = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $result ) || empty( $result['success'] ) ) {
			return $failed;
		}

		// A token solved on another site that uses the same keys must not pass here.
		if ( ! $this->is_test_key( $provider ) && ! $this->hostname_matches( (string) ( $result['hostname'] ?? '' ) ) ) {
			return $failed;
		}

		if ( 'recaptcha_v3' === $provider && isset( $result['action'] ) && $action !== $result['action'] ) {
			return $failed;
		}

		if ( 'recaptcha_v3' === $provider ) {
			$threshold = (float) $this->settings->get( 'recaptcha_v3_threshold' );
			if ( (float) ( $result['score'] ?? 0 ) < $threshold ) {
				return new \WP_Error( 'captcha_score', __( 'Your submission looks automated. Please try again.', 'craftroq-forms' ) );
			}
		}

		return true;
	}

	/**
	 * Whether the site key is one of the providers' published test keys,
	 * which always pass and report a placeholder hostname.
	 *
	 * @param string $provider Provider.
	 */
	private function is_test_key( string $provider ): bool {
		$key = $this->site_key( $provider );

		return '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI' === $key
			|| (bool) preg_match( '/^(?:[12]0000000-ffff-ffff-ffff-0000000000\d\d|[123]x0{20}[A-Z]{2})$/', $key );
	}

	/**
	 * Whether the hostname a CAPTCHA was solved on belongs to this site.
	 * Providers leave it empty when domain checks are off for the key or for
	 * test keys, which is accepted.
	 *
	 * @param string $hostname Hostname reported by the provider.
	 */
	private function hostname_matches( string $hostname ): bool {
		if ( '' === $hostname ) {
			return true;
		}

		$hosts = array_filter(
			array(
				(string) wp_parse_url( home_url(), PHP_URL_HOST ),
				(string) wp_parse_url( site_url(), PHP_URL_HOST ),
			)
		);

		/**
		 * Filters the hostnames a CAPTCHA may be solved on, e.g. for a site
		 * served on several domains.
		 *
		 * @param string[] $hosts Hostnames.
		 */
		$hosts = array_map( 'strtolower', (array) apply_filters( 'crforms_captcha_hostnames', array_values( array_unique( $hosts ) ) ) );

		return in_array( strtolower( $hostname ), $hosts, true );
	}

	/**
	 * Site key for a provider.
	 *
	 * @param string $provider Provider.
	 */
	public function site_key( string $provider ): string {
		$key = self::PROVIDERS[ $provider ]['key'] ?? '';

		return '' !== $key ? trim( (string) $this->settings->get( $key . '_site_key' ) ) : '';
	}

	/**
	 * Secret key for a provider.
	 *
	 * @param string $provider Provider.
	 */
	private function secret_key( string $provider ): string {
		$key = self::PROVIDERS[ $provider ]['key'] ?? '';

		return '' !== $key ? trim( (string) $this->settings->get( $key . '_secret_key' ) ) : '';
	}
}
