<?php
/**
 * Single entry screen.
 *
 * @package CraftRoq\CRForms
 *
 * @var \CraftRoq\CRForms\Entries\Entry    $entry  Entry.
 * @var \CraftRoq\CRForms\Forms\Form|null  $form   Its form, if it still exists.
 * @var \CraftRoq\CRForms\Plugin           $plugin Plugin.
 */

use CraftRoq\CRForms\Admin\Actions;
use CraftRoq\CRForms\Admin\Icons;

defined( 'ABSPATH' ) || exit;

$crforms_list      = admin_url( 'admin.php?page=craftroq-forms-entries&form_id=' . $entry->form_id );
$crforms_here      = $entry->admin_url();
$crforms_user      = $entry->user_id ? get_userdata( $entry->user_id ) : false;
$crforms_neighbors = $plugin->entries()->neighbors( $entry );
$crforms_path      = '' !== $entry->source_url ? (string) wp_parse_url( $entry->source_url, PHP_URL_PATH ) : '';
?>
<div class="wrap crf-page">
	<a class="crf-back" href="<?php echo esc_url( $crforms_list ); ?>"><?php echo wp_kses( Icons::svg( 'arrow-left', 16 ), Icons::allowed_html() ); ?><?php echo esc_html( $form ? $form->title : __( 'Entries', 'craftroq-forms' ) ); ?></a>

	<div class="crf-page-head">
		<div>
			<h1>
				<?php
				/* translators: %d: entry ID */
				echo esc_html( sprintf( __( 'Entry #%d', 'craftroq-forms' ), $entry->id ) );
				?>
			</h1>
			<p><?php echo esc_html( $entry->date() ); ?></p>
		</div>
		<div class="crf-page-head__actions">
			<span class="crf-pager">
				<?php foreach ( array( 'newer' => array( 'chevron-left', __( 'Newer entry', 'craftroq-forms' ) ), 'older' => array( 'chevron-right', __( 'Older entry', 'craftroq-forms' ) ) ) as $crforms_dir => $crforms_nav ) : // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound ?>
					<?php if ( $crforms_neighbors[ $crforms_dir ] ) : ?>
						<a class="crf-btn crf-btn--secondary crf-btn--sm" href="<?php echo esc_url( add_query_arg( 'entry_id', $crforms_neighbors[ $crforms_dir ], $crforms_here ) ); ?>" title="<?php echo esc_attr( $crforms_nav[1] ); ?>" data-pager="<?php echo esc_attr( $crforms_dir ); ?>">
					<?php else : ?>
						<span class="crf-btn crf-btn--secondary crf-btn--sm" aria-disabled="true" style="opacity:.4;cursor:default">
					<?php endif; ?>
						<?php echo wp_kses( Icons::svg( $crforms_nav[0], 16 ), Icons::allowed_html() ); ?>
						<span class="screen-reader-text"><?php echo esc_html( $crforms_nav[1] ); ?></span>
					<?php echo $crforms_neighbors[ $crforms_dir ] ? '</a>' : '</span>'; ?>
				<?php endforeach; ?>
			</span>
			<button type="button" class="crf-btn crf-btn--secondary crf-btn--sm" onclick="window.print()"><?php esc_html_e( 'Print', 'craftroq-forms' ); ?></button>
		</div>
	</div>
	<hr class="wp-header-end">

	<div class="crforms-entry">
		<div class="crforms-entry__main crf-card">
			<dl class="crforms-entry__fields">
				<?php foreach ( $entry->data as $crforms_field_id => $crforms_item ) : ?>
					<?php
					if ( ! is_array( $crforms_item ) ) {
						continue;
					}
					$crforms_value = $plugin->smart_tags()->format( $crforms_item, $form?->field( (int) $crforms_field_id ), true );
					?>
					<div class="crforms-entry__row">
						<dt><?php echo esc_html( (string) ( $crforms_item['label'] ?? '' ) ); ?></dt>
						<dd>
							<?php
							if ( '' === trim( wp_strip_all_tags( $crforms_value ) ) && ! str_contains( $crforms_value, '<img' ) ) {
								echo '<span class="crforms-empty">' . esc_html__( 'Empty', 'craftroq-forms' ) . '</span>';
							} else {
								echo wp_kses_post( $crforms_value );
							}
							?>
						</dd>
					</div>
				<?php endforeach; ?>
			</dl>
		</div>

		<aside class="crforms-entry__side">
			<div class="crf-card">
				<h2 class="crf-card__title"><?php esc_html_e( 'Details', 'craftroq-forms' ); ?></h2>
				<ul class="crforms-meta">
					<li><span><?php esc_html_e( 'Form', 'craftroq-forms' ); ?></span> <?php echo esc_html( $form ? $form->title : __( '(deleted form)', 'craftroq-forms' ) ); ?></li>
					<li><span><?php esc_html_e( 'Submitted', 'craftroq-forms' ); ?></span> <?php echo esc_html( $entry->date() ); ?></li>
					<li>
						<span><?php esc_html_e( 'User', 'craftroq-forms' ); ?></span>
						<?php if ( $crforms_user ) : ?>
							<a href="<?php echo esc_url( get_edit_user_link( $crforms_user->ID ) ); ?>"><?php echo esc_html( $crforms_user->display_name ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'Guest', 'craftroq-forms' ); ?>
						<?php endif; ?>
					</li>
					<?php if ( '' !== $entry->ip ) : ?>
						<li><span><?php esc_html_e( 'IP address', 'craftroq-forms' ); ?></span> <?php echo esc_html( $entry->ip ); ?></li>
					<?php endif; ?>
					<?php if ( '' !== $entry->source_url ) : ?>
						<li><span><?php esc_html_e( 'Page', 'craftroq-forms' ); ?></span> <a href="<?php echo esc_url( $entry->source_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( '' !== $crforms_path ? $crforms_path : $entry->source_url ); ?></a></li>
					<?php endif; ?>
					<?php if ( '' !== $entry->user_agent ) : ?>
						<li class="crforms-meta__ua"><span><?php esc_html_e( 'Browser', 'craftroq-forms' ); ?></span> <?php echo esc_html( $entry->user_agent ); ?></li>
					<?php endif; ?>
				</ul>

				<div class="crforms-entry__actions">
					<?php if ( 'trash' === $entry->status ) : ?>
						<a class="crf-btn crf-btn--secondary crf-btn--sm" href="<?php echo esc_url( Actions::entry_action_url( 'restore', $entry->id, $crforms_here ) ); ?>"><?php esc_html_e( 'Restore', 'craftroq-forms' ); ?></a>
						<a class="crf-btn crf-btn--danger crf-btn--sm crforms-confirm" href="<?php echo esc_url( Actions::entry_action_url( 'delete', $entry->id ) ); ?>"><?php esc_html_e( 'Delete permanently', 'craftroq-forms' ); ?></a>
					<?php else : ?>
						<a class="crf-btn crf-btn--secondary crf-btn--sm crforms-star<?php echo $entry->starred ? ' is-starred' : ''; ?>" href="<?php echo esc_url( Actions::entry_action_url( $entry->starred ? 'unstar' : 'star', $entry->id, $crforms_here ) ); ?>" data-star="<?php echo esc_url( Actions::entry_action_url( 'star', $entry->id, $crforms_here ) ); ?>" data-unstar="<?php echo esc_url( Actions::entry_action_url( 'unstar', $entry->id, $crforms_here ) ); ?>" aria-pressed="<?php echo $entry->starred ? 'true' : 'false'; ?>">
							<?php echo wp_kses( Icons::svg( 'star', 16 ), Icons::allowed_html() ); ?>
							<span class="crforms-star__label" data-on="<?php esc_attr_e( 'Starred', 'craftroq-forms' ); ?>" data-off="<?php esc_attr_e( 'Star', 'craftroq-forms' ); ?>"><?php echo esc_html( $entry->starred ? __( 'Starred', 'craftroq-forms' ) : __( 'Star', 'craftroq-forms' ) ); ?></span>
						</a>
						<a class="crf-btn crf-btn--secondary crf-btn--sm" href="<?php echo esc_url( Actions::entry_action_url( 'unread', $entry->id ) ); ?>"><?php esc_html_e( 'Mark unread', 'craftroq-forms' ); ?></a>
						<a class="crf-btn crf-btn--danger crf-btn--sm" href="<?php echo esc_url( Actions::entry_action_url( 'trash', $entry->id ) ); ?>"><?php echo wp_kses( Icons::svg( 'trash', 15 ), Icons::allowed_html() ); ?><?php esc_html_e( 'Trash', 'craftroq-forms' ); ?></a>
					<?php endif; ?>
				</div>
			</div>

			<?php
			/**
			 * Fires in the sidebar of the entry screen. Add-ons print panels here.
			 *
			 * @param \CraftRoq\CRForms\Entries\Entry   $entry Entry.
			 * @param \CraftRoq\CRForms\Forms\Form|null $form  Form.
			 */
			do_action( 'crforms_entry_sidebar', $entry, $form );
			?>
		</aside>
	</div>
</div>
