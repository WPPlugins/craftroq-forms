<?php
/**
 * Shared checks and redirects for admin actions.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Capability check, bulk selection and the redirect back to the list.
 */
trait HandlesRequests {

	/**
	 * Stops unless the current user may manage forms.
	 */
	private static function authorize(): void {
		if ( ! current_user_can( crforms_capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'craftroq-forms' ), 403 );
		}
	}

	/**
	 * Checks a bulk action request and returns the selected IDs and the URL to return to.
	 * Redirects with a notice when nothing is selected.
	 *
	 * @param string $nonce_action Nonce action of the list table, e.g. 'bulk-forms'.
	 * @param string $key          Request key of the checkboxes.
	 * @param string $list         List URL, used when there is no referer.
	 * @return array{0: int[], 1: string}
	 */
	private function bulk_request( string $nonce_action, string $key, string $list ): array {
		check_admin_referer( $nonce_action );
		self::authorize();

		$ids  = isset( $_REQUEST[ $key ] ) ? array_map( 'absint', (array) $_REQUEST[ $key ] ) : array();
		$back = remove_query_arg( array( 'action', 'action2', $key, '_wpnonce', '_wp_http_referer', 'crforms_notice', 'crforms_count' ), wp_get_referer() ? wp_get_referer() : $list );

		if ( array() === $ids ) {
			wp_safe_redirect( add_query_arg( 'crforms_notice', 'nothing_selected', $back ) );
			exit;
		}

		return array( $ids, $back );
	}

	/**
	 * Redirects back to the list after a bulk action with a notice. A page past the end,
	 * left empty by trashing or deleting, becomes the last page.
	 *
	 * @param string $back     List URL.
	 * @param string $notice   Notice key.
	 * @param int    $count    Number of items the notice reports.
	 * @param int    $total    Items left in the list.
	 * @param int    $per_page Items per page.
	 */
	private function bulk_done( string $back, string $notice, int $count, int $total, int $per_page ): void {
		$query = array();
		wp_parse_str( (string) wp_parse_url( $back, PHP_URL_QUERY ), $query );

		$last = max( 1, (int) ceil( $total / max( 1, $per_page ) ) );
		if ( absint( $query['paged'] ?? 1 ) > $last ) {
			$back = $last > 1 ? add_query_arg( 'paged', $last, $back ) : remove_query_arg( 'paged', $back );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'crforms_notice' => $notice,
					'crforms_count'  => $count,
				),
				$back
			)
		);
		exit;
	}

	/**
	 * "5 mins ago" within the last week, the date after that.
	 *
	 * @param int    $timestamp Unix timestamp.
	 * @param string $recent    Format for a recent time, with %s for the time difference.
	 * @param string $older     Format for an older time, with %s for the date.
	 */
	private static function time_ago( int $timestamp, string $recent, string $older ): string {
		return self::is_recent( $timestamp )
			? sprintf( $recent, human_time_diff( $timestamp ) )
			: sprintf( $older, wp_date( (string) get_option( 'date_format' ), $timestamp ) );
	}

	/**
	 * Whether a time is within the last week.
	 *
	 * @param int $timestamp Unix timestamp.
	 */
	private static function is_recent( int $timestamp ): bool {
		return time() - $timestamp < WEEK_IN_SECONDS;
	}
}
