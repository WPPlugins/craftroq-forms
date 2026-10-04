<?php
/**
 * Deletes old entries on a schedule.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Entries;

use CraftRoq\CRForms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Daily cleanup: entries older than the retention period, and entries that
 * have been in the trash for 30 days.
 */
final class Retention {

	public const HOOK = 'crforms_daily_cleanup';

	/**
	 * Constructor.
	 *
	 * @param EntryRepository $entries  Entries.
	 * @param Settings        $settings Settings.
	 */
	public function __construct( private EntryRepository $entries, private Settings $settings ) {}

	/**
	 * Hooks the cleanup and makes sure it is scheduled.
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ) );

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Removes the schedule. Runs on deactivation.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Deletes expired entries in batches.
	 */
	public function run(): void {
		$days = (int) $this->settings->get( 'retention_days' );

		if ( $days > 0 ) {
			$this->purge( gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ), '' );
		}

		/**
		 * Filters how many days entries stay in the trash.
		 *
		 * @param int $days Default 30.
		 */
		$trash_days = (int) apply_filters( 'crforms_trash_days', 30 );

		if ( $trash_days > 0 ) {
			$this->purge( gmdate( 'Y-m-d H:i:s', time() - $trash_days * DAY_IN_SECONDS ), 'trash' );
		}
	}

	/**
	 * Deletes entries older than a date.
	 *
	 * @param string $before MySQL datetime, GMT.
	 * @param string $status Only this status, or '' for any.
	 */
	private function purge( string $before, string $status ): void {
		// Bounded so one run never times out; the rest goes tomorrow.
		for ( $batch = 0; $batch < 20; $batch++ ) {
			$ids = $this->entries->ids_before( $before, $status );

			if ( array() === $ids ) {
				return;
			}

			$this->entries->delete( $ids );
		}
	}
}
