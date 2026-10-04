<?php
/**
 * Import and export screen.
 *
 * @package CraftRoq\CRForms
 *
 * @var \CraftRoq\CRForms\Forms\Form[] $forms Forms.
 */

use CraftRoq\CRForms\Admin\Icons;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap crf-page">
	<div class="crf-page-head">
		<div>
			<h1><?php esc_html_e( 'Import & Export', 'craftroq-forms' ); ?></h1>
			<p><?php esc_html_e( 'Move forms between sites or keep a backup.', 'craftroq-forms' ); ?></p>
		</div>
	</div>
	<hr class="wp-header-end">

	<div class="crforms-columns">
		<section class="crf-card">
			<h2 class="crf-card__title"><span class="crf-icon-tile"><?php echo wp_kses( Icons::svg( 'download', 18 ), Icons::allowed_html() ); ?></span><?php esc_html_e( 'Export forms', 'craftroq-forms' ); ?></h2>
			<p class="crf-card__text"><?php esc_html_e( 'Download forms with their fields and settings as a JSON file. Entries are not included; export those as CSV from the Entries screen.', 'craftroq-forms' ); ?></p>

			<?php if ( $forms ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="crforms_export_forms">
					<?php wp_nonce_field( 'crforms_export_forms' ); ?>
					<fieldset class="crforms-checklist">
						<legend class="screen-reader-text"><?php esc_html_e( 'Forms to export', 'craftroq-forms' ); ?></legend>
						<label class="crforms-checklist__all"><input type="checkbox" class="crforms-check-all"> <strong><?php esc_html_e( 'Select all', 'craftroq-forms' ); ?></strong></label>
						<?php foreach ( $forms as $crforms_form ) : ?>
							<label><input type="checkbox" name="form_ids[]" value="<?php echo esc_attr( (string) $crforms_form->id ); ?>"> <?php echo esc_html( $crforms_form->title ); ?></label>
						<?php endforeach; ?>
					</fieldset>
					<button type="submit" class="crf-btn crf-btn--primary"><?php echo wp_kses( Icons::svg( 'download', 16 ), Icons::allowed_html() ); ?><?php esc_html_e( 'Download export file', 'craftroq-forms' ); ?></button>
				</form>
			<?php else : ?>
				<p class="crf-empty-state"><?php esc_html_e( 'There are no forms to export yet.', 'craftroq-forms' ); ?></p>
			<?php endif; ?>
		</section>

		<section class="crf-card">
			<h2 class="crf-card__title"><span class="crf-icon-tile crf-icon-tile--violet"><?php echo wp_kses( Icons::svg( 'upload', 18 ), Icons::allowed_html() ); ?></span><?php esc_html_e( 'Import forms', 'craftroq-forms' ); ?></h2>
			<p class="crf-card__text"><?php esc_html_e( 'Choose a JSON file exported from CraftRoq Forms. Imported forms are added next to your existing forms.', 'craftroq-forms' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="crforms_import_forms">
				<?php wp_nonce_field( 'crforms_import_forms' ); ?>
				<label class="crf-dropzone" for="crforms-import-file">
					<?php echo wp_kses( Icons::svg( 'upload', 28 ), Icons::allowed_html() ); ?>
					<strong class="crf-dropzone__name"><?php esc_html_e( 'Drop your export file here', 'craftroq-forms' ); ?></strong>
					<span><?php esc_html_e( 'or click to browse (.json)', 'craftroq-forms' ); ?></span>
					<input type="file" id="crforms-import-file" name="import_file" accept=".json,application/json" required>
				</label>
				<button type="submit" class="crf-btn crf-btn--secondary"><?php esc_html_e( 'Import', 'craftroq-forms' ); ?></button>
			</form>
		</section>
	</div>
</div>
