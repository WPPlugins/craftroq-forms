<?php
/**
 * Settings screen.
 *
 * @package CraftRoq\CRForms
 *
 * @var array<string, array<string, mixed>> $schema Settings schema.
 * @var string                              $tab    Current tab.
 * @var array<string, mixed>                $values Current values.
 */

use CraftRoq\CRForms\Admin\Icons;

defined( 'ABSPATH' ) || exit;

$crforms_tab      = $schema[ $tab ];
$crforms_settings = crforms()?->settings();
?>
<div class="wrap crf-page">
	<div class="crf-page-head">
		<div>
			<h1><?php esc_html_e( 'Settings', 'craftroq-forms' ); ?></h1>
			<p><?php esc_html_e( 'Site-wide options for every form.', 'craftroq-forms' ); ?></p>
		</div>
	</div>
	<hr class="wp-header-end">

	<div class="crf-settings">
		<nav class="crf-settings__nav" aria-label="<?php esc_attr_e( 'Settings sections', 'craftroq-forms' ); ?>">
			<?php foreach ( $schema as $crforms_key => $crforms_section ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=craftroq-forms-settings&tab=' . $crforms_key ) ); ?>" class="<?php echo $crforms_key === $tab ? 'is-active' : ''; ?>"<?php echo $crforms_key === $tab ? ' aria-current="page"' : ''; ?>>
					<?php echo wp_kses( Icons::svg( (string) ( $crforms_section['icon'] ?? 'settings' ), 18 ), Icons::allowed_html() ); ?>
					<?php echo esc_html( (string) $crforms_section['label'] ); ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<div>
			<section class="crf-card crf-settings__panel">
				<header class="crf-settings__head">
					<span class="crf-icon-tile"><?php echo wp_kses( Icons::svg( (string) ( $crforms_tab['icon'] ?? 'settings' ), 20 ), Icons::allowed_html() ); ?></span>
					<div>
						<h2><?php echo esc_html( (string) $crforms_tab['label'] ); ?></h2>
						<?php if ( ! empty( $crforms_tab['intro'] ) ) : ?>
							<p><?php echo esc_html( (string) $crforms_tab['intro'] ); ?></p>
						<?php endif; ?>
					</div>
				</header>

				<?php if ( ! empty( $crforms_tab['render'] ) && is_callable( $crforms_tab['render'] ) ) : ?>
					<div class="crf-settings__body" style="padding-top:20px;padding-bottom:20px">
						<?php call_user_func( $crforms_tab['render'] ); ?>
					</div>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="crf-settings-form">
						<input type="hidden" name="action" value="crforms_save_settings">
						<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
						<?php wp_nonce_field( 'crforms_save_settings' ); ?>

						<div class="crf-settings__body">
							<?php foreach ( (array) ( $crforms_tab['fields'] ?? array() ) as $crforms_key => $crforms_field ) : ?>
								<?php
								$crforms_id    = 'crforms-setting-' . $crforms_key;
								$crforms_name  = 'crforms_settings[' . $crforms_key . ']';
								$crforms_value = $values[ $crforms_key ] ?? '';
								$crforms_type  = (string) ( $crforms_field['type'] ?? 'text' );
								$crforms_show  = ! empty( $crforms_field['show'] ) ? wp_json_encode( $crforms_field['show'] ) : '';
								?>
								<div class="crf-row"<?php echo $crforms_show ? ' data-show="' . esc_attr( (string) $crforms_show ) . '"' : ''; ?>>
									<div class="crf-row__label">
										<?php if ( 'checkbox' === $crforms_type ) : ?>
											<span id="<?php echo esc_attr( $crforms_id . '-label' ); ?>"><?php echo esc_html( (string) $crforms_field['label'] ); ?></span>
										<?php else : ?>
											<label for="<?php echo esc_attr( $crforms_id ); ?>"><?php echo esc_html( (string) $crforms_field['label'] ); ?></label>
										<?php endif; ?>
									</div>
									<div class="crf-row__control">
										<?php if ( 'checkbox' === $crforms_type ) : ?>
											<input type="hidden" name="<?php echo esc_attr( $crforms_name ); ?>" value="0">
											<label class="crf-toggle" for="<?php echo esc_attr( $crforms_id ); ?>">
												<input type="checkbox" id="<?php echo esc_attr( $crforms_id ); ?>" name="<?php echo esc_attr( $crforms_name ); ?>" value="1" data-setting="<?php echo esc_attr( $crforms_key ); ?>" aria-labelledby="<?php echo esc_attr( $crforms_id . '-label' . ( empty( $crforms_field['help'] ) ? '' : ' ' . $crforms_id . '-help' ) ); ?>" <?php checked( (bool) $crforms_value ); ?>>
												<span class="crf-toggle__track" aria-hidden="true"></span>
												<span class="crf-toggle__text" id="<?php echo esc_attr( $crforms_id . '-help' ); ?>"><?php echo esc_html( (string) ( $crforms_field['help'] ?? '' ) ); ?></span>
											</label>
										<?php elseif ( 'select' === $crforms_type ) : ?>
											<select id="<?php echo esc_attr( $crforms_id ); ?>" name="<?php echo esc_attr( $crforms_name ); ?>" data-setting="<?php echo esc_attr( $crforms_key ); ?>"<?php echo ! empty( $crforms_field['presets'] ) ? ' data-presets="' . esc_attr( (string) wp_json_encode( $crforms_field['presets'] ) ) . '"' : ''; ?>>
												<?php foreach ( (array) $crforms_field['options'] as $crforms_option => $crforms_label ) : ?>
													<option value="<?php echo esc_attr( (string) $crforms_option ); ?>" <?php selected( (string) $crforms_value, (string) $crforms_option ); ?>><?php echo esc_html( (string) $crforms_label ); ?></option>
												<?php endforeach; ?>
											</select>
										<?php elseif ( 'textarea' === $crforms_type ) : ?>
											<textarea id="<?php echo esc_attr( $crforms_id ); ?>" name="<?php echo esc_attr( $crforms_name ); ?>" rows="5"><?php echo esc_textarea( (string) $crforms_value ); ?></textarea>
										<?php elseif ( 'password' === $crforms_type ) : ?>
											<?php $crforms_has = $crforms_settings && $crforms_settings->has_secret( $crforms_key ); ?>
											<input type="password" id="<?php echo esc_attr( $crforms_id ); ?>" name="<?php echo esc_attr( $crforms_name ); ?>" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( $crforms_has ? '••••••••••••' : '' ); ?>" <?php disabled( ! empty( $crforms_field['locked'] ) ); ?>>
											<?php if ( $crforms_has ) : ?>
												<span class="crf-saved"><?php echo wp_kses( Icons::svg( 'check', 14 ), Icons::allowed_html() ); ?><?php esc_html_e( 'Saved. Leave empty to keep it.', 'craftroq-forms' ); ?></span>
												<?php if ( empty( $crforms_field['locked'] ) ) : ?>
													<label class="crf-remove-secret"><input type="checkbox" name="crforms_clear[]" value="<?php echo esc_attr( $crforms_key ); ?>"> <?php esc_html_e( 'Remove', 'craftroq-forms' ); ?></label>
												<?php endif; ?>
											<?php endif; ?>
										<?php else : ?>
											<input
												type="<?php echo esc_attr( in_array( $crforms_type, array( 'email', 'number', 'url' ), true ) ? $crforms_type : 'text' ); ?>"
												id="<?php echo esc_attr( $crforms_id ); ?>"
												name="<?php echo esc_attr( $crforms_name ); ?>"
												value="<?php echo esc_attr( (string) $crforms_value ); ?>"
												data-setting="<?php echo esc_attr( $crforms_key ); ?>"
												<?php echo isset( $crforms_field['placeholder'] ) ? 'placeholder="' . esc_attr( (string) $crforms_field['placeholder'] ) . '"' : ''; ?>
												<?php echo isset( $crforms_field['min'] ) ? 'min="' . esc_attr( (string) $crforms_field['min'] ) . '"' : ''; ?>
												<?php echo isset( $crforms_field['max'] ) ? 'max="' . esc_attr( (string) $crforms_field['max'] ) . '"' : ''; ?>
												<?php echo isset( $crforms_field['step'] ) ? 'step="' . esc_attr( (string) $crforms_field['step'] ) . '"' : ''; ?>
												<?php echo isset( $crforms_field['autocomplete'] ) ? 'autocomplete="' . esc_attr( (string) $crforms_field['autocomplete'] ) . '"' : ''; ?>
											>
										<?php endif; ?>
										<?php if ( ! empty( $crforms_field['description'] ) ) : ?>
											<p class="description"><?php echo esc_html( (string) $crforms_field['description'] ); ?></p>
										<?php endif; ?>
									</div>
								</div>
							<?php endforeach; ?>
						</div>

						<footer class="crf-settings__foot">
							<span class="crf-dirty"><?php esc_html_e( 'You have unsaved changes', 'craftroq-forms' ); ?></span>
							<button type="submit" class="crf-btn crf-btn--primary"><?php esc_html_e( 'Save settings', 'craftroq-forms' ); ?></button>
						</footer>
					</form>
				<?php endif; ?>
			</section>

			<?php
			if ( ! empty( $crforms_tab['after'] ) && is_callable( $crforms_tab['after'] ) ) {
				call_user_func( $crforms_tab['after'] );
			}
			?>
		</div>
	</div>
</div>
