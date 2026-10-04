<?php
/**
 * Test email and email log, below the Email & SMTP settings.
 *
 * @package CraftRoq\CRForms
 *
 * @var array<string, mixed>|null       $result Result of the last test email.
 * @var array<int, array<string, mixed>> $log    Log lines, newest first.
 * @var \WP_User                        $user   Current user.
 */

use CraftRoq\CRForms\Admin\Icons;

defined( 'ABSPATH' ) || exit;
?>
<section class="crf-card" id="crforms-test-email">
	<h2 class="crf-card__title"><span class="crf-icon-tile crf-icon-tile--green"><?php echo wp_kses( Icons::svg( 'send', 18 ), Icons::allowed_html() ); ?></span><?php esc_html_e( 'Send a test email', 'craftroq-forms' ); ?></h2>
	<p class="crf-card__text"><?php esc_html_e( 'Save your settings first, then check they work. With SMTP on you also get the server\'s replies, which show exactly what went wrong.', 'craftroq-forms' ); ?></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="crf-test-email">
		<input type="hidden" name="action" value="crforms_test_email">
		<?php wp_nonce_field( 'crforms_test_email' ); ?>
		<label for="crforms-test-to" class="screen-reader-text"><?php esc_html_e( 'Send to', 'craftroq-forms' ); ?></label>
		<input type="email" id="crforms-test-to" name="test_to" class="crf-input" value="<?php echo esc_attr( $result['to'] ?? $user->user_email ); ?>" required>
		<button type="submit" class="crf-btn crf-btn--primary crf-submit-loading"><?php echo wp_kses( Icons::svg( 'send', 16 ), Icons::allowed_html() ); ?><?php esc_html_e( 'Send test email', 'craftroq-forms' ); ?></button>
	</form>

	<?php if ( $result ) : ?>
		<div class="crf-result crf-result--<?php echo ! empty( $result['sent'] ) ? 'ok' : 'fail'; ?>" role="status">
			<?php echo wp_kses( Icons::svg( ! empty( $result['sent'] ) ? 'check-circle' : 'alert', 20 ), Icons::allowed_html() ); ?>
			<div>
				<?php if ( ! empty( $result['sent'] ) ) : ?>
					<strong><?php esc_html_e( 'Test email sent', 'craftroq-forms' ); ?></strong>
					<?php
					/* translators: %s: email address */
					echo esc_html( sprintf( __( 'Check the inbox of %s. If it is not there, look in the spam folder.', 'craftroq-forms' ), (string) $result['to'] ) );
					?>
				<?php else : ?>
					<strong><?php esc_html_e( 'The email could not be sent', 'craftroq-forms' ); ?></strong>
					<?php echo esc_html( '' !== (string) $result['error'] ? (string) $result['error'] : __( 'WordPress did not report a reason.', 'craftroq-forms' ) ); ?>
				<?php endif; ?>

				<?php if ( ! empty( $result['debug'] ) ) : ?>
					<details class="crf-debug"<?php echo empty( $result['sent'] ) ? ' open' : ''; ?>>
						<summary><?php esc_html_e( 'SMTP conversation', 'craftroq-forms' ); ?></summary>
						<pre><?php echo esc_html( (string) $result['debug'] ); ?></pre>
					</details>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>
</section>

<section class="crf-card" id="crforms-email-log">
	<h2 class="crf-card__title" style="justify-content:space-between">
		<span style="display:flex;align-items:center;gap:10px"><span class="crf-icon-tile crf-icon-tile--sky"><?php echo wp_kses( Icons::svg( 'activity', 18 ), Icons::allowed_html() ); ?></span><?php esc_html_e( 'Email log', 'craftroq-forms' ); ?></span>
		<?php if ( $log ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="crforms_clear_email_log">
				<?php wp_nonce_field( 'crforms_clear_email_log' ); ?>
				<button type="submit" class="crf-btn crf-btn--ghost crf-btn--sm"><?php esc_html_e( 'Clear log', 'craftroq-forms' ); ?></button>
			</form>
		<?php endif; ?>
	</h2>

	<?php if ( ! $log ) : ?>
		<p class="crf-empty-state" style="padding:24px"><?php esc_html_e( 'No emails yet. Notifications appear here as forms are submitted.', 'craftroq-forms' ); ?></p>
	<?php else : ?>
		<div style="overflow-x:auto">
			<table class="crf-log">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Status', 'craftroq-forms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Subject', 'craftroq-forms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'To', 'craftroq-forms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Sent by', 'craftroq-forms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'When', 'craftroq-forms' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $log as $crforms_line ) : ?>
						<tr>
							<td>
								<span class="crf-status crf-status--<?php echo ! empty( $crforms_line['sent'] ) ? 'ok' : 'fail'; ?>"><?php echo ! empty( $crforms_line['sent'] ) ? esc_html__( 'Sent', 'craftroq-forms' ) : esc_html__( 'Failed', 'craftroq-forms' ); ?></span>
							</td>
							<td>
								<?php echo esc_html( (string) ( $crforms_line['subject'] ?? '' ) ); ?>
								<?php if ( ! empty( $crforms_line['error'] ) ) : ?>
									<span class="crf-log__error"><?php echo esc_html( (string) $crforms_line['error'] ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( (string) ( $crforms_line['to'] ?? '' ) ); ?></td>
							<td><?php echo esc_html( (string) ( $crforms_line['context'] ?? '' ) ); ?> <span class="crforms-badge crforms-badge--muted"><?php echo esc_html( 'smtp' === ( $crforms_line['mailer'] ?? '' ) ? 'SMTP' : 'PHP' ); ?></span></td>
							<td><?php echo esc_html( sprintf( /* translators: %s: human readable time difference */ __( '%s ago', 'craftroq-forms' ), human_time_diff( (int) ( $crforms_line['time'] ?? 0 ) ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>
