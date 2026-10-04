<?php
/**
 * Entries list table.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Admin;

use CraftRoq\CRForms\Entries\Entry;
use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Plugin;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * The CraftRoq Forms › Entries screen. With a form selected, the first fields of
 * that form get their own columns.
 */
final class EntriesTable extends \WP_List_Table {

	private const FIELD_COLUMNS = 4;

	private ?Form $form = null;

	/**
	 * Forms by ID, for the Form column.
	 *
	 * @var array<int, Form|null>
	 */
	private array $forms = array();

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {
		parent::__construct(
			array(
				'singular' => 'entry',
				'plural'   => 'entries',
				'ajax'     => false,
			)
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- List filter.
		$form_id    = isset( $_REQUEST['form_id'] ) ? absint( $_REQUEST['form_id'] ) : 0;
		$this->form = $form_id ? $plugin->forms()->find( $form_id ) : null;
	}

	/**
	 * Selected form.
	 */
	public function form(): ?Form {
		return $this->form;
	}

	/**
	 * Current status view: all, unread, starred or trash.
	 */
	public function view(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- List filter.
		$view = isset( $_REQUEST['status'] ) ? sanitize_key( $_REQUEST['status'] ) : 'all';

		return in_array( $view, array( 'all', 'unread', 'starred', 'trash' ), true ) ? $view : 'all';
	}

	/**
	 * Query filters for a view.
	 *
	 * @param string $view View.
	 * @return array<string, mixed>
	 */
	private function filters( string $view ): array {
		return array(
			'form_id' => $this->form?->id,
			'status'  => in_array( $view, array( 'unread', 'trash' ), true ) ? $view : '',
			'starred' => 'starred' === $view,
		);
	}

	/**
	 * Input fields shown as columns.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function field_columns(): array {
		if ( ! $this->form ) {
			return array();
		}

		$fields = array();
		foreach ( $this->form->fields as $field ) {
			$type = $this->plugin->fields()->for_field( $field );
			if ( $type && $type->is_input() && 'hidden' !== $field['type'] ) {
				$fields[ (int) $field['id'] ] = $field;
			}
			if ( count( $fields ) >= self::FIELD_COLUMNS ) {
				break;
			}
		}

		return $fields;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		$columns = array(
			'cb'   => '<input type="checkbox">',
			'star' => Icons::svg( 'star', 15 ) . '<span class="screen-reader-text">' . esc_html__( 'Starred', 'craftroq-forms' ) . '</span>',
		);

		if ( $this->form ) {
			foreach ( $this->field_columns() as $id => $field ) {
				$columns[ 'field_' . $id ] = esc_html( (string) ( $field['label'] ?? '' ) );
			}
		} else {
			$columns['summary'] = __( 'Entry', 'craftroq-forms' );
			$columns['form']    = __( 'Form', 'craftroq-forms' );
		}

		$columns['date'] = __( 'Date', 'craftroq-forms' );

		return $columns;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<int, mixed>>
	 */
	protected function get_sortable_columns(): array {
		return array( 'date' => array( 'id', true ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, string>
	 */
	protected function get_views(): array {
		$base  = admin_url( 'admin.php?page=craftroq-forms-entries' . ( $this->form ? '&form_id=' . $this->form->id : '' ) );
		$views = array(
			'all'     => __( 'All', 'craftroq-forms' ),
			'unread'  => __( 'Unread', 'craftroq-forms' ),
			'starred' => __( 'Starred', 'craftroq-forms' ),
			'trash'   => __( 'Trash', 'craftroq-forms' ),
		);
		$links = array();

		foreach ( $views as $view => $label ) {
			$count = $this->plugin->entries()->count( $this->filters( $view ) );

			$links[ $view ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( 'all' === $view ? $base : add_query_arg( 'status', $view, $base ) ),
				$this->view() === $view ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				number_format_i18n( $count )
			);
		}

		return $links;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions(): array {
		if ( 'trash' === $this->view() ) {
			return array(
				'restore' => __( 'Restore', 'craftroq-forms' ),
				'delete'  => __( 'Delete permanently', 'craftroq-forms' ),
			);
		}

		return array(
			'read'   => __( 'Mark as read', 'craftroq-forms' ),
			'unread' => __( 'Mark as unread', 'craftroq-forms' ),
			'star'   => __( 'Star', 'craftroq-forms' ),
			'unstar' => __( 'Unstar', 'craftroq-forms' ),
			'trash'  => __( 'Move to Trash', 'craftroq-forms' ),
		);
	}

	/**
	 * Runs a bulk action, then redirects.
	 */
	public function process_bulk_action(): void {
		$action  = $this->current_action();
		$allowed = array( 'read', 'unread', 'star', 'unstar', 'trash', 'restore', 'delete' );

		if ( ! $action || ! in_array( $action, $allowed, true ) ) {
			return;
		}

		check_admin_referer( 'bulk-entries' );

		if ( ! current_user_can( crforms_capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'craftroq-forms' ), 403 );
		}

		$ids     = isset( $_REQUEST['entry'] ) ? array_map( 'absint', (array) $_REQUEST['entry'] ) : array();
		$entries = $this->plugin->entries();
		$back    = remove_query_arg( array( 'action', 'action2', 'entry', '_wpnonce', '_wp_http_referer', 'crforms_notice', 'crforms_count' ), wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=craftroq-forms-entries' ) );

		if ( array() === $ids ) {
			wp_safe_redirect( add_query_arg( 'crforms_notice', 'nothing_selected', $back ) );
			exit;
		}

		$count = match ( $action ) {
			'read', 'unread', 'trash' => $entries->set_status( $ids, $action ),
			'star', 'unstar'          => $entries->set_starred( $ids, 'star' === $action ),
			'restore'                 => $entries->restore( $ids ),
			'delete'                  => $entries->delete( $ids ),
		};

		wp_safe_redirect(
			add_query_arg(
				array(
					'crforms_notice' => 'delete' === $action ? 'entries_deleted' : 'entries_updated',
					'crforms_count'  => $count,
				),
				$back
			)
		);
		exit;
	}

	/**
	 * {@inheritDoc}
	 */
	public function prepare_items(): void {
		$per_page = $this->get_items_per_page( 'crforms_entries_per_page', 20 );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- List filters.
		$args = $this->filters( $this->view() ) + array(
			'search' => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '',
			'order'  => isset( $_REQUEST['order'] ) ? sanitize_key( $_REQUEST['order'] ) : 'desc',
		);
		// phpcs:enable

		$this->items = $this->plugin->entries()->query(
			$args + array(
				'per_page' => $per_page,
				'paged'    => $this->get_pagenum(),
			)
		);

		$this->set_pagination_args(
			array(
				'total_items' => $this->plugin->entries()->count( $args ),
				'per_page'    => $per_page,
			)
		);

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), $this->get_default_primary_column_name() );
	}

	/**
	 * The first column after the checkbox and the star holds the link and row actions.
	 */
	protected function get_default_primary_column_name(): string {
		return (string) ( array_keys( $this->get_columns() )[2] ?? 'date' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function no_items(): void {
		esc_html_e( 'No entries found.', 'craftroq-forms' );
	}

	/**
	 * Highlights unread rows.
	 *
	 * @param Entry $item Entry.
	 */
	public function single_row( $item ): void {
		echo '<tr class="' . ( 'unread' === $item->status ? 'crforms-unread' : '' ) . '">';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Checkbox column.
	 *
	 * @param Entry $item Entry.
	 */
	protected function column_cb( $item ): string {
		return sprintf(
			'<label class="screen-reader-text" for="cb-entry-%1$d">%2$s</label><input type="checkbox" id="cb-entry-%1$d" name="entry[]" value="%1$d">',
			$item->id,
			/* translators: %d: entry ID */
			esc_html( sprintf( __( 'Select entry %d', 'craftroq-forms' ), $item->id ) )
		);
	}

	/**
	 * Star toggle.
	 *
	 * @param Entry $item Entry.
	 */
	protected function column_star( $item ): string {
		$back = remove_query_arg( array( 'crforms_notice', 'crforms_count' ) );

		return sprintf(
			'<a href="%1$s" class="crforms-star%2$s" title="%3$s" data-star="%4$s" data-unstar="%5$s" aria-pressed="%6$s">%7$s<span class="screen-reader-text">%3$s</span></a>',
			esc_url( Actions::entry_action_url( $item->starred ? 'unstar' : 'star', $item->id, $back ) ),
			$item->starred ? ' is-starred' : '',
			esc_attr( $item->starred ? __( 'Unstar', 'craftroq-forms' ) : __( 'Star', 'craftroq-forms' ) ),
			esc_url( Actions::entry_action_url( 'star', $item->id, $back ) ),
			esc_url( Actions::entry_action_url( 'unstar', $item->id, $back ) ),
			$item->starred ? 'true' : 'false',
			Icons::svg( 'star', 18 )
		);
	}

	/**
	 * Field value columns, and the primary column's row actions.
	 *
	 * @param Entry  $item        Entry.
	 * @param string $column_name Column.
	 */
	protected function column_default( $item, $column_name ): string {
		if ( ! str_starts_with( $column_name, 'field_' ) ) {
			return '';
		}

		$field_id = (int) substr( $column_name, 6 );
		$data     = $item->data[ $field_id ] ?? null;
		$value    = is_array( $data ) ? $this->plugin->smart_tags()->format( $data, $this->form?->field( $field_id ), false ) : '';
		$value    = '' !== $value ? esc_html( wp_trim_words( $value, 12 ) ) : '<span aria-hidden="true">—</span>';

		if ( $this->get_primary_column_name() === $column_name ) {
			$who   = $this->identity( $item );
			$title = '' !== trim( wp_strip_all_tags( $value ) ) && ! str_contains( $value, 'aria-hidden' ) ? wp_strip_all_tags( $value ) : $who['title'];
			// The other fields have their own columns, so the second line is left for the row actions.
			$snippet = '';

			return $this->entry_cell( $item, $title, $snippet, $who );
		}

		return '' !== $value ? '<span class="crf-cell-text">' . $value . '</span>' : $value;
	}

	/**
	 * Summary column used across all forms.
	 *
	 * @param Entry $item Entry.
	 */
	protected function column_summary( $item ): string {
		$who = $this->identity( $item );

		return $this->entry_cell( $item, $who['title'], $who['snippet'], $who );
	}

	/**
	 * Who sent an entry, and a short preview of what they wrote.
	 *
	 * @param Entry $item Entry.
	 * @return array{title: string, email: string, initials: string, snippet: string, seed: string}
	 */
	private function identity( Entry $item ): array {
		$tags    = $this->plugin->smart_tags();
		$name    = '';
		$email   = '';
		$parts   = array();
		$skipped = array( 'hidden', 'signature', 'file', 'consent', 'page_break', 'section', 'html' );

		foreach ( $item->data as $data ) {
			if ( ! is_array( $data ) ) {
				continue;
			}
			$type = (string) ( $data['type'] ?? '' );
			$text = trim( $tags->format( $data, null, false ) );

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

		if ( '' === $name && '' === $email && array() !== $parts ) {
			$name = (string) array_shift( $parts );
		}

		/* translators: %d: entry ID */
		$title   = '' !== $name ? $name : ( '' !== $email ? $email : sprintf( __( 'Entry #%d', 'craftroq-forms' ), $item->id ) );
		$snippet = implode( ' · ', array_filter( array( '' !== $name ? $email : '', ...$parts ) ) );

		$source   = '' !== $name ? $name : $email;
		$words    = preg_split( '/[\s@._-]+/', $source, -1, PREG_SPLIT_NO_EMPTY );
		$words    = $words ? $words : array( '#' );
		$initials = mb_strtoupper( mb_substr( $words[0], 0, 1 ) . ( '' !== $name && isset( $words[1] ) ? mb_substr( (string) end( $words ), 0, 1 ) : '' ) );

		return array(
			'title'    => wp_trim_words( $title, 8 ),
			'email'    => $email,
			'initials' => '' !== $source ? $initials : '#',
			'snippet'  => wp_trim_words( $snippet, 18 ),
			'seed'     => '' !== $source ? $source : (string) $item->id,
		);
	}

	/**
	 * The avatar, title, preview and row actions of an entry.
	 *
	 * @param Entry                $item    Entry.
	 * @param string               $title   Title.
	 * @param string               $snippet Preview line.
	 * @param array<string, mixed> $who     Identity.
	 */
	private function entry_cell( Entry $item, string $title, string $snippet, array $who ): string {
		$palette = array(
			array( '#6366f1', '#8b5cf6' ),
			array( '#0ea5e9', '#6366f1' ),
			array( '#10b981', '#0ea5e9' ),
			array( '#f59e0b', '#ef4444' ),
			array( '#ec4899', '#8b5cf6' ),
			array( '#14b8a6', '#22c55e' ),
			array( '#f97316', '#ec4899' ),
			array( '#64748b', '#334155' ),
		);
		$colors  = $palette[ abs( crc32( strtolower( (string) $who['seed'] ) ) ) % count( $palette ) ];

		return sprintf(
			'<div class="crf-entry-cell"><span class="crf-avatar" style="--crf-a:%1$s;--crf-b:%2$s" aria-hidden="true">%3$s<span class="crf-avatar__dot"></span></span><div class="crf-entry-cell__text"><a class="row-title" href="%4$s">%5$s</a><div class="crf-entry-cell__sub">%6$s%7$s</div></div></div>',
			esc_attr( $colors[0] ),
			esc_attr( $colors[1] ),
			esc_html( (string) $who['initials'] ),
			esc_url( $item->admin_url() ),
			esc_html( $title ),
			'' !== $snippet ? '<span class="crf-entry-cell__snippet">' . esc_html( $snippet ) . '</span>' : '<span class="crf-entry-cell__snippet"></span>',
			$this->entry_actions( $item )
		) . ( 'unread' === $item->status ? '<span class="screen-reader-text">' . esc_html__( 'Unread', 'craftroq-forms' ) . '</span>' : '' );
	}

	/**
	 * Form column.
	 *
	 * @param Entry $item Entry.
	 */
	protected function column_form( $item ): string {
		if ( ! array_key_exists( $item->form_id, $this->forms ) ) {
			$this->forms[ $item->form_id ] = $this->plugin->forms()->find( $item->form_id );
		}

		$form = $this->forms[ $item->form_id ];

		return $form
			? sprintf( '<a class="crf-form-chip" href="%1$s">%2$s</a>', esc_url( admin_url( 'admin.php?page=craftroq-forms-entries&form_id=' . $form->id ) ), esc_html( $form->title ) )
			: '<span class="crf-form-chip is-muted">' . esc_html__( '(deleted form)', 'craftroq-forms' ) . '</span>';
	}

	/**
	 * Date column.
	 *
	 * @param Entry $item Entry.
	 */
	protected function column_date( $item ): string {
		$recent = time() - $item->timestamp() < WEEK_IN_SECONDS;

		return sprintf(
			'<time class="crf-when" datetime="%1$s" title="%2$s"><span class="crf-when__main">%3$s</span><span class="crf-when__sub">%4$s</span></time>',
			esc_attr( gmdate( 'c', $item->timestamp() ) ),
			esc_attr( $item->date() ),
			/* translators: %s: human readable time difference */
			esc_html( $recent ? sprintf( __( '%s ago', 'craftroq-forms' ), human_time_diff( $item->timestamp() ) ) : wp_date( (string) get_option( 'date_format' ), $item->timestamp() ) ),
			esc_html( wp_date( $recent ? 'M j, ' . get_option( 'time_format' ) : (string) get_option( 'time_format' ), $item->timestamp() ) )
		);
	}

	/**
	 * Row actions for an entry.
	 *
	 * @param Entry $item Entry.
	 */
	private function entry_actions( Entry $item ): string {
		$back = remove_query_arg( array( 'crforms_notice', 'crforms_count' ) );

		if ( 'trash' === $item->status ) {
			$actions = array(
				'restore' => sprintf( '<a href="%s">%s</a>', esc_url( Actions::entry_action_url( 'restore', $item->id, $back ) ), esc_html__( 'Restore', 'craftroq-forms' ) ),
				'delete'  => sprintf( '<a href="%s" class="submitdelete crforms-confirm">%s</a>', esc_url( Actions::entry_action_url( 'delete', $item->id ) ), esc_html__( 'Delete permanently', 'craftroq-forms' ) ),
			);
		} else {
			$toggle  = 'unread' === $item->status ? 'read' : 'unread';
			$actions = array(
				'view'  => sprintf( '<a href="%s">%s</a>', esc_url( $item->admin_url() ), esc_html__( 'View', 'craftroq-forms' ) ),
				$toggle => sprintf( '<a href="%s">%s</a>', esc_url( Actions::entry_action_url( $toggle, $item->id, $back ) ), 'read' === $toggle ? esc_html__( 'Mark read', 'craftroq-forms' ) : esc_html__( 'Mark unread', 'craftroq-forms' ) ),
				'trash' => sprintf( '<a href="%s" class="submitdelete">%s</a>', esc_url( Actions::entry_action_url( 'trash', $item->id ) ), esc_html__( 'Trash', 'craftroq-forms' ) ),
			);
		}

		return $this->row_actions( $actions );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Entry  $item        Entry.
	 * @param string $column_name Column.
	 * @param string $primary     Primary column.
	 */
	protected function handle_row_actions( $item, $column_name, $primary ): string {
		// Row actions are printed inside the primary column itself.
		return '';
	}
}
