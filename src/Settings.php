<?php
/**
 * Global plugin settings.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, describes and saves the site-wide settings.
 *
 * Settings live in one option. The schema describes the settings screen and
 * how each value is cleaned; add-ons add tabs and fields with the
 * crforms_settings_schema filter. Secrets marked as encrypted are stored
 * encrypted with a key derived from the site's salts.
 */
final class Settings {

	public const OPTION = 'crforms_settings';

	/**
	 * Prefix of encrypted values in the current format.
	 */
	private const PREFIX = 'enc2:';

	/**
	 * Settings stored encrypted.
	 */
	private const ENCRYPTED = array( 'smtp_password', 'recaptcha_secret_key', 'hcaptcha_secret_key', 'turnstile_secret_key' );

	/**
	 * Cached option value.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $values = null;

	/**
	 * Decrypted secrets, keyed by their stored (encrypted) value.
	 *
	 * @var array<string, string>
	 */
	private array $decrypted = array();

	/**
	 * Default values. Kept free of translations so it is safe to read early.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		$defaults = array(
			'load_css'                    => true,
			'currency'                    => 'USD',
			'from_name'                   => '',
			'from_email'                  => '',
			'mailer'                      => 'php',
			'smtp_preset'                 => 'custom',
			'smtp_host'                   => '',
			'smtp_port'                   => 587,
			'smtp_encryption'             => 'tls',
			'smtp_autotls'                => true,
			'smtp_auth'                   => true,
			'smtp_username'               => '',
			'smtp_password'               => '',
			'smtp_all_mail'               => true,
			'force_from'                  => false,
			'email_log'                   => true,
			'captcha_provider'            => 'none',
			'recaptcha_site_key'          => '',
			'recaptcha_secret_key'        => '',
			'recaptcha_v3_threshold'      => 0.5,
			'hcaptcha_site_key'           => '',
			'hcaptcha_secret_key'         => '',
			'turnstile_site_key'          => '',
			'turnstile_secret_key'        => '',
			'captcha_on_login'            => false,
			'captcha_on_register'         => false,
			'captcha_on_lostpassword'     => false,
			'captcha_on_comments'         => false,
			'captcha_on_woo_login'        => false,
			'captcha_on_woo_register'     => false,
			'captcha_on_woo_lostpassword' => false,
			'captcha_on_woo_checkout'     => false,
			'captcha_skip_logged_in'      => true,
			'captcha_block_xmlrpc'        => false,
			'store_ip'                    => true,
			'store_user_agent'            => true,
			'retention_days'              => 0,
			'protect_files'               => false,
			'delete_data'                 => false,
		);

		/**
		 * Filters the default global settings. Add-ons add defaults for their keys here.
		 *
		 * @param array<string, mixed> $defaults Default values.
		 */
		return (array) apply_filters( 'crforms_settings_defaults', $defaults );
	}

	/**
	 * One setting. Encrypted settings come back decrypted.
	 *
	 * @param string $key Setting key.
	 */
	public function get( string $key ): mixed {
		if ( 'smtp_password' === $key && defined( 'CRFORMS_SMTP_PASSWORD' ) ) {
			return (string) constant( 'CRFORMS_SMTP_PASSWORD' );
		}

		$values = $this->all();
		$value  = $values[ $key ] ?? null;

		if ( ! in_array( $key, self::encrypted_keys(), true ) ) {
			return $value;
		}

		// Decrypting is slow and some secrets are read many times per request.
		$value = (string) $value;

		return $this->decrypted[ $value ] ??= self::decrypt( $value );
	}

	/**
	 * Forgets the cached values, e.g. after the option changed.
	 */
	public function flush(): void {
		$this->values    = null;
		$this->decrypted = array();
	}

	/**
	 * All settings merged over the defaults. Encrypted values stay encrypted.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null === $this->values ) {
			$stored       = get_option( self::OPTION, array() );
			$this->values = array_merge( $this->defaults(), is_array( $stored ) ? $stored : array() );
		}

		return $this->values;
	}

	/**
	 * Sender name for notifications.
	 */
	public function from_name(): string {
		$name = (string) $this->get( 'from_name' );

		return '' !== $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Sender address for notifications.
	 */
	public function from_email(): string {
		$email = (string) $this->get( 'from_email' );

		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Whether plugin data should be removed when the plugin is deleted.
	 */
	public function delete_data_on_uninstall(): bool {
		return (bool) $this->get( 'delete_data' );
	}

	/**
	 * Common SMTP providers. Picking one fills in the server details.
	 *
	 * @return array<string, array{label: string, host: string, port: int, encryption: string}>
	 */
	public static function smtp_presets(): array {
		return array(
			'custom'     => array(
				'label'      => __( 'Other SMTP server', 'craftroq-forms' ),
				'host'       => '',
				'port'       => 587,
				'encryption' => 'tls',
			),
			'gmail'      => array(
				'label'      => 'Gmail / Google Workspace',
				'host'       => 'smtp.gmail.com',
				'port'       => 587,
				'encryption' => 'tls',
			),
			'outlook'    => array(
				'label'      => 'Outlook / Microsoft 365',
				'host'       => 'smtp.office365.com',
				'port'       => 587,
				'encryption' => 'tls',
			),
			'yahoo'      => array(
				'label'      => 'Yahoo Mail',
				'host'       => 'smtp.mail.yahoo.com',
				'port'       => 465,
				'encryption' => 'ssl',
			),
			'zoho'       => array(
				'label'      => 'Zoho Mail',
				'host'       => 'smtp.zoho.com',
				'port'       => 465,
				'encryption' => 'ssl',
			),
			'sendgrid'   => array(
				'label'      => 'SendGrid',
				'host'       => 'smtp.sendgrid.net',
				'port'       => 587,
				'encryption' => 'tls',
			),
			'mailgun'    => array(
				'label'      => 'Mailgun',
				'host'       => 'smtp.mailgun.org',
				'port'       => 587,
				'encryption' => 'tls',
			),
			'brevo'      => array(
				'label'      => 'Brevo (Sendinblue)',
				'host'       => 'smtp-relay.brevo.com',
				'port'       => 587,
				'encryption' => 'tls',
			),
			'postmark'   => array(
				'label'      => 'Postmark',
				'host'       => 'smtp.postmarkapp.com',
				'port'       => 587,
				'encryption' => 'tls',
			),
			'ses'        => array(
				'label'      => 'Amazon SES (us-east-1)',
				'host'       => 'email-smtp.us-east-1.amazonaws.com', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- An SMTP server name, not a file.
				'port'       => 587,
				'encryption' => 'tls',
			),
			'mailersend' => array(
				'label'      => 'MailerSend',
				'host'       => 'smtp.mailersend.net',
				'port'       => 587,
				'encryption' => 'tls',
			),
		);
	}

	/**
	 * The settings screen: tabs, each with fields or a render callback.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function schema(): array {
		$smtp    = array( 'mailer' => array( 'smtp' ) );
		$presets = array();
		foreach ( self::smtp_presets() as $key => $preset ) {
			$presets[ $key ] = $preset['label'];
		}

		$any_captcha = array( 'captcha_provider' => array( 'recaptcha_v2', 'recaptcha_v3', 'hcaptcha', 'turnstile' ) );
		$site        = array(
			'captcha_on_login'        => array(
				'type'        => 'checkbox',
				'label'       => __( 'Protect the WordPress login form', 'craftroq-forms' ),
				'description' => __( 'Also use the CAPTCHA outside your forms. If a wrong key ever locks you out, add define( \'CRFORMS_DISABLE_SITE_CAPTCHA\', true ); to wp-config.php.', 'craftroq-forms' ),
				'show'        => $any_captcha,
			),
			'captcha_block_xmlrpc'    => array(
				'type'        => 'checkbox',
				'label'       => __( 'Turn off XML-RPC while the login form is protected', 'craftroq-forms' ),
				'description' => __( 'XML-RPC logins cannot show a CAPTCHA, so bots use them to guess passwords. Leave this off if you use the WordPress mobile app or a service such as Jetpack that needs XML-RPC.', 'craftroq-forms' ),
				'show'        => $any_captcha,
			),
			'captcha_on_register'     => array(
				'type'  => 'checkbox',
				'label' => __( 'Protect the WordPress registration form', 'craftroq-forms' ),
				'show'  => $any_captcha,
			),
			'captcha_on_lostpassword' => array(
				'type'  => 'checkbox',
				'label' => __( 'Protect the WordPress lost password form', 'craftroq-forms' ),
				'show'  => $any_captcha,
			),
			'captcha_on_comments'     => array(
				'type'  => 'checkbox',
				'label' => __( 'Protect comment forms', 'craftroq-forms' ),
				'show'  => $any_captcha,
			),
		);

		if ( class_exists( 'WooCommerce' ) ) {
			$site += array(
				'captcha_on_woo_login'        => array(
					'type'  => 'checkbox',
					'label' => __( 'Protect the WooCommerce login form', 'craftroq-forms' ),
					'show'  => $any_captcha,
				),
				'captcha_on_woo_register'     => array(
					'type'  => 'checkbox',
					'label' => __( 'Protect the WooCommerce registration form', 'craftroq-forms' ),
					'show'  => $any_captcha,
				),
				'captcha_on_woo_lostpassword' => array(
					'type'  => 'checkbox',
					'label' => __( 'Protect the WooCommerce lost password form', 'craftroq-forms' ),
					'show'  => $any_captcha,
				),
				'captcha_on_woo_checkout'     => array(
					'type'        => 'checkbox',
					'label'       => __( 'Protect the WooCommerce checkout', 'craftroq-forms' ),
					'description' => __( 'Works with the classic checkout (the [woocommerce_checkout] shortcode), not the Checkout block.', 'craftroq-forms' ),
					'show'        => $any_captcha,
				),
			);
		}

		$site['captcha_skip_logged_in'] = array(
			'type'  => 'checkbox',
			'label' => __( 'Skip the CAPTCHA on comments and checkout for logged-in users', 'craftroq-forms' ),
			'show'  => $any_captcha,
		);

		$schema = array(
			'general' => array(
				'label'  => __( 'General', 'craftroq-forms' ),
				'icon'   => 'settings',
				'fields' => array(
					'load_css' => array(
						'type'  => 'checkbox',
						'label' => __( 'Form styles', 'craftroq-forms' ),
						'help'  => __( 'Load the CraftRoq Forms stylesheet. Turn off to style forms entirely from your theme.', 'craftroq-forms' ),
					),
					'currency' => array(
						'type'        => 'select',
						'label'       => __( 'Currency', 'craftroq-forms' ),
						'description' => __( 'Used by product, calculation and total fields, and by payments.', 'craftroq-forms' ),
						'options'     => array_combine( array_keys( Payments\Currency::all() ), array_map( fn( $code, $info ) => $code . ' (' . trim( $info[0] ) . ')', array_keys( Payments\Currency::all() ), Payments\Currency::all() ) ),
					),
				),
			),
			'email'   => array(
				'label'  => __( 'Email & SMTP', 'craftroq-forms' ),
				'icon'   => 'mail',
				'intro'  => __( 'Many hosts block or spam-filter mail sent from PHP. Send through an SMTP server, such as your email provider or a service like SendGrid or Brevo, so notifications arrive reliably.', 'craftroq-forms' ),
				'fields' => array(
					'from_name'       => array(
						'type'        => 'text',
						'label'       => __( 'Sender name', 'craftroq-forms' ),
						'description' => __( 'Used for notification emails unless a form sets its own. Leave empty to use the site title.', 'craftroq-forms' ),
					),
					'from_email'      => array(
						'type'        => 'email',
						'label'       => __( 'Sender email', 'craftroq-forms' ),
						'description' => __( 'Use an address on your own domain, or the address of your SMTP account. Leave empty to use the site admin email.', 'craftroq-forms' ),
					),
					'force_from'      => array(
						'type'  => 'checkbox',
						'label' => __( 'Force sender', 'craftroq-forms' ),
						'help'  => __( 'Use this name and address for every email this site sends, not only form notifications.', 'craftroq-forms' ),
					),
					'mailer'          => array(
						'type'    => 'select',
						'label'   => __( 'Send email with', 'craftroq-forms' ),
						'options' => array(
							'php'  => __( 'Default (PHP mail on your server)', 'craftroq-forms' ),
							'smtp' => __( 'SMTP server', 'craftroq-forms' ),
						),
					),
					'smtp_preset'     => array(
						'type'    => 'select',
						'label'   => __( 'Provider', 'craftroq-forms' ),
						'options' => $presets,
						'presets' => self::smtp_presets(),
						'show'    => $smtp,
					),
					'smtp_host'       => array(
						'type'        => 'text',
						'label'       => __( 'SMTP host', 'craftroq-forms' ),
						'placeholder' => 'smtp.example.com',
						'show'        => $smtp,
					),
					'smtp_port'       => array(
						'type'  => 'number',
						'label' => __( 'SMTP port', 'craftroq-forms' ),
						'min'   => 1,
						'max'   => 65535,
						'step'  => 1,
						'show'  => $smtp,
					),
					'smtp_encryption' => array(
						'type'    => 'select',
						'label'   => __( 'Encryption', 'craftroq-forms' ),
						'options' => array(
							'tls'  => __( 'TLS (STARTTLS, usually port 587)', 'craftroq-forms' ),
							'ssl'  => __( 'SSL (usually port 465)', 'craftroq-forms' ),
							'none' => __( 'None (usually port 25)', 'craftroq-forms' ),
						),
						'show'    => $smtp,
					),
					'smtp_autotls'    => array(
						'type'  => 'checkbox',
						'label' => __( 'Auto TLS', 'craftroq-forms' ),
						'help'  => __( 'Upgrade to TLS when the server offers it. Turn off only if your server has a broken certificate.', 'craftroq-forms' ),
						'show'  => array(
							'mailer'          => array( 'smtp' ),
							'smtp_encryption' => array( 'none' ),
						),
					),
					'smtp_auth'       => array(
						'type'  => 'checkbox',
						'label' => __( 'Authentication', 'craftroq-forms' ),
						'help'  => __( 'The server requires a username and password (almost all do).', 'craftroq-forms' ),
						'show'  => $smtp,
					),
					'smtp_username'   => array(
						'type'         => 'text',
						'label'        => __( 'Username', 'craftroq-forms' ),
						'autocomplete' => 'off',
						'show'         => array(
							'mailer'    => array( 'smtp' ),
							'smtp_auth' => array( 'true' ),
						),
					),
					'smtp_password'   => array(
						'type'        => 'password',
						'label'       => __( 'Password', 'craftroq-forms' ),
						'description' => defined( 'CRFORMS_SMTP_PASSWORD' )
							? __( 'Set with the CRFORMS_SMTP_PASSWORD constant in wp-config.php.', 'craftroq-forms' )
							: __( 'Stored encrypted. For Gmail and Outlook use an app password. You can also define CRFORMS_SMTP_PASSWORD in wp-config.php.', 'craftroq-forms' ),
						'locked'      => defined( 'CRFORMS_SMTP_PASSWORD' ),
						'show'        => array(
							'mailer'    => array( 'smtp' ),
							'smtp_auth' => array( 'true' ),
						),
					),
					'smtp_all_mail'   => array(
						'type'  => 'checkbox',
						'label' => __( 'All site email', 'craftroq-forms' ),
						'help'  => __( 'Send every email from this site through SMTP: password resets, WooCommerce orders and so on. Turn off to use SMTP for form notifications only.', 'craftroq-forms' ),
						'show'  => $smtp,
					),
					'email_log'       => array(
						'type'  => 'checkbox',
						'label' => __( 'Email log', 'craftroq-forms' ),
						'help'  => __( 'Keep a list of the last 50 notification emails and whether they were sent.', 'craftroq-forms' ),
					),
				),
				'after'  => array( Notifications\Smtp::class, 'render_tools' ),
			),
			'spam'    => array(
				'label'  => __( 'Spam protection', 'craftroq-forms' ),
				'icon'   => 'shield',
				'intro'  => __( 'Every form has a hidden honeypot and a submit-time check. Add a CAPTCHA here for stronger protection, then switch it on in each form\'s settings, and below for your login, registration, comment and shop forms.', 'craftroq-forms' ),
				'fields' => array(
					'captcha_provider'       => array(
						'type'    => 'select',
						'label'   => __( 'CAPTCHA provider', 'craftroq-forms' ),
						'options' => array(
							'none'         => __( 'None', 'craftroq-forms' ),
							'recaptcha_v2' => __( 'Google reCAPTCHA v2 (checkbox)', 'craftroq-forms' ),
							'recaptcha_v3' => __( 'Google reCAPTCHA v3 (invisible)', 'craftroq-forms' ),
							'hcaptcha'     => __( 'hCaptcha', 'craftroq-forms' ),
							'turnstile'    => __( 'Cloudflare Turnstile', 'craftroq-forms' ),
						),
					),
					'recaptcha_site_key'     => array(
						'type'  => 'text',
						'label' => __( 'reCAPTCHA site key', 'craftroq-forms' ),
						'show'  => array( 'captcha_provider' => array( 'recaptcha_v2', 'recaptcha_v3' ) ),
					),
					'recaptcha_secret_key'   => array(
						'type'  => 'password',
						'label' => __( 'reCAPTCHA secret key', 'craftroq-forms' ),
						'show'  => array( 'captcha_provider' => array( 'recaptcha_v2', 'recaptcha_v3' ) ),
					),
					'recaptcha_v3_threshold' => array(
						'type'        => 'number',
						'label'       => __( 'reCAPTCHA v3 score threshold', 'craftroq-forms' ),
						'description' => __( 'Between 0 and 1. Submissions scoring lower are rejected. 0.5 suits most sites.', 'craftroq-forms' ),
						'min'         => 0,
						'max'         => 1,
						'step'        => 0.1,
						'show'        => array( 'captcha_provider' => array( 'recaptcha_v3' ) ),
					),
					'hcaptcha_site_key'      => array(
						'type'  => 'text',
						'label' => __( 'hCaptcha site key', 'craftroq-forms' ),
						'show'  => array( 'captcha_provider' => array( 'hcaptcha' ) ),
					),
					'hcaptcha_secret_key'    => array(
						'type'  => 'password',
						'label' => __( 'hCaptcha secret key', 'craftroq-forms' ),
						'show'  => array( 'captcha_provider' => array( 'hcaptcha' ) ),
					),
					'turnstile_site_key'     => array(
						'type'  => 'text',
						'label' => __( 'Turnstile site key', 'craftroq-forms' ),
						'show'  => array( 'captcha_provider' => array( 'turnstile' ) ),
					),
					'turnstile_secret_key'   => array(
						'type'  => 'password',
						'label' => __( 'Turnstile secret key', 'craftroq-forms' ),
						'show'  => array( 'captcha_provider' => array( 'turnstile' ) ),
					),
				) + $site,
			),
			'privacy' => array(
				'label'  => __( 'Privacy & data', 'craftroq-forms' ),
				'icon'   => 'lock',
				'fields' => array(
					'store_ip'         => array(
						'type'  => 'checkbox',
						'label' => __( 'IP addresses', 'craftroq-forms' ),
						'help'  => __( 'Store the visitor\'s IP address with each entry.', 'craftroq-forms' ),
					),
					'store_user_agent' => array(
						'type'  => 'checkbox',
						'label' => __( 'Browser details', 'craftroq-forms' ),
						'help'  => __( 'Store the visitor\'s browser user agent with each entry.', 'craftroq-forms' ),
					),
					'retention_days'   => array(
						'type'        => 'number',
						'label'       => __( 'Delete entries after (days)', 'craftroq-forms' ),
						'description' => __( 'Entries older than this are deleted automatically once a day. 0 keeps entries forever.', 'craftroq-forms' ),
						'min'         => 0,
						'step'        => 1,
					),
					'protect_files'    => array(
						'type'  => 'checkbox',
						'label' => __( 'Protect uploaded files', 'craftroq-forms' ),
						'help'  => __( 'Only users who can manage forms can open uploaded files and signatures; links in emails ask them to log in. Direct links are blocked on Apache. On nginx, also deny access to wp-content/uploads/craftroq-forms in the server configuration.', 'craftroq-forms' ),
					),
					'delete_data'      => array(
						'type'  => 'checkbox',
						'label' => __( 'Uninstall', 'craftroq-forms' ),
						'help'  => __( 'Delete all forms, entries and settings when the plugin is deleted.', 'craftroq-forms' ),
					),
				),
			),
		);

		/**
		 * Filters the settings screen schema. Add tabs or fields here.
		 *
		 * A tab is an array with 'label', an optional 'icon' and either 'fields'
		 * (key => field) or 'render' (a callable that prints the tab and handles
		 * its own saving). 'after' is printed below the fields.
		 *
		 * @param array<string, array<string, mixed>> $schema Settings schema.
		 */
		return (array) apply_filters( 'crforms_settings_schema', $schema );
	}

	/**
	 * Cleans and saves the fields of one tab.
	 *
	 * @param string               $tab   Tab key.
	 * @param array<string, mixed> $input Submitted values, already unslashed.
	 * @param string[]             $clear Secret keys to remove.
	 */
	public function save_tab( string $tab, array $input, array $clear = array() ): void {
		$schema = $this->schema();

		if ( empty( $schema[ $tab ]['fields'] ) ) {
			return;
		}

		$values = $this->all();

		foreach ( $schema[ $tab ]['fields'] as $key => $field ) {
			$type = (string) ( $field['type'] ?? 'text' );
			$raw  = $input[ $key ] ?? null;

			if ( 'password' === $type && in_array( $key, $clear, true ) && empty( $field['locked'] ) ) {
				$values[ $key ] = '';
				continue;
			}

			// Secrets are never printed back, so an empty box means "keep the saved one".
			if ( 'password' === $type && ( null === $raw || '' === $raw || ! empty( $field['locked'] ) ) ) {
				continue;
			}

			$clean = $this->clean( $field, $raw );

			$values[ $key ] = in_array( $key, self::encrypted_keys(), true ) ? self::encrypt( (string) $clean ) : $clean;
		}

		update_option( self::OPTION, $this->encrypt_secrets( $values ) );
		$this->values = null;
	}

	/**
	 * Re-encrypts saved secrets in the current format. Runs on upgrade, so
	 * secrets saved in plain text or the older format are protected.
	 */
	public function upgrade_secrets(): void {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) || array() === $stored ) {
			return;
		}

		$upgraded = $this->encrypt_secrets( $stored );

		if ( $upgraded !== $stored ) {
			update_option( self::OPTION, $upgraded );
			$this->values = null;
		}
	}

	/**
	 * Encrypts every secret that is not yet in the current format.
	 *
	 * @param array<string, mixed> $values Settings.
	 * @return array<string, mixed>
	 */
	private function encrypt_secrets( array $values ): array {
		foreach ( self::encrypted_keys() as $key ) {
			$value = (string) ( $values[ $key ] ?? '' );

			if ( '' !== $value && ! str_starts_with( $value, self::PREFIX ) ) {
				$values[ $key ] = self::encrypt( self::decrypt( $value ) );
			}
		}

		return $values;
	}

	/**
	 * Keys of settings stored encrypted.
	 *
	 * @return string[]
	 */
	private static function encrypted_keys(): array {
		/**
		 * Filters which settings are stored encrypted. Add-ons add their API secrets here.
		 *
		 * @param string[] $keys Setting keys.
		 */
		return (array) apply_filters( 'crforms_encrypted_settings', self::ENCRYPTED );
	}

	/**
	 * Whether a secret setting has a saved value.
	 *
	 * @param string $key Setting key.
	 */
	public function has_secret( string $key ): bool {
		return '' !== (string) $this->get( $key );
	}

	/**
	 * Cleans one value according to its field definition.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Raw value.
	 */
	private function clean( array $field, mixed $value ): mixed {
		switch ( $field['type'] ?? 'text' ) {
			case 'checkbox':
				return ! empty( $value );

			case 'number':
				$number = is_numeric( $value ) ? (float) $value : 0.0;
				if ( isset( $field['min'] ) ) {
					$number = max( (float) $field['min'], $number );
				}
				if ( isset( $field['max'] ) ) {
					$number = min( (float) $field['max'], $number );
				}
				return ( isset( $field['step'] ) && 1 === $field['step'] ) ? (int) $number : $number;

			case 'email':
				return sanitize_email( (string) $value );

			case 'select':
				$options = array_map( 'strval', array_keys( $field['options'] ?? array() ) );
				return in_array( (string) $value, $options, true ) ? (string) $value : ( $options[0] ?? '' );

			case 'textarea':
				return sanitize_textarea_field( (string) $value );

			case 'password':
				// Keep every character: passwords may contain anything except line breaks.
				return trim( str_replace( array( "\r", "\n", "\0" ), '', (string) $value ) );

			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Encryption key derived from the site's salts.
	 */
	private static function key(): string {
		return hash( 'sha256', wp_salt( 'auth' ) . 'crforms', true );
	}

	/**
	 * Key for the integrity check, kept apart from the encryption key.
	 */
	private static function mac_key(): string {
		return hash( 'sha256', wp_salt( 'auth' ) . 'crforms-mac', true );
	}

	/**
	 * Encrypts a secret. Falls back to plain text without OpenSSL.
	 *
	 * @param string $plain Plain value.
	 */
	public static function encrypt( string $plain ): string {
		if ( '' === $plain || ! function_exists( 'openssl_encrypt' ) ) {
			return $plain;
		}

		$iv     = random_bytes( 16 );
		$cipher = openssl_encrypt( $plain, 'aes-256-ctr', self::key(), OPENSSL_RAW_DATA, $iv );

		if ( false === $cipher ) {
			return $plain;
		}

		$mac = hash_hmac( 'sha256', $iv . $cipher, self::mac_key(), true );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storing binary ciphertext.
		return self::PREFIX . base64_encode( $iv . $mac . $cipher );
	}

	/**
	 * Decrypts a secret. Values saved before encryption come back unchanged.
	 *
	 * @param string $stored Stored value.
	 */
	public static function decrypt( string $stored ): string {
		if ( str_starts_with( $stored, self::PREFIX ) ) {
			return self::decrypt_v2( substr( $stored, strlen( self::PREFIX ) ) );
		}

		if ( ! str_starts_with( $stored, 'enc:' ) || ! function_exists( 'openssl_decrypt' ) ) {
			return $stored;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reading binary ciphertext.
		$raw = base64_decode( substr( $stored, 4 ), true );

		if ( false === $raw || strlen( $raw ) < 17 ) {
			return '';
		}

		$plain = openssl_decrypt( substr( $raw, 16 ), 'aes-256-ctr', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );

		return false === $plain ? '' : $plain;
	}

	/**
	 * Decrypts the current format: IV, HMAC, ciphertext. A value whose HMAC
	 * does not match, e.g. after the site's salts change, reads as no secret
	 * rather than as garbage.
	 *
	 * @param string $encoded Base64 data after the prefix.
	 */
	private static function decrypt_v2( string $encoded ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reading binary ciphertext.
		$raw = base64_decode( $encoded, true );

		if ( false === $raw || strlen( $raw ) < 49 || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$iv     = substr( $raw, 0, 16 );
		$mac    = substr( $raw, 16, 32 );
		$cipher = substr( $raw, 48 );

		if ( ! hash_equals( hash_hmac( 'sha256', $iv . $cipher, self::mac_key(), true ), $mac ) ) {
			return '';
		}

		$plain = openssl_decrypt( $cipher, 'aes-256-ctr', self::key(), OPENSSL_RAW_DATA, $iv );

		return false === $plain ? '' : $plain;
	}
}
