<?php
/**
 * Template picker for a new form.
 *
 * @package CraftRoq\CRForms
 *
 * @var array<string, array<string, mixed>> $templates Templates.
 */

use CraftRoq\CRForms\Admin\Icons;

defined( 'ABSPATH' ) || exit;

$crforms_pro_teasers = crforms_is_pro() ? array() : array(
	array( 'ticket', __( 'Event registration', 'craftroq-forms' ), __( 'Tickets, dietary needs and a follow-up question that only appears when needed.', 'craftroq-forms' ) ),
	array( 'star', __( 'Customer satisfaction', 'craftroq-forms' ), __( 'Star rating and NPS slider with follow-up questions for low scores.', 'craftroq-forms' ) ),
);
?>
<div class="wrap crf-page">
	<div class="crf-page-head">
		<div>
			<h1><?php esc_html_e( 'Create a form', 'craftroq-forms' ); ?></h1>
			<p><?php esc_html_e( 'Start from a template and make it yours in the builder. Every field type is included.', 'craftroq-forms' ); ?></p>
		</div>
	</div>
	<hr class="wp-header-end">

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="crforms-new" id="crforms-new">
		<input type="hidden" name="action" value="crforms_create_form">
		<?php wp_nonce_field( 'crforms_create_form' ); ?>

		<div class="crforms-new__bar">
			<label for="crforms-new-title"><?php esc_html_e( 'Form name', 'craftroq-forms' ); ?></label>
			<input type="text" id="crforms-new-title" name="title" class="crf-input crf-input--grow" placeholder="<?php esc_attr_e( 'e.g. Contact us — leave empty to use the template name', 'craftroq-forms' ); ?>">
			<div class="crf-search">
				<?php echo wp_kses( Icons::svg( 'search', 16 ), Icons::allowed_html() ); ?>
				<input type="search" class="crf-input" id="crforms-template-search" placeholder="<?php esc_attr_e( 'Search templates', 'craftroq-forms' ); ?>" aria-label="<?php esc_attr_e( 'Search templates', 'craftroq-forms' ); ?>">
			</div>
		</div>

		<div class="crforms-templates">
			<?php $crforms_index = 0; ?>
			<?php foreach ( $templates as $crforms_id => $crforms_template ) : ?>
				<?php
				++$crforms_index;
				$crforms_fields = count( (array) ( $crforms_template['fields'] ?? array() ) );
				$crforms_blank  = 'blank' === $crforms_id;
				?>
				<?php if ( ! empty( $crforms_template['locked'] ) ) : ?>
					<?php // A template the site cannot use yet (an add-on's, without its licence) links to the upgrade instead of creating a form. ?>
					<a class="crforms-template is-locked" href="<?php echo esc_url( (string) ( $crforms_template['upgrade_url'] ?? ( crforms_is_pro() ? CRFORMS_PRO_URL : admin_url( 'admin.php?page=craftroq-forms-upgrade' ) ) ) ); ?>" style="animation-delay: <?php echo esc_attr( (string) ( $crforms_index * 0.04 ) ); ?>s" data-search="<?php echo esc_attr( strtolower( $crforms_template['title'] . ' ' . ( $crforms_template['description'] ?? '' ) ) ); ?>">
						<span class="crforms-template__icon"><?php echo wp_kses( Icons::svg( (string) ( $crforms_template['icon'] ?? 'forms' ), 22 ), Icons::allowed_html() ); ?></span>
						<span class="crforms-template__title"><?php echo esc_html( (string) $crforms_template['title'] ); ?> <span class="crforms-badge crforms-badge--pro"><?php echo esc_html( (string) ( $crforms_template['badge'] ?? __( 'Pro', 'craftroq-forms' ) ) ); ?></span></span>
						<span class="crforms-template__text"><?php echo esc_html( (string) ( $crforms_template['description'] ?? '' ) ); ?></span>
						<span class="crforms-template__cta"><?php esc_html_e( 'Upgrade to use', 'craftroq-forms' ); ?> <?php echo wp_kses( Icons::svg( 'lock', 14 ), Icons::allowed_html() ); ?></span>
					</a>
					<?php continue; ?>
				<?php endif; ?>
				<button type="submit" name="template" value="<?php echo esc_attr( $crforms_id ); ?>" class="crforms-template<?php echo $crforms_blank ? ' is-blank' : ''; ?>" style="animation-delay: <?php echo esc_attr( (string) ( $crforms_index * 0.04 ) ); ?>s" data-search="<?php echo esc_attr( strtolower( $crforms_template['title'] . ' ' . ( $crforms_template['description'] ?? '' ) ) ); ?>">
					<span class="crforms-template__icon"><?php echo wp_kses( Icons::svg( (string) ( $crforms_template['icon'] ?? 'forms' ), 22 ), Icons::allowed_html() ); ?></span>
					<span class="crforms-template__title"><?php echo esc_html( (string) $crforms_template['title'] ); ?></span>
					<span class="crforms-template__text"><?php echo esc_html( (string) ( $crforms_template['description'] ?? '' ) ); ?></span>
					<?php if ( ! $crforms_blank ) : ?>
						<span class="crforms-template__meta">
							<?php
							/* translators: %d: number of fields */
							echo esc_html( sprintf( _n( '%d field', '%d fields', $crforms_fields, 'craftroq-forms' ), $crforms_fields ) );
							?>
						</span>
					<?php endif; ?>
					<span class="crforms-template__cta"><?php echo esc_html( $crforms_blank ? __( 'Start from scratch', 'craftroq-forms' ) : __( 'Use template', 'craftroq-forms' ) ); ?> <?php echo wp_kses( Icons::svg( 'arrow-right', 14 ), Icons::allowed_html() ); ?></span>
				</button>
			<?php endforeach; ?>

			<?php foreach ( $crforms_pro_teasers as $crforms_teaser ) : ?>
				<?php ++$crforms_index; ?>
				<a class="crforms-template is-locked" href="<?php echo esc_url( admin_url( 'admin.php?page=craftroq-forms-upgrade' ) ); ?>" style="animation-delay: <?php echo esc_attr( (string) ( $crforms_index * 0.04 ) ); ?>s" data-search="<?php echo esc_attr( strtolower( $crforms_teaser[1] . ' ' . $crforms_teaser[2] ) ); ?>">
					<span class="crforms-template__icon"><?php echo wp_kses( Icons::svg( $crforms_teaser[0], 22 ), Icons::allowed_html() ); ?></span>
					<span class="crforms-template__title"><?php echo esc_html( $crforms_teaser[1] ); ?> <span class="crforms-badge crforms-badge--pro"><?php esc_html_e( 'Pro', 'craftroq-forms' ); ?></span></span>
					<span class="crforms-template__text"><?php echo esc_html( $crforms_teaser[2] ); ?></span>
					<span class="crforms-template__cta"><?php esc_html_e( 'Uses conditional logic', 'craftroq-forms' ); ?> <?php echo wp_kses( Icons::svg( 'lock', 14 ), Icons::allowed_html() ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>

		<p class="crf-empty-state" id="crforms-template-empty" hidden><?php esc_html_e( 'No templates match your search.', 'craftroq-forms' ); ?></p>
	</form>
</div>
