<?php
/**
 * Entries screen.
 *
 * @package CraftRoq\CRForms
 *
 * @var \CraftRoq\CRForms\Admin\EntriesTable $table  List table.
 * @var \CraftRoq\CRForms\Forms\Form[]       $forms  Forms for the filter.
 * @var \CraftRoq\CRForms\Plugin             $plugin Plugin.
 */

use CraftRoq\CRForms\Admin\Icons;

defined( 'ABSPATH' ) || exit;

$crforms_current = $table->form();
?>
<div class="wrap crf-page">
	<div class="crf-page-head">
		<div>
			<h1><?php echo esc_html( $crforms_current ? $crforms_current->title : __( 'Entries', 'craftroq-forms' ) ); ?></h1>
			<p>
				<?php
				echo esc_html(
					$crforms_current
						? __( 'Entries submitted with this form. Click an entry to read it.', 'craftroq-forms' )
						: __( 'Every submission across your forms. Choose a form to see its fields as columns and export them.', 'craftroq-forms' )
				);
				?>
			</p>
		</div>
		<?php if ( $crforms_current ) : ?>
			<div class="crf-page-head__actions">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=craftroq-forms&action=edit&form_id=' . $crforms_current->id ) ); ?>" class="crf-btn crf-btn--secondary">
					<?php echo wp_kses( Icons::svg( 'pen', 16 ), Icons::allowed_html() ); ?>
					<?php esc_html_e( 'Edit form', 'craftroq-forms' ); ?>
				</a>
				<a href="
				<?php
				echo esc_url(
					wp_nonce_url(
						add_query_arg(
							array(
								'action'  => 'crforms_export_entries',
								'form_id' => $crforms_current->id,
								'status'  => $table->view(),
								// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Passes the current search to the export.
								's'       => isset( $_REQUEST['s'] ) ? rawurlencode( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : null,
							),
							admin_url( 'admin-post.php' )
						),
						'crforms_export_entries'
					)
				);
				?>
				" class="crf-btn crf-btn--primary">
					<?php echo wp_kses( Icons::svg( 'download', 16 ), Icons::allowed_html() ); ?>
					<?php esc_html_e( 'Export CSV', 'craftroq-forms' ); ?>
				</a>
			</div>
		<?php endif; ?>
	</div>
	<hr class="wp-header-end">

	<form method="get" class="crforms-entries-filter">
		<input type="hidden" name="page" value="craftroq-forms-entries">
		<label for="crforms-form-filter" class="screen-reader-text"><?php esc_html_e( 'Form', 'craftroq-forms' ); ?></label>
		<select name="form_id" id="crforms-form-filter" class="crforms-autosubmit crf-select">
			<option value=""><?php esc_html_e( 'All forms', 'craftroq-forms' ); ?></option>
			<?php foreach ( $forms as $crforms_form ) : ?>
				<option value="<?php echo esc_attr( (string) $crforms_form->id ); ?>" <?php selected( $crforms_current?->id, $crforms_form->id ); ?>><?php echo esc_html( $crforms_form->title ); ?></option>
			<?php endforeach; ?>
		</select>
		<noscript><button class="crf-btn crf-btn--secondary"><?php esc_html_e( 'Filter', 'craftroq-forms' ); ?></button></noscript>
	</form>

	<?php $table->views(); ?>

	<div class="crf-table-card">
		<form method="get">
			<input type="hidden" name="page" value="craftroq-forms-entries">
			<?php if ( $crforms_current ) : ?>
				<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $crforms_current->id ); ?>">
			<?php endif; ?>
			<?php if ( 'all' !== $table->view() ) : ?>
				<input type="hidden" name="status" value="<?php echo esc_attr( $table->view() ); ?>">
			<?php endif; ?>
			<?php $table->search_box( __( 'Search entries', 'craftroq-forms' ), 'crforms-entries' ); ?>
			<?php $table->display(); ?>
		</form>
	</div>
</div>
