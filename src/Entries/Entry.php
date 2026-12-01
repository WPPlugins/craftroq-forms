<?php
/**
 * A stored submission.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Entries;

defined( 'ABSPATH' ) || exit;

/**
 * One entry. Each value keeps a copy of the field's label and type at the
 * time of submission, so entries stay readable after the form changes.
 */
final class Entry {

	/**
	 * Constructor.
	 *
	 * @param int               $id         Entry ID.
	 * @param int               $form_id    Form ID.
	 * @param string            $status     'unread', 'read' or 'trash'.
	 * @param bool              $starred    Whether the entry is starred.
	 * @param array<int, mixed> $data       Values keyed by field ID, each an array of label, type and value.
	 * @param int               $user_id    Submitting user, 0 for visitors.
	 * @param string            $ip         Visitor IP, if stored.
	 * @param string            $user_agent Browser user agent, if stored.
	 * @param string            $source_url Page the form was submitted from.
	 * @param string            $created_at MySQL datetime, GMT.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $form_id,
		public readonly string $status,
		public readonly bool $starred,
		public readonly array $data,
		public readonly int $user_id,
		public readonly string $ip,
		public readonly string $user_agent,
		public readonly string $source_url,
		public readonly string $created_at
	) {}

	/**
	 * Stored value of one field, or null.
	 *
	 * @param int $field_id Field ID.
	 */
	public function value( int $field_id ): mixed {
		return is_array( $this->data[ $field_id ] ?? null ) ? ( $this->data[ $field_id ]['value'] ?? null ) : null;
	}

	/**
	 * The sender's name and email, the first ones answered, and up to three other answers
	 * as a preview.
	 *
	 * @param callable $format Turns a stored value into plain text: fn( array $item ): string.
	 * @return array{name: string, email: string, parts: string[]}
	 */
	public function sender( callable $format ): array {
		$name    = '';
		$email   = '';
		$parts   = array();
		$skipped = array( 'hidden', 'signature', 'file', 'consent', 'page_break', 'section', 'html' );

		foreach ( $this->data as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$type = (string) ( $item['type'] ?? '' );
			$text = trim( (string) $format( $item ) );

			if ( '' === $text ) {
				continue;
			}
			if ( 'name' === $type && '' === $name ) {
				$name = $text;
				continue;
			}
			if ( 'email' === $type && '' === $email ) {
				$email = $text;
				continue;
			}
			if ( ! in_array( $type, $skipped, true ) && count( $parts ) < 3 ) {
				$parts[] = str_replace( "\n", ' ', $text );
			}
		}

		return array(
			'name'  => $name,
			'email' => $email,
			'parts' => $parts,
		);
	}

	/**
	 * Title for an entry with no name or email: "Entry #12".
	 */
	public function fallback_title(): string {
		/* translators: %d: entry ID */
		return sprintf( __( 'Entry #%d', 'craftroq-forms' ), $this->id );
	}

	/**
	 * Submission time as a Unix timestamp.
	 */
	public function timestamp(): int {
		return (int) strtotime( $this->created_at . ' UTC' );
	}

	/**
	 * Submission time formatted with the site's date and time formats.
	 */
	public function date(): string {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $this->timestamp() );
	}

	/**
	 * Admin URL of the entry.
	 */
	public function admin_url(): string {
		return add_query_arg(
			array(
				'page'     => 'craftroq-forms-entries',
				'entry_id' => $this->id,
			),
			admin_url( 'admin.php' )
		);
	}
}
