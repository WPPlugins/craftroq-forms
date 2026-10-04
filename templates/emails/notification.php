<?php
/**
 * Notification email layout.
 *
 * Copy to your-theme/craftroq-forms/emails/notification.php to customise it.
 *
 * @package CraftRoq\CRForms
 *
 * @var string                         $body    Message HTML, already escaped.
 * @var \CraftRoq\CRForms\Forms\Form   $form    Form.
 * @var string                         $subject Subject.
 */

defined( 'ABSPATH' ) || exit;

$crforms_theme_template = locate_template( 'craftroq-forms/emails/notification.php' );
if ( $crforms_theme_template ) {
	require $crforms_theme_template;
	return;
}
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $subject ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6;color:#1d2327;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;">
	<tr>
		<td align="center" style="padding:32px 16px;">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px;border:1px solid #e5e7eb;">
				<tr>
					<td style="padding:24px 32px;border-bottom:1px solid #e5e7eb;font-size:17px;font-weight:600;">
						<?php echo esc_html( $form->title ); ?>
					</td>
				</tr>
				<tr>
					<td style="padding:24px 32px;">
						<?php echo wp_kses_post( $body ); ?>
					</td>
				</tr>
			</table>
			<p style="margin:16px 0 0;font-size:12px;color:#6b7280;">
				<?php
				/* translators: %s: site title */
				echo esc_html( sprintf( __( 'Sent by CraftRoq Forms on %s', 'craftroq-forms' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) );
				?>
			</p>
		</td>
	</tr>
</table>
</body>
</html>
