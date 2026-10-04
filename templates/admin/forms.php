<?php
/**
 * All Forms screen.
 *
 * @package CraftRoq\CRForms
 *
 * @var \CraftRoq\CRForms\Admin\FormsTable $table List table.
 * @var array<string, int>                 $stats Totals for the stat cards.
 */

use CraftRoq\CRForms\Admin\Icons;

defined( 'ABSPATH' ) || exit;

$crforms_stats = array(
	array( 'forms', '', $stats['forms'], __( 'Forms', 'craftroq-forms' ) ),
	array( 'inbox', 'violet', $stats['entries'], __( 'Total entries', 'craftroq-forms' ) ),
	array( 'bell', 'amber', $stats['unread'], __( 'Unread entries', 'craftroq-forms' ) ),
	array( 'activity', 'green', $stats['week'], __( 'Entries this week', 'craftroq-forms' ) ),
);
?>
<div class="wrap crf-page">
	<div class="crf-page-head">
		<div>
			<h1><?php esc_html_e( 'Forms', 'craftroq-forms' ); ?></h1>
			<p><?php esc_html_e( 'Build, embed and manage your forms.', 'craftroq-forms' ); ?></p>
		</div>
	</div>
	<hr class="wp-header-end">

	<div class="crf-stats">
		<?php foreach ( $crforms_stats as $crforms_stat ) : ?>
			<div class="crf-stat">
				<span class="crf-icon-tile<?php echo $crforms_stat[1] ? ' crf-icon-tile--' . esc_attr( $crforms_stat[1] ) : ''; ?>"><?php echo wp_kses( Icons::svg( $crforms_stat[0], 20 ), Icons::allowed_html() ); ?></span>
				<span>
					<span class="crf-stat__value" data-count="<?php echo esc_attr( (string) $crforms_stat[2] ); ?>"><?php echo esc_html( number_format_i18n( $crforms_stat[2] ) ); ?></span>
					<span class="crf-stat__label"><?php echo esc_html( $crforms_stat[3] ); ?></span>
				</span>
			</div>
		<?php endforeach; ?>
	</div>

	<?php $table->views(); ?>

	<div class="crf-table-card">
		<form method="get">
			<input type="hidden" name="page" value="craftroq-forms">
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Keeps the current view.
			if ( ! empty( $_REQUEST['status'] ) ) :
				?>
				<input type="hidden" name="status" value="<?php echo esc_attr( sanitize_key( $_REQUEST['status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>">
			<?php endif; ?>
			<?php $table->search_box( __( 'Search forms', 'craftroq-forms' ), 'crforms-forms' ); ?>
			<?php $table->display(); ?>
		</form>
	</div>
</div>
