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
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( private Settings $settings ) {}

	/**
	 * The configured provider, or 'none' when it is missing keys.
	 */
	public function provider(): string {
		$provider = (string) $this->settings->get( 'captcha_provider' );

		if ( ! isset( self::PROVIDERS[ $provider ] ) || '' === $this->site_key( $provider ) || '' === $this->secret_key( $provider ) ) {
			return 'none';
		}

		return $provider;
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
	 */
	public function enqueue(): void {
		$provider = $this->provider();

		if ( 'none' === $provider ) {
			return;
		}

		$src = self::PROVIDERS[ $provider ]['script'];
		if ( 'recaptcha_v3' === $provider ) {
			$src = sprintf( $src, rawurlencode( $this->site_key( $provider ) ) );
		}

		// Third-party scripts carry no version; a query string would break their caching.
		wp_enqueue_script( 'crforms-captcha', $src, array( 'crforms' ), null, array( 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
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
	 * @param array<string, mixed> $post Unslashed POST data.
	 * @param string               $ip   Visitor IP.
	 * @return true|\WP_Error
	 */
	public function verify( array $post, string $ip ): bool|\WP_Error {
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

		if ( 'recaptcha_v3' === $provider ) {
			$threshold = (float) $this->settings->get( 'recaptcha_v3_threshold' );
			if ( (float) ( $result['score'] ?? 0 ) < $threshold ) {
				return new \WP_Error( 'captcha_score', __( 'Your submission looks automated. Please try again.', 'craftroq-forms' ) );
			}
		}

		return true;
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
