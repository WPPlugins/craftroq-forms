<?php
/**
 * Ready-made form templates.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Starting points offered when a form is created. Add-ons add templates with
 * the crforms_templates filter.
 */
final class Templates {

	/**
	 * Every template, keyed by ID. Fields only need a type, an ID and the
	 * settings that differ from the type defaults.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function all(): array {
		$templates = array(
			'blank'           => array(
				'title'       => __( 'Blank form', 'craftroq-forms' ),
				'description' => __( 'Start from scratch and add the fields you need.', 'craftroq-forms' ),
				'icon'        => 'plus',
				'fields'      => array(),
				'settings'    => array(),
			),
			'contact'         => array(
				'title'       => __( 'Contact form', 'craftroq-forms' ),
				'description' => __( 'Name, email, subject and message. Replies go straight to the sender.', 'craftroq-forms' ),
				'icon'        => 'mail',
				'fields'      => array(
					array(
						'id'       => 1,
						'type'     => 'name',
						'label'    => __( 'Name', 'craftroq-forms' ),
						'required' => true,
					),
					array(
						'id'       => 2,
						'type'     => 'email',
						'label'    => __( 'Email', 'craftroq-forms' ),
						'required' => true,
						'width'    => '50',
					),
					array(
						'id'    => 3,
						'type'  => 'phone',
						'label' => __( 'Phone', 'craftroq-forms' ),
						'width' => '50',
					),
					array(
						'id'    => 4,
						'type'  => 'text',
						'label' => __( 'Subject', 'craftroq-forms' ),
					),
					array(
						'id'       => 5,
						'type'     => 'textarea',
						'label'    => __( 'Message', 'craftroq-forms' ),
						'required' => true,
					),
				),
				'settings'    => array(
					'notifications' => array(
						array(
							'enabled'  => true,
							'name'     => __( 'Admin notification', 'craftroq-forms' ),
							'to'       => '{admin_email}',
							'subject'  => __( 'New message from {field:1}', 'craftroq-forms' ),
							'reply_to' => '{field:2}',
							'message'  => '{all_fields}',
						),
					),
				),
			),
			'newsletter'      => array(
				'title'       => __( 'Newsletter signup', 'craftroq-forms' ),
				'description' => __( 'A short email signup with a consent checkbox.', 'craftroq-forms' ),
				'icon'        => 'megaphone',
				'fields'      => array(
					array(
						'id'     => 1,
						'type'   => 'name',
						'label'  => __( 'First name', 'craftroq-forms' ),
						'format' => 'simple',
						'width'  => '50',
					),
					array(
						'id'       => 2,
						'type'     => 'email',
						'label'    => __( 'Email', 'craftroq-forms' ),
						'required' => true,
						'width'    => '50',
					),
					array(
						'id'           => 3,
						'type'         => 'consent',
						'hide_label'   => true,
						'consent_text' => __( 'Yes, send me the newsletter. I can unsubscribe at any time.', 'craftroq-forms' ),
					),
				),
				'settings'    => array(
					'submit_text'          => __( 'Subscribe', 'craftroq-forms' ),
					'confirmation_message' => __( 'Thanks for subscribing!', 'craftroq-forms' ),
				),
			),
			'feedback'        => array(
				'title'       => __( 'Feedback survey', 'craftroq-forms' ),
				'description' => __( 'Ask how satisfied people are and what you could do better.', 'craftroq-forms' ),
				'icon'        => 'message',
				'fields'      => array(
					array(
						'id'       => 1,
						'type'     => 'radio',
						'label'    => __( 'How satisfied are you with us?', 'craftroq-forms' ),
						'required' => true,
						'layout'   => 'inline',
						'choices'  => self::choices( array( __( 'Very satisfied', 'craftroq-forms' ), __( 'Satisfied', 'craftroq-forms' ), __( 'Neutral', 'craftroq-forms' ), __( 'Unsatisfied', 'craftroq-forms' ), __( 'Very unsatisfied', 'craftroq-forms' ) ) ),
					),
					array(
						'id'      => 2,
						'type'    => 'checkbox',
						'label'   => __( 'What did you like?', 'craftroq-forms' ),
						'layout'  => 'columns-2',
						'choices' => self::choices( array( __( 'Quality', 'craftroq-forms' ), __( 'Price', 'craftroq-forms' ), __( 'Support', 'craftroq-forms' ), __( 'Speed', 'craftroq-forms' ) ) ),
					),
					array(
						'id'    => 3,
						'type'  => 'textarea',
						'label' => __( 'What could we do better?', 'craftroq-forms' ),
					),
					array(
						'id'          => 4,
						'type'        => 'email',
						'label'       => __( 'Email', 'craftroq-forms' ),
						'description' => __( 'Optional, if you would like a reply.', 'craftroq-forms' ),
					),
				),
				'settings'    => array(
					'submit_text'          => __( 'Send feedback', 'craftroq-forms' ),
					'confirmation_message' => __( 'Thank you for your feedback!', 'craftroq-forms' ),
				),
			),
			'quote'           => array(
				'title'       => __( 'Request a quote', 'craftroq-forms' ),
				'description' => __( 'Collect contact details, the service needed and a budget.', 'craftroq-forms' ),
				'icon'        => 'receipt',
				'fields'      => array(
					array(
						'id'       => 1,
						'type'     => 'name',
						'required' => true,
					),
					array(
						'id'       => 2,
						'type'     => 'email',
						'required' => true,
						'width'    => '50',
					),
					array(
						'id'    => 3,
						'type'  => 'phone',
						'width' => '50',
					),
					array(
						'id'    => 4,
						'type'  => 'text',
						'label' => __( 'Company', 'craftroq-forms' ),
					),
					array(
						'id'       => 5,
						'type'     => 'select',
						'label'    => __( 'Service', 'craftroq-forms' ),
						'required' => true,
						'width'    => '50',
						'choices'  => self::choices( array( __( 'Design', 'craftroq-forms' ), __( 'Development', 'craftroq-forms' ), __( 'Marketing', 'craftroq-forms' ), __( 'Other', 'craftroq-forms' ) ) ),
					),
					array(
						'id'      => 6,
						'type'    => 'select',
						'label'   => __( 'Budget', 'craftroq-forms' ),
						'width'   => '50',
						'choices' => self::choices( array( __( 'Under $1,000', 'craftroq-forms' ), __( '$1,000 – $5,000', 'craftroq-forms' ), __( '$5,000 – $20,000', 'craftroq-forms' ), __( 'Over $20,000', 'craftroq-forms' ) ) ),
					),
					array(
						'id'       => 7,
						'type'     => 'textarea',
						'label'    => __( 'Project details', 'craftroq-forms' ),
						'required' => true,
					),
				),
				'settings'    => array(
					'submit_text'   => __( 'Request quote', 'craftroq-forms' ),
					'notifications' => array(
						array(
							'enabled'  => true,
							'name'     => __( 'Admin notification', 'craftroq-forms' ),
							'to'       => '{admin_email}',
							'subject'  => __( 'Quote request from {field:1}', 'craftroq-forms' ),
							'reply_to' => '{field:2}',
							'message'  => '{all_fields}',
						),
					),
				),
			),
			'job_application' => array(
				'title'       => __( 'Job application', 'craftroq-forms' ),
				'description' => __( 'Contact details, the position, a CV upload and a cover letter.', 'craftroq-forms' ),
				'icon'        => 'briefcase',
				'fields'      => array(
					array(
						'id'       => 1,
						'type'     => 'name',
						'required' => true,
					),
					array(
						'id'       => 2,
						'type'     => 'email',
						'required' => true,
						'width'    => '50',
					),
					array(
						'id'       => 3,
						'type'     => 'phone',
						'required' => true,
						'width'    => '50',
					),
					array(
						'id'       => 4,
						'type'     => 'select',
						'label'    => __( 'Position', 'craftroq-forms' ),
						'required' => true,
						'choices'  => self::choices( array( __( 'Designer', 'craftroq-forms' ), __( 'Developer', 'craftroq-forms' ), __( 'Marketing', 'craftroq-forms' ) ) ),
					),
					array(
						'id'    => 5,
						'type'  => 'url',
						'label' => __( 'Portfolio or LinkedIn', 'craftroq-forms' ),
					),
					array(
						'id'              => 6,
						'type'            => 'file',
						'label'           => __( 'CV / résumé', 'craftroq-forms' ),
						'required'        => true,
						'extensions'      => 'pdf, doc, docx',
						'max_size'        => 5,
						'attach_to_email' => true,
					),
					array(
						'id'    => 7,
						'type'  => 'textarea',
						'label' => __( 'Cover letter', 'craftroq-forms' ),
					),
				),
				'settings'    => array(
					'submit_text'          => __( 'Apply', 'craftroq-forms' ),
					'confirmation_message' => __( 'Thanks for applying! We will review your application and be in touch.', 'craftroq-forms' ),
					'notifications'        => array(
						array(
							'enabled'  => true,
							'name'     => __( 'Admin notification', 'craftroq-forms' ),
							'to'       => '{admin_email}',
							'subject'  => __( 'New application from {field:1}', 'craftroq-forms' ),
							'reply_to' => '{field:2}',
							'message'  => '{all_fields}',
						),
					),
				),
			),

			'multi_step'      => array(
				'title'       => __( 'Multi-step registration', 'craftroq-forms' ),
				'description' => __( 'A three-step form with a progress bar: details, address, preferences.', 'craftroq-forms' ),
				'icon'        => 'steps',
				'fields'      => array(
					array(
						'id'       => 1,
						'type'     => 'name',
						'required' => true,
					),
					array(
						'id'       => 2,
						'type'     => 'email',
						'required' => true,
						'width'    => '50',
					),
					array(
						'id'    => 3,
						'type'  => 'phone',
						'width' => '50',
					),
					array(
						'id'    => 4,
						'type'  => 'page_break',
						'label' => __( 'Address', 'craftroq-forms' ),
					),
					array(
						'id'       => 5,
						'type'     => 'address',
						'required' => true,
					),
					array(
						'id'    => 6,
						'type'  => 'page_break',
						'label' => __( 'Preferences', 'craftroq-forms' ),
					),
					array(
						'id'      => 7,
						'type'    => 'checkbox',
						'label'   => __( 'Topics you are interested in', 'craftroq-forms' ),
						'choices' => self::choices( array( __( 'News', 'craftroq-forms' ), __( 'Offers', 'craftroq-forms' ), __( 'Events', 'craftroq-forms' ) ) ),
					),
					array(
						'id'   => 8,
						'type' => 'consent',
					),
				),
				'settings'    => array(
					'submit_text'      => __( 'Complete registration', 'craftroq-forms' ),
					'progress_style'   => 'bar',
					'first_step_title' => __( 'Your details', 'craftroq-forms' ),
				),
			),
			'order'           => array(
				'title'       => __( 'Order form', 'craftroq-forms' ),
				'description' => __( 'Products with quantities, a delivery option and a live order total.', 'craftroq-forms' ),
				'icon'        => 'cart',
				'fields'      => array(
					array(
						'id'       => 1,
						'type'     => 'name',
						'required' => true,
					),
					array(
						'id'       => 2,
						'type'     => 'email',
						'required' => true,
					),
					array(
						'id'            => 3,
						'type'          => 'product',
						'label'         => __( 'T-shirt', 'craftroq-forms' ),
						'product_type'  => 'single',
						'price'         => 25,
						'show_quantity' => true,
						'width'         => '50',
					),
					array(
						'id'            => 4,
						'type'          => 'product',
						'label'         => __( 'Mug', 'craftroq-forms' ),
						'product_type'  => 'single',
						'price'         => 12,
						'show_quantity' => true,
						'width'         => '50',
					),
					array(
						'id'           => 5,
						'type'         => 'product',
						'label'        => __( 'Delivery', 'craftroq-forms' ),
						'product_type' => 'radio',
						'required'     => true,
						'choices'      => array(
							array(
								'label'    => __( 'Standard (3–5 days)', 'craftroq-forms' ),
								'value'    => '5',
								'selected' => true,
							),
							array(
								'label'    => __( 'Express (next day)', 'craftroq-forms' ),
								'value'    => '15',
								'selected' => false,
							),
						),
					),
					array(
						'id'   => 6,
						'type' => 'total',
					),
				),
				'settings'    => array(
					'submit_text'          => __( 'Place order', 'craftroq-forms' ),
					'confirmation_message' => __( 'Thanks for your order! We have emailed you a summary.', 'craftroq-forms' ),
				),
			),
		);

		/**
		 * Filters the form templates. Each template has a title, description,
		 * icon (Dashicons class), fields and settings.
		 *
		 * @param array<string, array<string, mixed>> $templates Templates.
		 */
		return (array) apply_filters( 'crforms_templates', $templates );
	}

	/**
	 * One template.
	 *
	 * @param string $id Template ID.
	 * @return array<string, mixed>|null
	 */
	public function get( string $id ): ?array {
		return $this->all()[ $id ] ?? null;
	}

	/**
	 * Choice list from labels.
	 *
	 * @param string[] $labels Labels.
	 * @return array<int, array{label: string, value: string, selected: bool}>
	 */
	public static function choices( array $labels ): array {
		return array_map(
			fn( $label ) => array(
				'label'    => $label,
				'value'    => '',
				'selected' => false,
			),
			$labels
		);
	}
}
