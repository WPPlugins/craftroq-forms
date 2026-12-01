<?php
/**
 * Describes the per-form settings shown in the builder.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Sections of controls on the builder's Settings tab. The same schema drives
 * the builder UI and the server-side cleaning of saved settings.
 */
final class SettingsSchema {

	/**
	 * Every section, keyed by ID. Each has a 'label', an 'icon' and 'controls',
	 * or 'locked' => true for a Pro feature shown as an upgrade prompt.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function sections(): array {
		$sections = array(
			'general'       => array(
				'label'    => __( 'General', 'craftroq-forms' ),
				'icon'     => 'settings',
				'controls' => array(
					'description'          => array(
						'type'  => 'textarea',
						'label' => __( 'Form description', 'craftroq-forms' ),
						'help'  => __( 'Shown above the fields when the form is embedded with its description.', 'craftroq-forms' ),
					),
					'submit_text'          => array(
						'type'  => 'text',
						'label' => __( 'Submit button text', 'craftroq-forms' ),
					),
					'submit_progress_text' => array(
						'type'  => 'text',
						'label' => __( 'Submit button text while sending', 'craftroq-forms' ),
					),
					'label_placement'      => array(
						'type'    => 'select',
						'label'   => __( 'Label placement', 'craftroq-forms' ),
						'options' => array(
							'top'  => __( 'Above fields', 'craftroq-forms' ),
							'left' => __( 'Left of fields', 'craftroq-forms' ),
						),
					),
					'css_class'            => array(
						'type'  => 'text',
						'label' => __( 'Form CSS classes', 'craftroq-forms' ),
					),
					'store_entries'        => array(
						'type'  => 'checkbox',
						'label' => __( 'Store entries in the database', 'craftroq-forms' ),
						'help'  => __( 'Turn off to only send notification emails.', 'craftroq-forms' ),
					),
					'progress_style'       => array(
						'type'    => 'select',
						'label'   => __( 'Multi-step progress', 'craftroq-forms' ),
						'help'    => __( 'Used when the form has page breaks.', 'craftroq-forms' ),
						'options' => array(
							'bar'   => __( 'Progress bar', 'craftroq-forms' ),
							'steps' => __( 'Step titles', 'craftroq-forms' ),
							'none'  => __( 'None', 'craftroq-forms' ),
						),
					),
					'first_step_title'     => array(
						'type'  => 'text',
						'label' => __( 'Title of the first step', 'craftroq-forms' ),
						'show'  => array( 'progress_style' => array( 'bar', 'steps' ) ),
					),
					'save_resume'          => array(
						'type'  => 'checkbox',
						'label' => __( 'Let visitors save and continue later', 'craftroq-forms' ),
						'help'  => __( 'Adds a button that saves the answers and gives the visitor a private link to finish the form, which they can also have emailed to them. Files and signatures are not saved.', 'craftroq-forms' ),
					),
					'save_resume_text'     => array(
						'type'  => 'text',
						'label' => __( 'Save button text', 'craftroq-forms' ),
						'show'  => array( 'save_resume' => array( 'true' ) ),
					),
				),
			),
			'confirmation'  => array(
				'label'    => __( 'Confirmation', 'craftroq-forms' ),
				'icon'     => 'check-circle',
				'controls' => array(
					'confirmation_type'    => array(
						'type'    => 'select',
						'label'   => __( 'After submission', 'craftroq-forms' ),
						'options' => array(
							'message' => __( 'Show a message', 'craftroq-forms' ),
							'page'    => __( 'Go to a page on this site', 'craftroq-forms' ),
							'url'     => __( 'Go to a URL', 'craftroq-forms' ),
						),
					),
					'confirmation_message' => array(
						'type'  => 'html',
						'label' => __( 'Message', 'craftroq-forms' ),
						'tags'  => 'entry',
						'rows'  => 5,
						'show'  => array( 'confirmation_type' => array( 'message' ) ),
					),
					'hide_form'            => array(
						'type'  => 'checkbox',
						'label' => __( 'Hide the form after a successful submission', 'craftroq-forms' ),
						'show'  => array( 'confirmation_type' => array( 'message' ) ),
					),
					'confirmation_page'    => array(
						'type'  => 'page_select',
						'label' => __( 'Page', 'craftroq-forms' ),
						'show'  => array( 'confirmation_type' => array( 'page' ) ),
					),
					'confirmation_url'     => array(
						'type'        => 'url',
						'label'       => __( 'URL', 'craftroq-forms' ),
						'placeholder' => 'https://',
						'show'        => array( 'confirmation_type' => array( 'url' ) ),
					),
				),
			),
			'notifications' => array(
				'label'    => __( 'Notifications', 'craftroq-forms' ),
				'icon'     => 'bell',
				'controls' => array(
					'notifications' => array(
						'type'      => 'repeater',
						'label'     => __( 'Email notifications', 'craftroq-forms' ),
						'add_label' => __( 'Add notification', 'craftroq-forms' ),
						'title_key' => 'name',
						'controls'  => array(
							'enabled'    => array(
								'type'  => 'checkbox',
								'label' => __( 'Enabled', 'craftroq-forms' ),
							),
							'name'       => array(
								'type'  => 'text',
								'label' => __( 'Name', 'craftroq-forms' ),
								'help'  => __( 'For your reference only.', 'craftroq-forms' ),
							),
							'to'         => array(
								'type'  => 'text',
								'label' => __( 'Send to', 'craftroq-forms' ),
								'help'  => __( 'Separate several addresses with commas. Use {field:ID} to email the visitor.', 'craftroq-forms' ),
								'tags'  => 'entry',
							),
							'cc'         => array(
								'type'  => 'text',
								'label' => __( 'CC', 'craftroq-forms' ),
								'tags'  => 'entry',
							),
							'bcc'        => array(
								'type'  => 'text',
								'label' => __( 'BCC', 'craftroq-forms' ),
								'tags'  => 'entry',
							),
							'subject'    => array(
								'type'  => 'text',
								'label' => __( 'Subject', 'craftroq-forms' ),
								'tags'  => 'entry',
							),
							'from_name'  => array(
								'type'  => 'text',
								'label' => __( 'From name', 'craftroq-forms' ),
								'help'  => __( 'Leave empty to use the default from Settings.', 'craftroq-forms' ),
								'tags'  => 'entry',
							),
							'from_email' => array(
								'type'  => 'text',
								'label' => __( 'From email', 'craftroq-forms' ),
								'help'  => __( 'Leave empty to use the default from Settings.', 'craftroq-forms' ),
							),
							'reply_to'   => array(
								'type'  => 'text',
								'label' => __( 'Reply-to', 'craftroq-forms' ),
								'help'  => __( 'Leave empty to reply to the first email address the visitor entered.', 'craftroq-forms' ),
								'tags'  => 'entry',
							),
							'message'    => array(
								'type'  => 'html',
								'label' => __( 'Message', 'craftroq-forms' ),
								'tags'  => 'entry',
								'rows'  => 8,
							),
						),
						'defaults'  => array(
							'enabled'    => true,
							'name'       => __( 'Notification', 'craftroq-forms' ),
							'to'         => '{admin_email}',
							'cc'         => '',
							'bcc'        => '',
							'subject'    => __( 'New entry: {form_title}', 'craftroq-forms' ),
							'from_name'  => '',
							'from_email' => '',
							'reply_to'   => '',
							'message'    => '{all_fields}',
						),
					),
				),
			),
			'spam'          => array(
				'label'    => __( 'Spam protection', 'craftroq-forms' ),
				'icon'     => 'shield',
				'controls' => array(
					'honeypot'   => array(
						'type'  => 'checkbox',
						'label' => __( 'Honeypot', 'craftroq-forms' ),
						'help'  => __( 'A hidden field that only bots fill in.', 'craftroq-forms' ),
					),
					'time_check' => array(
						'type'  => 'checkbox',
						'label' => __( 'Reject instant submissions', 'craftroq-forms' ),
						'help'  => __( 'Rejects forms sent within two seconds of loading, which people cannot do.', 'craftroq-forms' ),
					),
					'captcha'    => array(
						'type'  => 'checkbox',
						'label' => __( 'CAPTCHA', 'craftroq-forms' ),
						'help'  => __( 'Uses the provider chosen in CraftRoq Forms › Settings › Spam protection.', 'craftroq-forms' ),
					),
				),
			),
		);

		/**
		 * Filters the sections on the builder's Settings tab.
		 *
		 * @param array<string, array<string, mixed>> $sections Sections.
		 */
		$sections = (array) apply_filters( 'crforms_form_settings_schema', $sections );

		if ( ! crforms_is_pro() ) {
			$sections += self::locked_sections();
		}

		return $sections;
	}

	/**
	 * Pro features shown as upgrade prompts in the free plugin.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function locked_sections(): array {
		return array(
			'restrictions' => array(
				'label'       => __( 'Scheduling & limits', 'craftroq-forms' ),
				'icon'        => 'clock',
				'locked'      => true,
				'description' => __( 'Open and close the form on set dates, cap the number of entries and limit the form to logged-in users.', 'craftroq-forms' ),
			),
			'styling'      => array(
				'label'       => __( 'Form styler', 'craftroq-forms' ),
				'icon'        => 'palette',
				'locked'      => true,
				'description' => __( 'Pick colours, corner radius and button style without CSS, or add custom CSS to this form.', 'craftroq-forms' ),
			),
			'webhooks'     => array(
				'label'       => __( 'Webhooks', 'craftroq-forms' ),
				'icon'        => 'webhook',
				'locked'      => true,
				'description' => __( 'Send every entry to Zapier, Make, n8n or your own app.', 'craftroq-forms' ),
			),
			'payments'     => array(
				'label'       => __( 'Payments', 'craftroq-forms' ),
				'icon'        => 'card',
				'locked'      => true,
				'description' => __( 'Take payment for the order total with Stripe or PayPal, and send notifications only once the payment is complete.', 'craftroq-forms' ),
			),
			'mailchimp'    => array(
				'label'       => __( 'Mailchimp & CRMs', 'craftroq-forms' ),
				'icon'        => 'users',
				'locked'      => true,
				'description' => __( 'Send contacts to Mailchimp, HubSpot or ActiveCampaign, and every entry to a Google Sheet.', 'craftroq-forms' ),
			),
		);
	}

	/**
	 * Every control across the sections, keyed by setting key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function controls(): array {
		$controls = array();

		foreach ( self::sections() as $section ) {
			$controls += (array) ( $section['controls'] ?? array() );
		}

		return $controls;
	}
}
