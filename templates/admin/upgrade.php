<?php
/**
 * Pro feature overview.
 *
 * @package CraftRoq\CRForms
 */

use CraftRoq\CRForms\Admin\Icons;

defined( 'ABSPATH' ) || exit;

$crforms_features = array(
	array( 'logic', __( 'Conditional logic', 'craftroq-forms' ), __( 'Show or hide any field based on earlier answers, with all/any rules and nine operators. Enforced on the server too.', 'craftroq-forms' ) ),
	array( 'card', __( 'Stripe & PayPal payments', 'craftroq-forms' ), __( 'Take payment for the order total with Stripe Checkout or PayPal. Entries are marked paid only once the payment is confirmed.', 'craftroq-forms' ) ),
	array( 'clock', __( 'Scheduling & limits', 'craftroq-forms' ), __( 'Open and close forms on set dates, cap entries and limit forms to logged-in users.', 'craftroq-forms' ) ),
	array( 'palette', __( 'Form styler', 'craftroq-forms' ), __( 'Pick colours, corner radius and button layout without CSS, or add custom CSS per form.', 'craftroq-forms' ) ),
	array( 'webhook', __( 'Webhooks', 'craftroq-forms' ), __( 'Send entries to Zapier, Make, n8n or your own app, signed and logged.', 'craftroq-forms' ) ),
	array( 'users', __( 'Mailchimp & CRMs', 'craftroq-forms' ), __( 'Send contacts to Mailchimp, HubSpot or ActiveCampaign, and every entry to a Google Sheet.', 'craftroq-forms' ) ),
	array( 'sparkles', __( 'More templates & support', 'craftroq-forms' ), __( 'Event registration and satisfaction survey templates, plus priority support and updates.', 'craftroq-forms' ) ),
);
?>
<div class="wrap crf-page">
	<hr class="wp-header-end">
	<div class="crf-upgrade-hero">
		<h1><?php esc_html_e( 'Do more with CraftRoq Forms Pro', 'craftroq-forms' ); ?></h1>
		<p><?php esc_html_e( 'Every field, calculations, SMTP, entries and spam protection are free. Pro adds smart logic, payments, scheduling, styling and integrations, as an add-on that keeps your forms and entries exactly where they are.', 'craftroq-forms' ); ?></p>
		<a href="<?php echo esc_url( CRFORMS_PRO_URL ); ?>" class="crf-btn crf-btn--lg" target="_blank"><?php echo wp_kses( Icons::svg( 'sparkles', 18 ), Icons::allowed_html() ); ?><?php esc_html_e( 'Get CraftRoq Forms Pro', 'craftroq-forms' ); ?></a>
	</div>

	<div class="crf-features">
		<?php foreach ( $crforms_features as $crforms_feature ) : ?>
			<div class="crf-feature">
				<span class="crf-icon-tile crf-icon-tile--violet"><?php echo wp_kses( Icons::svg( $crforms_feature[0], 20 ), Icons::allowed_html() ); ?></span>
				<div>
					<strong><?php echo esc_html( $crforms_feature[1] ); ?></strong>
					<span><?php echo esc_html( $crforms_feature[2] ); ?></span>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
</div>
