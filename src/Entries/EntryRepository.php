<?php
/**
 * Stores entries in their own table.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Entries;

defined( 'ABSPATH' ) || exit;

// Entries live in the plugin's own table, which has no WordPress API, so queries go through
// $wpdb directly. They are not cached, except the unread count for the menu badge, which is
// cleared whenever an entry is created, changes status or is deleted.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * CRUD and queries for entries. Entry meta uses the WordPress metadata API
 * with the 'crforms_entry' meta type: add_metadata( 'crforms_entry', ... ).
 */
final class EntryRepository {

	public const META_TYPE     = 'crforms_entry';
	public const NOTE_KEY      = '_crforms_note';
	public const BACKFILL_HOOK = 'crforms_backfill_search_text';

	private const UNREAD_TRANSIENT = 'crforms_unread_count';
	private const BATCH            = 500;

	private string $table;

	/**
	 * Constructor.
	 *
	 * @param \wpdb $wpdb Database connection.
	 */
	public function __construct( private \wpdb $wpdb ) {
		$this->table = $wpdb->prefix . 'crforms_entries';

		add_action( 'crforms_before_delete_form', array( $this, 'delete_form_entries' ) );
		add_action( self::BACKFILL_HOOK, array( $this, 'backfill_search_text' ) );
	}

	/**
	 * Tells WordPress where the entry meta table is, so the metadata API works.
	 */
	public static function register_meta_table(): void {
		global $wpdb;

		$wpdb->crforms_entrymeta = $wpdb->prefix . 'crforms_entrymeta';
	}

	/**
	 * Saves a new entry.
	 *
	 * @param int                  $form_id Form ID.
	 * @param array<int, mixed>    $data    Values keyed by field ID.
	 * @param array<string, mixed> $context user_id, ip, user_agent, source_url.
	 * @return int Entry ID, or 0 on failure.
	 */
	public function create( int $form_id, array $data, array $context = array() ): int {
		$inserted = $this->wpdb->insert(
			$this->table,
			array(
				'form_id'    => $form_id,
				'status'     => 'unread',
				'starred'    => 0,
				'data'        => wp_json_encode( $data ),
				'search_text' => self::search_text( $data ),
				'user_id'     => (int) ( $context['user_id'] ?? 0 ),
				'ip'          => substr( (string) ( $context['ip'] ?? '' ), 0, 45 ),
				'user_agent'  => substr( (string) ( $context['user_agent'] ?? '' ), 0, 255 ),
				'source_url'  => (string) ( $context['source_url'] ?? '' ),
				'created_at'  => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return 0;
		}

		$this->flush_unread_count();

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * The answers of an entry as lower-case plain text, for searching. Labels and
	 * field types are left out so they do not match every entry.
	 *
	 * @param array<int, mixed> $data Values keyed by field ID.
	 */
	public static function search_text( array $data ): string {
		$text = array();

		foreach ( $data as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['value'] ) ) {
				continue;
			}
			$value = (array) $item['value'];
			array_walk_recursive(
				$value,
				function ( $value ) use ( &$text ): void {
					if ( is_scalar( $value ) && ! is_bool( $value ) && '' !== (string) $value ) {
						$text[] = (string) $value;
					}
				}
			);
		}

		return mb_strtolower( implode( "\n", $text ) );
	}

	/**
	 * One entry, or null.
	 *
	 * @param int $id Entry ID.
	 */
	public function find( int $id ): ?Entry {
		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table, $id ), ARRAY_A );

		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Entries matching the filters.
	 *
	 * @param array<string, mixed> $args form_id, status, starred, search, or_user_id, ids, before, orderby, order, per_page, paged.
	 * @return Entry[]
	 */
	public function query( array $args = array() ): array {
		$args = wp_parse_args(
			$args,
			array(
				'orderby'  => 'id',
				'order'    => 'DESC',
				'per_page' => 20,
				'paged'    => 1,
			)
		);

		$orderby  = in_array( $args['orderby'], array( 'id', 'created_at', 'status', 'starred' ), true ) ? $args['orderby'] : 'id';
		$order    = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$per_page = (int) $args['per_page'];

		// MySQL has no "LIMIT all", so the largest integer stands in for no limit.
		$limit  = $per_page > 0 ? $per_page : PHP_INT_MAX;
		$offset = $per_page > 0 ? max( 0, ( (int) $args['paged'] - 1 ) * $per_page ) : 0;

		list( $where, $values ) = $this->where( $args );

		$wpdb = $this->wpdb;
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where holds only placeholders; every value is passed to prepare().
		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The placeholders in $where get their values from $values.
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where holds only placeholders, and $order is ASC or DESC.
				"SELECT * FROM %i WHERE {$where} ORDER BY %i {$order}, id {$order} LIMIT %d OFFSET %d",
				array_merge( array( $this->table ), $values, array( $orderby, $limit, $offset ) )
			),
			ARRAY_A
		);

		return array_map( array( $this, 'hydrate' ), (array) $rows );
	}

	/**
	 * Number of entries matching the filters.
	 *
	 * @param array<string, mixed> $args Same filters as query().
	 */
	public function count( array $args = array() ): int {
		list( $where, $values ) = $this->where( $args );

		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where holds only placeholders; every value is passed to prepare().
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $this->table ), $values ) ) );
	}

	/**
	 * IDs of the newer and older entries of the same form, for paging on the entry screen.
	 *
	 * @param Entry $entry Entry.
	 * @return array{newer: int, older: int}
	 */
	public function neighbors( Entry $entry ): array {
		$wpdb  = $this->wpdb;
		$newer = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE form_id = %d AND status <> 'trash' AND id > %d ORDER BY id ASC LIMIT 1", $this->table, $entry->form_id, $entry->id ) );
		$older = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE form_id = %d AND status <> 'trash' AND id < %d ORDER BY id DESC LIMIT 1", $this->table, $entry->form_id, $entry->id ) );

		return array(
			'newer' => (int) $newer,
			'older' => (int) $older,
		);
	}

	/**
	 * Entry counts per form, excluding the trash.
	 *
	 * @param string $after Only entries created on or after this MySQL datetime (GMT), or '' for all.
	 * @return array<int, int> Counts keyed by form ID.
	 */
	public function counts_by_form( string $after = '' ): array {
		$wpdb   = $this->wpdb;
		$rows   = '' === $after
			? (array) $wpdb->get_results( $wpdb->prepare( "SELECT form_id, COUNT(*) AS total FROM %i WHERE status <> 'trash' GROUP BY form_id", $this->table ), ARRAY_A )
			: (array) $wpdb->get_results( $wpdb->prepare( "SELECT form_id, COUNT(*) AS total FROM %i WHERE status <> 'trash' AND created_at >= %s GROUP BY form_id", $this->table, $after ), ARRAY_A );
		$counts = array();

		foreach ( $rows as $row ) {
			$counts[ (int) $row['form_id'] ] = (int) $row['total'];
		}

		return $counts;
	}

	/**
	 * Unread entries, excluding the trash, for the menu badge. Cached, as it runs on every admin page.
	 */
	public function unread_count(): int {
		$count = get_transient( self::UNREAD_TRANSIENT );

		if ( false === $count ) {
			$count = $this->count( array( 'status' => 'unread' ) );
			set_transient( self::UNREAD_TRANSIENT, $count, DAY_IN_SECONDS );
		}

		return (int) $count;
	}

	/**
	 * Clears the cached unread count.
	 */
	private function flush_unread_count(): void {
		delete_transient( self::UNREAD_TRANSIENT );
	}

	/**
	 * Field IDs found in the data of entries matching the filters, with the label stored
	 * for each. Reads the entries in batches, so all of them are never in memory at once.
	 *
	 * @param array<string, mixed> $args Same filters as query().
	 * @return array<int, string> Labels keyed by field ID.
	 */
	public function stored_fields( array $args ): array {
		list( $where, $values ) = $this->where( $args );

		$wpdb   = $this->wpdb;
		$fields = array();
		$last   = 0;

		do {
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where holds only placeholders; every value is passed to prepare().
			$rows = (array) $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The placeholders in $where get their values from $values.
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where holds only placeholders.
					"SELECT id, data FROM %i WHERE {$where} AND id > %d ORDER BY id ASC LIMIT %d",
					array_merge( array( $this->table ), $values, array( $last, self::BATCH ) )
				),
				ARRAY_A
			);

			foreach ( $rows as $row ) {
				$last = (int) $row['id'];
				$data = json_decode( (string) $row['data'], true );
				foreach ( is_array( $data ) ? $data : array() as $field_id => $item ) {
					if ( is_array( $item ) && ! isset( $fields[ (int) $field_id ] ) ) {
						$fields[ (int) $field_id ] = (string) ( $item['label'] ?? '' );
					}
				}
			}
		} while ( self::BATCH === count( $rows ) );

		return $fields;
	}

	/**
	 * Fills search_text for entries stored before the column existed, one batch per run,
	 * and schedules the next run until none are left. Runs on WP-Cron.
	 */
	public function backfill_search_text(): void {
		$wpdb = $this->wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, data FROM %i WHERE search_text IS NULL ORDER BY id ASC LIMIT %d', $this->table, self::BATCH ), ARRAY_A );

		foreach ( $rows as $row ) {
			$data = json_decode( (string) $row['data'], true );
			$wpdb->update( $this->table, array( 'search_text' => self::search_text( is_array( $data ) ? $data : array() ) ), array( 'id' => (int) $row['id'] ), array( '%s' ), array( '%d' ) );
		}

		if ( self::BATCH === count( $rows ) ) {
			self::schedule_backfill();
		}
	}

	/**
	 * Schedules backfill_search_text() unless it is already scheduled.
	 */
	public static function schedule_backfill(): void {
		if ( ! wp_next_scheduled( self::BACKFILL_HOOK ) ) {
			wp_schedule_single_event( time(), self::BACKFILL_HOOK );
		}
	}

	/**
	 * Sets the status of entries.
	 *
	 * @param int[]  $ids    Entry IDs.
	 * @param string $status 'unread', 'read' or 'trash'.
	 */
	public function set_status( array $ids, string $status ): int {
		if ( ! in_array( $status, array( 'unread', 'read', 'trash' ), true ) ) {
			return 0;
		}

		$updated = $this->update_ids( $ids, 'status', $status );
		$this->flush_unread_count();

		return $updated;
	}

	/**
	 * Restores trashed entries as read.
	 *
	 * @param int[] $ids Entry IDs.
	 */
	public function restore( array $ids ): int {
		return $this->update_ids( $ids, 'status', 'read', 'trash' );
	}

	/**
	 * Stars or unstars entries.
	 *
	 * @param int[] $ids     Entry IDs.
	 * @param bool  $starred Starred.
	 */
	public function set_starred( array $ids, bool $starred ): int {
		return $this->update_ids( $ids, 'starred', $starred ? 1 : 0 );
	}

	/**
	 * Permanently deletes entries and their meta.
	 *
	 * @param int[] $ids Entry IDs.
	 */
	public function delete( array $ids ): int {
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );

		if ( array() === $ids ) {
			return 0;
		}

		/**
		 * Fires before entries are permanently deleted. Add-ons remove uploaded files here.
		 *
		 * @param int[] $ids Entry IDs.
		 */
		do_action( 'crforms_before_delete_entries', $ids );

		$wpdb = $this->wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE crforms_entry_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $wpdb->prefix . 'crforms_entrymeta' ), $ids ) ) );

		foreach ( $ids as $id ) {
			wp_cache_delete( $id, self::META_TYPE . '_meta' );
		}

		$deleted = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $this->table ), $ids ) ) );
		$this->flush_unread_count();

		return $deleted;
	}

	/**
	 * Deletes every entry of a form.
	 *
	 * @param int $form_id Form ID.
	 */
	public function delete_form_entries( int $form_id ): void {
		$wpdb = $this->wpdb;

		do {
			$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id = %d LIMIT 500', $this->table, $form_id ) ) );
			$this->delete( $ids );
			$more = 500 === count( $ids );
		} while ( $more );
	}

	/**
	 * IDs of entries created before a date, oldest first.
	 *
	 * @param string $before   MySQL datetime, GMT.
	 * @param string $status   Only this status, or '' for any.
	 * @param int    $limit    Maximum rows.
	 * @return int[]
	 */
	public function ids_before( string $before, string $status = '', int $limit = 500 ): array {
		$wpdb = $this->wpdb;
		$ids  = '' === $status
			? $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE created_at < %s ORDER BY id ASC LIMIT %d', $this->table, $before, $limit ) )
			: $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE created_at < %s AND status = %s ORDER BY id ASC LIMIT %d', $this->table, $before, $status, $limit ) );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Entry meta.
	 *
	 * @param int    $entry_id Entry ID.
	 * @param string $key      Meta key.
	 */
	public function get_meta( int $entry_id, string $key ): mixed {
		return get_metadata( self::META_TYPE, $entry_id, $key, true );
	}

	/**
	 * Sets entry meta.
	 *
	 * @param int    $entry_id Entry ID.
	 * @param string $key      Meta key.
	 * @param mixed  $value    Value.
	 */
	public function update_meta( int $entry_id, string $key, mixed $value ): void {
		update_metadata( self::META_TYPE, $entry_id, $key, $value );
	}

	/**
	 * Adds a private note to an entry.
	 *
	 * @param int    $entry_id Entry ID.
	 * @param string $text     Note text, already sanitised.
	 * @param int    $user_id  Author.
	 * @return int Meta ID of the note, or 0 on failure.
	 */
	public function add_note( int $entry_id, string $text, int $user_id ): int {
		$id = add_metadata(
			self::META_TYPE,
			$entry_id,
			self::NOTE_KEY,
			array(
				'user_id' => $user_id,
				'time'    => time(),
				'text'    => $text,
			)
		);

		return $id ? (int) $id : 0;
	}

	/**
	 * Notes of an entry, oldest first.
	 *
	 * @param int $entry_id Entry ID.
	 * @return array<int, array{id: int, user_id: int, time: int, text: string}>
	 */
	public function notes( int $entry_id ): array {
		$wpdb  = $this->wpdb;
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT meta_id, meta_value FROM %i WHERE crforms_entry_id = %d AND meta_key = %s ORDER BY meta_id ASC', $wpdb->prefix . 'crforms_entrymeta', $entry_id, self::NOTE_KEY ), ARRAY_A );
		$notes = array();

		foreach ( $rows as $row ) {
			$note = maybe_unserialize( (string) $row['meta_value'] );
			if ( ! is_array( $note ) ) {
				continue;
			}
			$notes[] = array(
				'id'      => (int) $row['meta_id'],
				'user_id' => (int) ( $note['user_id'] ?? 0 ),
				'time'    => (int) ( $note['time'] ?? 0 ),
				'text'    => (string) ( $note['text'] ?? '' ),
			);
		}

		return $notes;
	}

	/**
	 * Deletes one note of an entry.
	 *
	 * @param int $entry_id Entry ID.
	 * @param int $note_id  Meta ID of the note.
	 */
	public function delete_note( int $entry_id, int $note_id ): bool {
		$meta = get_metadata_by_mid( self::META_TYPE, $note_id );

		if ( ! $meta || self::NOTE_KEY !== $meta->meta_key || $entry_id !== (int) $meta->crforms_entry_id ) {
			return false;
		}

		return delete_metadata_by_mid( self::META_TYPE, $note_id );
	}

	/**
	 * Sets one column on a set of entries.
	 *
	 * @param int[]      $ids    Entry IDs.
	 * @param string     $column 'status' or 'starred'.
	 * @param int|string $value  New value.
	 * @param string     $only   Only change entries with this status, or '' for any.
	 */
	private function update_ids( array $ids, string $column, int|string $value, string $only = '' ): int {
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );

		if ( array() === $ids || ! in_array( $column, array( 'status', 'starred' ), true ) ) {
			return 0;
		}

		$wpdb = $this->wpdb;
		$sql  = 'UPDATE %i SET %i = %s WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
		$args = array_merge( array( $this->table, $column, $value ), $ids );

		if ( '' !== $only ) {
			$sql   .= ' AND status = %s';
			$args[] = $only;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql holds only placeholders; every value is passed to prepare().
		return (int) $wpdb->query( $wpdb->prepare( $sql, $args ) );
	}

	/**
	 * WHERE clause for the filters, with placeholders, and the values for them.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return array{0: string, 1: array<int, int|string>}
	 */
	private function where( array $args ): array {
		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $args['form_id'] ) ) {
			$where[]  = 'form_id = %d';
			$values[] = (int) $args['form_id'];
		}

		$status = (string) ( $args['status'] ?? '' );
		if ( 'trash' === $status || 'unread' === $status || 'read' === $status ) {
			$where[]  = 'status = %s';
			$values[] = $status;
		} elseif ( 'any' !== $status ) {
			$where[] = "status <> 'trash'";
		}

		if ( ! empty( $args['starred'] ) ) {
			$where[] = 'starred = 1';
		}

		if ( ! empty( $args['after'] ) ) {
			$where[]  = 'created_at >= %s';
			$values[] = (string) $args['after'];
		}

		if ( ! empty( $args['ids'] ) ) {
			$ids     = array_map( 'absint', (array) $args['ids'] );
			$where[] = 'id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
			$values  = array_merge( $values, $ids );
		}

		if ( ! empty( $args['search'] ) ) {
			$values[] = '%' . $this->wpdb->esc_like( mb_strtolower( (string) $args['search'] ) ) . '%';
			// Entries not backfilled yet are searched in their JSON, which escapes slashes and unicode the way json_encode does.
			$values[] = '%' . $this->wpdb->esc_like( trim( (string) wp_json_encode( (string) $args['search'] ), '"' ) ) . '%';
			$match    = '( search_text LIKE %s OR ( search_text IS NULL AND data LIKE %s ) )';
			if ( ! empty( $args['or_user_id'] ) ) {
				// Also entries this user sent, whether or not they contain the search text.
				$where[]  = '( ' . $match . ' OR user_id = %d )';
				$values[] = (int) $args['or_user_id'];
			} else {
				$where[] = $match;
			}
		}

		return array( implode( ' AND ', $where ), $values );
	}

	/**
	 * Turns a row into an Entry.
	 *
	 * @param array<string, mixed> $row Database row.
	 */
	private function hydrate( array $row ): Entry {
		$data = json_decode( (string) $row['data'], true );

		return new Entry(
			(int) $row['id'],
			(int) $row['form_id'],
			(string) $row['status'],
			(bool) $row['starred'],
			is_array( $data ) ? $data : array(),
			(int) $row['user_id'],
			(string) $row['ip'],
			(string) $row['user_agent'],
			(string) $row['source_url'],
			(string) $row['created_at']
		);
	}
}
