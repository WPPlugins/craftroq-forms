<?php
/**
 * Forms list table.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Admin;

use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Frontend\Preview;
use CraftRoq\CRForms\Plugin;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * The CraftRoq Forms › All Forms screen.
 */
final class FormsTable extends \WP_List_Table {

	use HandlesRequests;

	/**
	 * Entry counts keyed by form ID.
	 *
	 * @var array<int, int>
	 */
	private array $entry_counts = array();

	/**
	 * Entry counts including the trash, keyed by form ID, for trashed forms.
	 *
	 * @var array<int, int>
	 */
	private array $all_entry_counts = array();

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {
		parent::__construct(
			array(
				'singular' => 'form',
				'plural'   => 'forms',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Current status view.
	 */
	private function status(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- List filter.
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( $_REQUEST['status'] ) : 'all';

		return in_array( $status, array( 'all', 'publish', 'draft', 'trash' ), true ) ? $status : 'all';
	}

	/**
	 * Statuses a view shows.
	 *
	 * @param string $view View.
	 * @return string[]
	 */
	private function statuses( string $view ): array {
		return 'all' === $view ? array( 'publish', 'draft' ) : array( $view );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'cb'        => '<input type="checkbox">',
			'title'     => __( 'Name', 'craftroq-forms' ),
			'shortcode' => __( 'Shortcode', 'craftroq-forms' ),
			'entries'   => __( 'Entries', 'craftroq-forms' ),
			'status'    => __( 'Status', 'craftroq-forms' ),
			'created'   => __( 'Created', 'craftroq-forms' ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<int, mixed>>
	 */
	protected function get_sortable_columns(): array {
		return array(
			'title'   => array( 'title', false ),
			'created' => array( 'created_at', true ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, string>
	 */
	protected function get_views(): array {
		$base  = admin_url( 'admin.php?page=craftroq-forms' );
		$views = array(
			'all'     => __( 'All', 'craftroq-forms' ),
			'publish' => __( 'Active', 'craftroq-forms' ),
			'draft'   => __( 'Inactive', 'craftroq-forms' ),
			'trash'   => __( 'Trash', 'craftroq-forms' ),
		);
		$links = array();

		foreach ( $views as $view => $label ) {
			$count = $this->plugin->forms()->count( array( 'status' => $this->statuses( $view ) ) );

			if ( 'trash' === $view && 0 === $count ) {
				continue;
			}

			$links[ $view ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( 'all' === $view ? $base : add_query_arg( 'status', $view, $base ) ),
				$this->status() === $view ? ' class="current" aria-current="page"' : '',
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
		if ( 'trash' === $this->status() ) {
			return array(
				'restore' => __( 'Restore', 'craftroq-forms' ),
				'delete'  => __( 'Delete permanently', 'craftroq-forms' ),
			);
		}

		return array(
			'activate'   => __( 'Activate', 'craftroq-forms' ),
			'deactivate' => __( 'Deactivate', 'craftroq-forms' ),
			'trash'      => __( 'Move to Trash', 'craftroq-forms' ),
		);
	}

	/**
	 * Runs a bulk action, then redirects.
	 */
	public function process_bulk_action(): void {
		$action = $this->current_action();

		if ( ! $action || ! array_key_exists(
			$action,
			array_merge(
				$this->get_bulk_actions(),
				array(
					'restore' => 1,
					'delete'  => 1,
				)
			)
		) ) {
			return;
		}

		list( $ids, $back ) = $this->bulk_request( 'bulk-forms', 'form', admin_url( 'admin.php?page=craftroq-forms' ) );

		$forms = $this->plugin->forms();
		$count = 0;

		foreach ( $ids as $id ) {
			if ( ! $forms->find( $id ) ) {
				continue;
			}
			++$count;
			if ( 'delete' === $action ) {
				$forms->delete( $id );
			} else {
				$forms->change_status( $id, $action );
			}
		}

		$notices = array(
			'trash'   => 'forms_trashed',
			'restore' => 'forms_restored',
			'delete'  => 'forms_deleted',
		);

		$this->bulk_done( $back, $notices[ $action ] ?? 'forms_updated', $count, $forms->count( $this->list_args() ), $this->get_items_per_page( 'crforms_forms_per_page', 20 ) );
	}

	/**
	 * Filters of the current view and search, and the order.
	 *
	 * @return array<string, mixed>
	 */
	private function list_args(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- List filters.
		return array(
			'status'  => $this->statuses( $this->status() ),
			'search'  => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '',
			'orderby' => isset( $_REQUEST['orderby'] ) ? sanitize_key( $_REQUEST['orderby'] ) : 'id',
			'order'   => isset( $_REQUEST['order'] ) ? sanitize_key( $_REQUEST['order'] ) : 'desc',
		);
		// phpcs:enable
	}

	/**
	 * {@inheritDoc}
	 */
	public function prepare_items(): void {
		$per_page = $this->get_items_per_page( 'crforms_forms_per_page', 20 );
		$args     = $this->list_args();

		$this->items        = $this->plugin->forms()->query( $args + array( 'per_page' => $per_page, 'paged' => $this->get_pagenum() ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->entry_counts = $this->plugin->entries()->counts_by_form();
		$total              = $this->plugin->forms()->count( $args );

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function no_items(): void {
		if ( 'trash' === $this->status() ) {
			esc_html_e( 'The trash is empty.', 'craftroq-forms' );
			return;
		}

		// A search or the Active/Inactive view can come up empty while forms exist.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- List filter.
		if ( ! empty( $_REQUEST['s'] ) || 'all' !== $this->status() ) {
			esc_html_e( 'No forms found.', 'craftroq-forms' );
			return;
		}

		echo '<strong style="display:block;margin-bottom:12px;font-size:15px;color:#0f172a">' . esc_html__( 'No forms yet', 'craftroq-forms' ) . '</strong>';
		echo '<a class="crf-btn crf-btn--primary" href="' . esc_url( admin_url( 'admin.php?page=craftroq-forms-new' ) ) . '">' . wp_kses( Icons::svg( 'plus', 16 ), Icons::allowed_html() ) . esc_html__( 'Create your first form', 'craftroq-forms' ) . '</a>';
	}

	/**
	 * Checkbox column.
	 *
	 * @param Form $item Form.
	 */
	protected function column_cb( $item ): string {
		return sprintf(
			'<label class="screen-reader-text" for="cb-form-%1$d">%2$s</label><input type="checkbox" id="cb-form-%1$d" name="form[]" value="%1$d"%3$s>',
			$item->id,
			/* translators: %s: form title */
			esc_html( sprintf( __( 'Select %s', 'craftroq-forms' ), $item->title ) ),
			// For the bulk "Delete permanently" confirmation.
			'trash' === $item->status ? ' data-entries="' . esc_attr( (string) $this->all_entries( $item ) ) . '"' : ''
		);
	}

	/**
	 * Title column with row actions.
	 *
	 * @param Form $item Form.
	 */
	protected function column_title( $item ): string {
		$edit = admin_url( 'admin.php?page=craftroq-forms&action=edit&form_id=' . $item->id );

		if ( 'trash' === $item->status ) {
			$actions = array(
				'restore' => sprintf( '<a href="%s">%s</a>', esc_url( Actions::form_action_url( 'restore', $item->id ) ), esc_html__( 'Restore', 'craftroq-forms' ) ),
				'delete'  => sprintf( '<a href="%1$s" class="submitdelete crforms-confirm" data-confirm="%2$s">%3$s</a>', esc_url( Actions::form_action_url( 'delete', $item->id ) ), esc_attr( $this->delete_message( $item ) ), esc_html__( 'Delete permanently', 'craftroq-forms' ) ),
			);

			return $this->title_cell( $item, '<span class="row-title">' . esc_html( $item->title ) . '</span>', $actions );
		}

		$actions = array(
			'edit'      => sprintf( '<a href="%s">%s</a>', esc_url( $edit ), esc_html__( 'Edit', 'craftroq-forms' ) ),
			'entries'   => sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=craftroq-forms-entries&form_id=' . $item->id ) ), esc_html__( 'Entries', 'craftroq-forms' ) ),
			// Keyed "view" as for posts: the key becomes a class, and core floats .preview to the right.
			'view'      => sprintf( '<a href="%s" target="_blank">%s</a>', esc_url( Preview::url( $item->id ) ), esc_html__( 'Preview', 'craftroq-forms' ) ),
			'duplicate' => sprintf( '<a href="%s">%s</a>', esc_url( Actions::form_action_url( 'duplicate', $item->id ) ), esc_html__( 'Duplicate', 'craftroq-forms' ) ),
			'trash'     => sprintf( '<a href="%s" class="submitdelete">%s</a>', esc_url( Actions::form_action_url( 'trash', $item->id ) ), esc_html__( 'Trash', 'craftroq-forms' ) ),
		);

		return $this->title_cell( $item, sprintf( '<a class="row-title" href="%1$s">%2$s</a>', esc_url( $edit ), esc_html( $item->title ) ), $actions );
	}

	/**
	 * Entries of a form, including trashed ones, which are deleted with it.
	 *
	 * @param Form $item Form.
	 */
	private function all_entries( Form $item ): int {
		if ( ! isset( $this->all_entry_counts[ $item->id ] ) ) {
			$this->all_entry_counts[ $item->id ] = $this->plugin->entries()->count(
				array(
					'form_id' => $item->id,
					'status'  => 'any',
				)
			);
		}

		return $this->all_entry_counts[ $item->id ];
	}

	/**
	 * Confirmation shown before a form is deleted permanently.
	 *
	 * @param Form $item Form.
	 */
	private function delete_message( Form $item ): string {
		$entries = $this->all_entries( $item );

		return 0 === $entries
			/* translators: %s: form title */
			? sprintf( __( 'Delete "%s" permanently? This cannot be undone.', 'craftroq-forms' ), $item->title )
			: sprintf(
				/* translators: 1: form title, 2: number of entries */
				_n( 'Delete "%1$s" and its %2$s entry permanently? This cannot be undone.', 'Delete "%1$s" and its %2$s entries permanently? This cannot be undone.', $entries, 'craftroq-forms' ),
				$item->title,
				number_format_i18n( $entries )
			);
	}

	/**
	 * Icon, title and a second line with the form's size and last change, which the row actions replace on hover.
	 *
	 * @param Form                  $item    Form.
	 * @param string                $title   Title markup, escaped.
	 * @param array<string, string> $actions Row actions.
	 */
	private function title_cell( Form $item, string $title, array $actions ): string {
		$layout = array( 'page_break', 'section', 'html' );
		$fields = count( array_filter( $item->fields, fn( array $field ): bool => ! in_array( $field['type'] ?? '', $layout, true ) ) );
		$parts  = array(
			/* translators: %s: number of fields */
			sprintf( _n( '%s field', '%s fields', $fields, 'craftroq-forms' ), number_format_i18n( $fields ) ),
		);

		$updated = (int) strtotime( ( '' !== $item->updated_at ? $item->updated_at : $item->created_at ) . ' UTC' );
		if ( $updated > 0 ) {
			/* translators: %s: human readable time difference */
			$recent = __( 'Updated %s ago', 'craftroq-forms' );
			/* translators: %s: date */
			$older   = __( 'Updated %s', 'craftroq-forms' );
			$parts[] = self::time_ago( $updated, $recent, $older );
		}

		return sprintf(
			'<div class="crf-entry-cell crf-form-cell%1$s"><span class="crf-form-cell__icon" aria-hidden="true">%2$s</span><div class="crf-entry-cell__text">%3$s<div class="crf-entry-cell__sub"><span class="crf-entry-cell__snippet">%4$s</span>%5$s</div></div></div>',
			$item->is_published() ? '' : ' is-inactive',
			Icons::svg( 'forms', 18 ),
			$title,
			esc_html( implode( ' · ', $parts ) ),
			$this->row_actions( $actions )
		);
	}

	/**
	 * Shortcode column.
	 *
	 * @param Form $item Form.
	 */
	protected function column_shortcode( $item ): string {
		return sprintf(
			'<span class="crforms-shortcode"><code>%1$s</code><button type="button" class="crforms-copy" data-copy="%2$s" title="%3$s">%4$s%5$s<span class="screen-reader-text">%3$s</span></button></span>',
			esc_html( $item->shortcode() ),
			esc_attr( $item->shortcode() ),
			esc_attr__( 'Copy shortcode', 'craftroq-forms' ),
			Icons::svg( 'copy', 15, 'crf-copy-idle' ),
			Icons::svg( 'check', 15, 'crf-copy-done' )
		);
	}

	/**
	 * Entries column.
	 *
	 * @param Form $item Form.
	 */
	protected function column_entries( $item ): string {
		$count = $this->entry_counts[ $item->id ] ?? 0;

		return sprintf( '<a class="crf-pill" href="%1$s">%2$s</a>', esc_url( admin_url( 'admin.php?page=craftroq-forms-entries&form_id=' . $item->id ) ), esc_html( number_format_i18n( $count ) ) );
	}

	/**
	 * Status column with a toggle.
	 *
	 * @param Form $item Form.
	 */
	protected function column_status( $item ): string {
		if ( 'trash' === $item->status ) {
			return esc_html__( 'Trash', 'craftroq-forms' );
		}

		$active = $item->is_published();

		return sprintf(
			'<a href="%1$s" class="crf-switch%2$s" role="switch" aria-checked="%3$s" title="%4$s" data-on="%6$s" data-off="%7$s"><span class="crf-switch__track"></span><span class="crf-switch__text">%5$s</span></a>',
			esc_url( Actions::form_action_url( $active ? 'deactivate' : 'activate', $item->id ) ),
			$active ? ' is-on' : '',
			$active ? 'true' : 'false',
			esc_attr( $active ? __( 'Click to deactivate', 'craftroq-forms' ) : __( 'Click to activate', 'craftroq-forms' ) ),
			esc_html( $active ? __( 'Active', 'craftroq-forms' ) : __( 'Inactive', 'craftroq-forms' ) ),
			esc_attr__( 'Active', 'craftroq-forms' ),
			esc_attr__( 'Inactive', 'craftroq-forms' )
		);
	}

	/**
	 * Created column.
	 *
	 * @param Form $item Form.
	 */
	protected function column_created( $item ): string {
		return esc_html( wp_date( (string) get_option( 'date_format' ), (int) strtotime( $item->created_at . ' UTC' ) ) );
	}
}
