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
 * The visitor's IP address, or '' when it is not a valid IP.
 */
function crforms_visitor_ip(): string {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

	/**
	 * Filters the visitor IP. Sites behind a trusted proxy can read a forwarded header here.
	 *
	 * @param string $ip IP address from REMOTE_ADDR.
	 */
	$ip = (string) apply_filters( 'crforms_visitor_ip', $ip );

	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
}

/**
 * Counts an action and says whether it is still within its limit. The window
 * is fixed: it starts with the first hit and does not grow with later ones.
 * A per-IP limit is skipped when the visitor's IP is not valid, rather than
 * putting all such visitors in one shared counter.
 *
 * @param string $action Action name.
 * @param int    $limit  Allowed hits per window; 0 or less turns the limit off.
 * @param int    $window Window length in seconds.
 * @param bool   $per_ip Count per visitor IP (true) or for the whole site (false).
 * @param bool   $count  Count this hit (true), or only check whether one more would be allowed (false).
 */
function crforms_rate_limit( string $action, int $limit, int $window, bool $per_ip = true, bool $count = true ): bool {
	if ( $limit <= 0 || ( $per_ip && '' === crforms_visitor_ip() ) ) {
		return true;
	}

	$key = 'crforms_rl_' . md5( $action . '|' . ( $per_ip ? crforms_visitor_ip() : 'site' ) );
	$now = time();
	$hit = get_transient( $key );

	if ( ! is_array( $hit ) || (int) ( $hit['expires'] ?? 0 ) <= $now ) {
		$hit = array(
			'count'   => 0,
			'expires' => $now + max( 1, $window ),
		);
	}

	if ( (int) $hit['count'] >= $limit ) {
		return false;
	}

	if ( ! $count ) {
		return true;
	}

	$hit['count'] = (int) $hit['count'] + 1;
	set_transient( $key, $hit, max( 1, (int) $hit['expires'] - $now ) );

	return true;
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
