<?php
/**
 * Stores forms in their own table.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Forms;

defined( 'ABSPATH' ) || exit;

// Forms live in the plugin's own table, which has no WordPress API, so queries go through
// $wpdb directly. find() keeps forms for the rest of the request; lists are not cached.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * CRUD for forms.
 */
final class FormRepository {

	private string $table;

	/**
	 * Per-request cache of loaded forms.
	 *
	 * @var array<int, Form|null>
	 */
	private array $cache = array();

	/**
	 * Constructor.
	 *
	 * @param \wpdb $wpdb Database connection.
	 */
	public function __construct( private \wpdb $wpdb ) {
		$this->table = $wpdb->prefix . 'crforms_forms';
	}

	/**
	 * One form, or null when it does not exist.
	 *
	 * @param int $id Form ID.
	 */
	public function find( int $id ): ?Form {
		if ( $id <= 0 ) {
			return null;
		}

		if ( ! array_key_exists( $id, $this->cache ) ) {
			$wpdb               = $this->wpdb;
			$row                = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table, $id ), ARRAY_A );
			$this->cache[ $id ] = $row ? $this->hydrate( $row ) : null;
		}

		return $this->cache[ $id ];
	}

	/**
	 * A page of forms.
	 *
	 * @param array<string, mixed> $args status, search, orderby, order, per_page, paged.
	 * @return Form[]
	 */
	public function query( array $args = array() ): array {
		$args = wp_parse_args(
			$args,
			array(
				'orderby'  => 'id',
				'order'    => 'DESC',
				'per_page' => 0,
				'paged'    => 1,
			)
		);

		$orderby  = in_array( $args['orderby'], array( 'id', 'title', 'created_at', 'updated_at' ), true ) ? $args['orderby'] : 'id';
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
				"SELECT * FROM %i WHERE {$where} ORDER BY %i {$order} LIMIT %d OFFSET %d",
				array_merge( array( $this->table ), $values, array( $orderby, $limit, $offset ) )
			),
			ARRAY_A
		);

		return array_map( array( $this, 'hydrate' ), (array) $rows );
	}

	/**
	 * Number of forms matching the filters.
	 *
	 * @param array<string, mixed> $args status, search.
	 */
	public function count( array $args = array() ): int {
		list( $where, $values ) = $this->where( $args );

		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where holds only placeholders; every value is passed to prepare().
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $this->table ), $values ) ) );
	}

	/**
	 * Creates a form.
	 *
	 * @param string                           $title    Title.
	 * @param array<int, array<string, mixed>> $fields   Clean field definitions.
	 * @param array<string, mixed>             $settings Clean settings.
	 * @param string                           $status   Status.
	 * @return int New form ID, or 0 on failure.
	 */
	public function create( string $title, array $fields, array $settings, string $status = 'publish' ): int {
		$now = current_time( 'mysql', true );

		$inserted = $this->wpdb->insert(
			$this->table,
			array(
				'title'      => $title,
				'status'     => $status,
				'fields'     => wp_json_encode( array_values( $fields ) ),
				'settings'   => wp_json_encode( $settings ),
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return 0;
		}

		$id = (int) $this->wpdb->insert_id;

		/**
		 * Fires after a form is created.
		 *
		 * @param int $id Form ID.
		 */
		do_action( 'crforms_form_created', $id );

		return $id;
	}

	/**
	 * Updates some columns of a form.
	 *
	 * @param int                  $id      Form ID.
	 * @param array<string, mixed> $changes Any of title, status, fields, settings.
	 */
	public function update( int $id, array $changes ): bool {
		$data = array_intersect_key( $changes, array_flip( array( 'title', 'status', 'fields', 'settings' ) ) );

		if ( isset( $data['fields'] ) ) {
			$data['fields'] = wp_json_encode( array_values( $data['fields'] ) );
		}
		if ( isset( $data['settings'] ) ) {
			$data['settings'] = wp_json_encode( $data['settings'] );
		}

		$data['updated_at'] = current_time( 'mysql', true );
		$updated            = false !== $this->wpdb->update( $this->table, $data, array( 'id' => $id ) );

		unset( $this->cache[ $id ] );

		if ( $updated ) {
			/**
			 * Fires after a form is saved.
			 *
			 * @param int $id Form ID.
			 */
			do_action( 'crforms_form_updated', $id );
		}

		return $updated;
	}

	/**
	 * Trashes, restores, activates or deactivates a form. Trashing remembers whether the
	 * form was active, and restoring puts that status back.
	 *
	 * @param int    $id     Form ID.
	 * @param string $action trash, restore, activate or deactivate.
	 */
	public function change_status( int $id, string $action ): bool {
		$form = $this->find( $id );

		if ( ! $form ) {
			return false;
		}

		$settings = $form->settings;

		switch ( $action ) {
			case 'trash':
				if ( 'trash' === $form->status ) {
					return true;
				}
				$settings['_status_before_trash'] = $form->status;
				return $this->update(
					$id,
					array(
						'status'   => 'trash',
						'settings' => $settings,
					)
				);

			case 'restore':
				$status = in_array( $settings['_status_before_trash'] ?? '', array( 'publish', 'draft' ), true ) ? $settings['_status_before_trash'] : 'draft';
				unset( $settings['_status_before_trash'] );
				return $this->update(
					$id,
					array(
						'status'   => $status,
						'settings' => $settings,
					)
				);

			case 'activate':
			case 'deactivate':
				return $this->update( $id, array( 'status' => 'activate' === $action ? 'publish' : 'draft' ) );
		}

		return false;
	}

	/**
	 * Copies a form. Entries are not copied.
	 *
	 * @param int $id Form ID.
	 * @return int The copy's ID, or 0 on failure.
	 */
	public function duplicate( int $id ): int {
		$form = $this->find( $id );

		if ( ! $form ) {
			return 0;
		}

		/* translators: %s: form title */
		$title = sprintf( __( '%s (copy)', 'craftroq-forms' ), $form->title );

		return $this->create( $title, $form->fields, $form->settings, 'publish' === $form->status ? 'publish' : 'draft' );
	}

	/**
	 * Permanently deletes a form. Its entries are deleted by the entry repository via the hook.
	 *
	 * @param int $id Form ID.
	 */
	public function delete( int $id ): bool {
		/**
		 * Fires before a form is permanently deleted.
		 *
		 * @param int $id Form ID.
		 */
		do_action( 'crforms_before_delete_form', $id );

		unset( $this->cache[ $id ] );

		return (bool) $this->wpdb->delete( $this->table, array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * WHERE clause for the filters, with placeholders, and the values for them.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return array{0: string, 1: array<int, string>}
	 */
	private function where( array $args ): array {
		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $args['status'] ) ) {
			$statuses = array_map( 'sanitize_key', (array) $args['status'] );
			$where[]  = 'status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$values   = array_merge( $values, $statuses );
		}

		if ( ! empty( $args['search'] ) ) {
			$where[]  = 'title LIKE %s';
			$values[] = '%' . $this->wpdb->esc_like( (string) $args['search'] ) . '%';
		}

		return array( implode( ' AND ', $where ), $values );
	}

	/**
	 * Turns a row into a Form.
	 *
	 * @param array<string, mixed> $row Database row.
	 */
	private function hydrate( array $row ): Form {
		$fields   = json_decode( (string) $row['fields'], true );
		$settings = json_decode( (string) $row['settings'], true );

		return new Form(
			(int) $row['id'],
			(string) $row['title'],
			(string) $row['status'],
			is_array( $fields ) ? array_values( $fields ) : array(),
			is_array( $settings ) ? $settings : array(),
			(string) $row['created_at'],
			(string) $row['updated_at']
		);
	}
}
