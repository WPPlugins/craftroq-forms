<?php
/**
 * Brand bar and navigation above the plugin's admin screens.
 *
 * @package CraftRoq\CRForms
 *
 * @var string $current Current page key: forms, new, entries, settings, tools or upgrade.
 * @var int    $unread  Unread entries.
 */

use CraftRoq\CRForms\Admin\Icons;

defined( 'ABSPATH' ) || exit;

$crforms_unread = (int) ( $unread ?? 0 );
$crforms_links  = array(
	'forms'    => array( __( 'Forms', 'craftroq-forms' ), 'admin.php?page=craftroq-forms', 'forms' ),
	'entries'  => array( __( 'Entries', 'craftroq-forms' ), 'admin.php?page=craftroq-forms-entries', 'inbox' ),
	'settings' => array( __( 'Settings', 'craftroq-forms' ), 'admin.php?page=craftroq-forms-settings', 'settings' ),
	'tools'    => array( __( 'Import & Export', 'craftroq-forms' ), 'admin.php?page=craftroq-forms-tools', 'download' ),
);
?>
<header class="crforms-header">
	<a class="crforms-header__brand" href="<?php echo esc_url( admin_url( 'admin.php?page=craftroq-forms' ) ); ?>">
		<span class="crforms-logo" aria-hidden="true"><?php echo wp_kses( Icons::svg( 'forms', 18 ), Icons::allowed_html() ); ?></span>
		<span class="crforms-header__name"><?php esc_html_e( 'CraftRoq Forms', 'craftroq-forms' ); ?></span>
		<?php if ( crforms_is_pro() ) : ?>
			<span class="crforms-badge crforms-badge--pro"><?php esc_html_e( 'Pro', 'craftroq-forms' ); ?></span>
		<?php endif; ?>
	</a>

	<nav class="crforms-nav" aria-label="<?php esc_attr_e( 'CraftRoq Forms', 'craftroq-forms' ); ?>">
		<?php foreach ( $crforms_links as $crforms_key => $crforms_link ) : ?>
			<a href="<?php echo esc_url( admin_url( $crforms_link[1] ) ); ?>" class="<?php echo $crforms_key === $current ? 'is-active' : ''; ?>"<?php echo $crforms_key === $current ? ' aria-current="page"' : ''; ?>>
				<?php echo wp_kses( Icons::svg( $crforms_link[2], 16 ), Icons::allowed_html() ); ?>
				<?php echo esc_html( $crforms_link[0] ); ?>
				<?php if ( 'entries' === $crforms_key && $crforms_unread > 0 ) : ?>
					<span class="crforms-nav__count"><?php echo esc_html( number_format_i18n( $crforms_unread ) ); ?></span>
				<?php endif; ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<div class="crforms-header__actions">
		<?php if ( ! crforms_is_pro() ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=craftroq-forms-upgrade' ) ); ?>" class="crf-btn crf-btn--ghost crf-btn--sm">
				<?php echo wp_kses( Icons::svg( 'sparkles', 16 ), Icons::allowed_html() ); ?>
				<?php esc_html_e( 'Go Pro', 'craftroq-forms' ); ?>
			</a>
		<?php endif; ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=craftroq-forms-new' ) ); ?>" class="crf-btn crf-btn--primary">
			<?php echo wp_kses( Icons::svg( 'plus', 16 ), Icons::allowed_html() ); ?>
			<?php esc_html_e( 'New form', 'craftroq-forms' ); ?>
		</a>
	</div>
</header>
