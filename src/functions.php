<?php
/**
 * Public helper functions for themes and add-ons.
 *
 * @package CraftRoq\CRForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the running plugin instance, or null before plugins_loaded.
 */
function crforms(): ?CraftRoq\CRForms\Plugin {
	return CraftRoq\CRForms\Plugin::instance();
}

/**
 * The capability needed to build forms, read entries and change settings.
 */
function crforms_capability(): string {
	/**
	 * Filters the capability required to manage CraftRoq Forms.
	 *
	 * @param string $capability Default 'manage_options'.
	 */
	return (string) apply_filters( 'crforms_capability', 'manage_options' );
}

/**
 * Whether CraftRoq Forms Pro is active. The Pro add-on switches this on.
 */
function crforms_is_pro(): bool {
	/**
	 * Filters whether the Pro add-on is active.
	 *
	 * @param bool $is_pro Default false.
	 */
	return (bool) apply_filters( 'crforms_is_pro', false );
}

/**
 * Renders a form. Same output as the [crforms] shortcode.
 *
 * @param int                  $form_id Form ID.
 * @param array<string, mixed> $atts    Optional attributes: title (bool), description (bool).
 */
function crforms_render( int $form_id, array $atts = array() ): string {
	$plugin = crforms();

	return $plugin ? $plugin->renderer()->render( $form_id, $atts ) : '';
}
