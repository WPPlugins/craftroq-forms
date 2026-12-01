<?php
/**
 * Stores partly filled forms that visitors saved to finish later.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Drafts;

defined( 'ABSPATH' ) || exit;

// Drafts live in the plugin's own table, which has no WordPress API. They are
// looked up by a secret token and change on every save, so they are not cached.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * CRUD for drafts. Only a hash of each resume token is stored, so a database
 * leak does not give away working resume links.
 */
final class DraftRepository {

	private string $table;

	/**
	 * Constructor.
	 *
	 * @param \wpdb $wpdb Database connection.
	 */
	public function __construct( private \wpdb $wpdb ) {
		$this->table = $wpdb->prefix . 'crforms_drafts';
	}

	/**
	 * Hash stored for a token.
	 *
	 * @param string $token Resume token.
	 */
	public static function hash( string $token ): string {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	/**
	 * A new random resume token.
	 */
	public static function new_token(): string {
		return wp_generate_password( 32, false );
	}

	/**
	 * The live draft for a token, or null.
	 *
	 * @param string $token Resume token.
	 * @return array{id: int, form_id: int, data: array<int, array{0: string, 1: string}>, email: string, emails_sent: int, page_url: string}|null
	 */
	public function find( string $token ): ?array {
		if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ) {
			return null;
		}

		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s AND expires_at > %s', $this->table, self::hash( $token ), current_time( 'mysql', true ) ), ARRAY_A );

		if ( ! $row ) {
			return null;
		}

		$data = json_decode( (string) $row['data'], true );

		return array(
			'id'          => (int) $row['id'],
			'form_id'     => (int) $row['form_id'],
			'data'        => is_array( $data ) ? $data : array(),
			'email'       => (string) $row['email'],
			'emails_sent' => (int) $row['emails_sent'],
			'page_url'    => (string) $row['page_url'],
		);
	}

	/**
	 * Creates a draft, or replaces the data of the draft with this token.
	 *
	 * @param string                                  $token    Resume token.
	 * @param int                                     $form_id  Form ID.
	 * @param array<int, array{0: string, 1: string}> $data     Name/value pairs.
	 * @param string                                  $page_url Page the form is on.
	 * @param int                                     $days     Days the draft is kept.
	 */
	public function save( string $token, int $form_id, array $data, string $page_url, int $days ): bool {
		$now     = current_time( 'mysql', true );
		$expires = gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS );
		$json    = (string) wp_json_encode( $data );
		$wpdb    = $this->wpdb;

		$existing = $this->find( $token );

		if ( $existing ) {
			return false !== $wpdb->update(
				$this->table,
				array(
					'data'       => $json,
					'page_url'   => $page_url,
					'updated_at' => $now,
					'expires_at' => $expires,
				),
				array( 'id' => $existing['id'] ),
				array( '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
		}

		return (bool) $wpdb->insert(
			$this->table,
			array(
				'form_id'     => $form_id,
				'token_hash'  => self::hash( $token ),
				'data'        => $json,
				'email'       => '',
				'emails_sent' => 0,
				'page_url'    => $page_url,
				'created_at'  => $now,
				'updated_at'  => $now,
				'expires_at'  => $expires,
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Records that the resume link was emailed to an address.
	 *
	 * @param int    $id    Draft ID.
	 * @param string $email Email address.
	 */
	public function record_email( int $id, string $email ): void {
		$wpdb = $this->wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET email = %s, emails_sent = emails_sent + 1 WHERE id = %d', $this->table, $email, $id ) );
	}

	/**
	 * Deletes the draft with this token.
	 *
	 * @param string $token Resume token.
	 */
	public function delete_by_token( string $token ): void {
		$wpdb = $this->wpdb;
		$wpdb->delete( $this->table, array( 'token_hash' => self::hash( $token ) ), array( '%s' ) );
	}

	/**
	 * Deletes every draft of a form.
	 *
	 * @param int $form_id Form ID.
	 */
	public function delete_form_drafts( int $form_id ): void {
		$wpdb = $this->wpdb;
		$wpdb->delete( $this->table, array( 'form_id' => $form_id ), array( '%d' ) );
	}

	/**
	 * Deletes expired drafts.
	 */
	public function purge_expired(): void {
		$wpdb = $this->wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at <= %s', $this->table, current_time( 'mysql', true ) ) );
	}

	/**
	 * Drafts whose resume link was emailed to an address.
	 *
	 * @param string $email Email address.
	 * @return array<int, array{id: int, form_id: int, created_at: string, expires_at: string}>
	 */
	public function find_by_email( string $email ): array {
		$wpdb = $this->wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, form_id, created_at, expires_at FROM %i WHERE email = %s ORDER BY id ASC LIMIT 100', $this->table, $email ), ARRAY_A );

		return array_map(
			fn( $row ) => array(
				'id'         => (int) $row['id'],
				'form_id'    => (int) $row['form_id'],
				'created_at' => (string) $row['created_at'],
				'expires_at' => (string) $row['expires_at'],
			),
			$rows
		);
	}

	/**
	 * Deletes drafts whose resume link was emailed to an address.
	 *
	 * @param string $email Email address.
	 */
	public function delete_by_email( string $email ): int {
		$wpdb = $this->wpdb;

		return (int) $wpdb->delete( $this->table, array( 'email' => $email ), array( '%s' ) );
	}
}
