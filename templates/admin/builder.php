<?php
/**
 * Form builder shell. The builder script renders everything inside it.
 *
 * @package CraftRoq\CRForms
 *
 * @var \CraftRoq\CRForms\Forms\Form $form Form.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="crb" id="crforms-builder" data-form-id="<?php echo esc_attr( (string) $form->id ); ?>">
	<div class="crb-loading">
		<span class="spinner is-active"></span>
		<?php esc_html_e( 'Loading the form builder…', 'craftroq-forms' ); ?>
	</div>
	<noscript><p><?php esc_html_e( 'The form builder needs JavaScript.', 'craftroq-forms' ); ?></p></noscript>
</div>
