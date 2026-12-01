<?php
/**
 * Admin form handlers.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Admin;

use CraftRoq\CRForms\Plugin;
use CraftRoq\CRForms\Rest\FormsController;

defined( 'ABSPATH' ) || exit;

/**
 * admin-post.php handlers: creating, duplicating and trashing forms, entry
 * actions and notes, settings, CSV export and form import/export.
 */
final class Actions {

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Hooks the handlers.
	 */
	public function register(): void {
		$actions = array(
			'crforms_create_form'    => 'create_form',
			'crforms_form_action'    => 'form_action',
			'crforms_entry_action'   => 'entry_action',
			'crforms_add_note'       => 'add_note',
			'crforms_delete_note'    => 'delete_note',
			'crforms_save_settings'  => 'save_settings',
			'crforms_export_entries' => 'export_entries',
			'crforms_export_forms'   => 'export_forms',
			'crforms_import_forms'   => 'import_forms',
		);

		foreach ( $actions as $action => $method ) {
			add_action( 'admin_post_' . $action, array( $this, $method ) );
		}
	}

	/**
	 * URL that runs an action on one form.
	 *
	 * @param string $action  duplicate, trash, restore, delete, activate or deactivate.
	 * @param int    $form_id Form ID.
	 */
	public static function form_action_url( string $action, int $form_id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'crforms_form_action',
					'do'      => $action,
					'form_id' => $form_id,
				),
				admin_url( 'admin-post.php' )
			),
			'crforms_form_' . $action . '_' . $form_id
		);
	}

	/**
	 * URL that runs an action on one entry.
	 *
	 * @param string $action   star, unstar, read, unread, trash, restore or delete.
	 * @param int    $entry_id Entry ID.
	 * @param string $back     Where to return to.
	 */
	public static function entry_action_url( string $action, int $entry_id, string $back = '' ): string {
		return wp_nonce_url(
			add_query_arg(
				array_filter(
					array(
						'action'   => 'crforms_entry_action',
						'do'       => $action,
						'entry_id' => $entry_id,
						'back'     => '' !== $back ? rawurlencode( $back ) : null,
					)
				),
				admin_url( 'admin-post.php' )
			),
			'crforms_entry_' . $action . '_' . $entry_id
		);
	}

	/**
	 * Stops unless the current user may manage forms.
	 */
	private function authorize(): void {
		if ( ! current_user_can( crforms_capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'craftroq-forms' ), 403 );
		}
	}

	/**
	 * Redirects to an admin page with a notice.
	 *
	 * @param string               $url    URL.
	 * @param string               $notice Notice key.
	 * @param array<string, mixed> $args   Extra query args.
	 */
	private function back( string $url, string $notice = '', array $args = array() ): void {
		if ( '' !== $notice ) {
			$args['crforms_notice'] = $notice;
		}

		wp_safe_redirect( add_query_arg( $args, $url ) );
		exit;
	}

	/**
	 * Creates a form from a template and opens the builder.
	 */
	public function create_form(): void {
		$this->authorize();
		check_admin_referer( 'crforms_create_form' );

		$template = $this->plugin->templates()->get( isset( $_POST['template'] ) ? sanitize_key( $_POST['template'] ) : 'blank' );
		$title    = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';

		if ( null === $template || ! empty( $template['locked'] ) ) {
			$template = $this->plugin->templates()->get( 'blank' );
		}

		$id = ( new FormsController( $this->plugin ) )->save(
			0,
			'' !== $title ? $title : ( $template['title'] ?? '' ),
			$template['fields'] ?? array(),
			$template['settings'] ?? array(),
			'publish'
		);

		if ( ! $id ) {
			wp_die( esc_html__( 'The form could not be created.', 'craftroq-forms' ) );
		}

		$this->back( admin_url( 'admin.php?page=craftroq-forms&action=edit&form_id=' . $id ) );
	}

	/**
	 * Duplicates, trashes, restores, deletes, activates or deactivates a form.
	 */
	public function form_action(): void {
		$this->authorize();

		$action  = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
		$form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;

		check_admin_referer( 'crforms_form_' . $action . '_' . $form_id );

		$forms = $this->plugin->forms();
		$list  = admin_url( 'admin.php?page=craftroq-forms' );

		if ( ! $forms->find( $form_id ) ) {
			$this->back( $list );
		}

		switch ( $action ) {
			case 'duplicate':
				$forms->duplicate( $form_id );
				$this->back( $list, 'form_duplicated' );
				break;

			case 'trash':
				$forms->update( $form_id, array( 'status' => 'trash' ) );
				$this->back( $list, 'form_trashed' );
				break;

			case 'restore':
				$forms->update( $form_id, array( 'status' => 'draft' ) );
				$this->back( add_query_arg( 'status', 'trash', $list ), 'form_restored' );
				break;

			case 'delete':
				$forms->delete( $form_id );
				$this->back( add_query_arg( 'status', 'trash', $list ), 'form_deleted' );
				break;

			case 'activate':
			case 'deactivate':
				$forms->update( $form_id, array( 'status' => 'activate' === $action ? 'publish' : 'draft' ) );
				$this->back( $list, 'forms_updated', array( 'crforms_count' => 1 ) );
				break;
		}

		$this->back( $list );
	}

	/**
	 * Stars, marks, trashes, restores or deletes one entry.
	 */
	public function entry_action(): void {
		$this->authorize();

		$action   = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
		$entry_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0;

		check_admin_referer( 'crforms_entry_' . $action . '_' . $entry_id );

		$entries = $this->plugin->entries();
		$entry   = $entries->find( $entry_id );
		$back    = isset( $_GET['back'] ) ? esc_url_raw( wp_unslash( $_GET['back'] ) ) : '';
		$list    = admin_url( 'admin.php?page=craftroq-forms-entries' . ( $entry ? '&form_id=' . $entry->form_id : '' ) );
		$back    = '' !== $back ? $back : $list;

		if ( ! $entry ) {
			$this->back( $list );
		}

		switch ( $action ) {
			case 'star':
			case 'unstar':
				$entries->set_starred( array( $entry_id ), 'star' === $action );
				break;

			case 'read':
			case 'unread':
				$entries->set_status( array( $entry_id ), $action );
				$back = 'unread' === $action ? $list : $back;
				break;

			case 'trash':
				$entries->set_status( array( $entry_id ), 'trash' );
				$this->back( $list, 'entry_trashed' );
				break;

			case 'restore':
				$entries->restore( array( $entry_id ) );
				break;

			case 'delete':
				$entries->delete( array( $entry_id ) );
				$this->back( add_query_arg( 'status', 'trash', $list ), 'entries_deleted', array( 'crforms_count' => 1 ) );
				break;
		}

		$this->back( $back );
	}

	/**
	 * URL that deletes one note of an entry.
	 *
	 * @param int $entry_id Entry ID.
	 * @param int $note_id  Note ID.
	 */
	public static function delete_note_url( int $entry_id, int $note_id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'crforms_delete_note',
					'entry_id' => $entry_id,
					'note_id'  => $note_id,
				),
				admin_url( 'admin-post.php' )
			),
			'crforms_delete_note_' . $note_id
		);
	}

	/**
	 * Adds a private note to an entry.
	 */
	public function add_note(): void {
		$this->authorize();

		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		check_admin_referer( 'crforms_add_note_' . $entry_id );

		$entry = $this->plugin->entries()->find( $entry_id );
		if ( ! $entry ) {
			$this->back( admin_url( 'admin.php?page=craftroq-forms-entries' ) );
		}

		$text = isset( $_POST['note'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) ) : '';

		if ( '' !== $text ) {
			$this->plugin->entries()->add_note( $entry_id, mb_substr( $text, 0, 5000 ), get_current_user_id() );
		}

		wp_safe_redirect( $entry->admin_url() . '#crforms-notes' );
		exit;
	}

	/**
	 * Deletes a note of an entry.
	 */
	public function delete_note(): void {
		$this->authorize();

		$entry_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0;
		$note_id  = isset( $_GET['note_id'] ) ? absint( $_GET['note_id'] ) : 0;
		check_admin_referer( 'crforms_delete_note_' . $note_id );

		$entry = $this->plugin->entries()->find( $entry_id );
		if ( ! $entry ) {
			$this->back( admin_url( 'admin.php?page=craftroq-forms-entries' ) );
		}

		$this->plugin->entries()->delete_note( $entry_id, $note_id );

		wp_safe_redirect( $entry->admin_url() . '#crforms-notes' );
		exit;
	}

	/**
	 * Saves one settings tab.
	 */
	public function save_settings(): void {
		$this->authorize();
		check_admin_referer( 'crforms_save_settings' );

		$tab = isset( $_POST['tab'] ) ? sanitize_key( $_POST['tab'] ) : 'general';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is cleaned by Settings::save_tab() according to its field type.
		$input = isset( $_POST['crforms_settings'] ) && is_array( $_POST['crforms_settings'] ) ? wp_unslash( $_POST['crforms_settings'] ) : array();

		$clear = isset( $_POST['crforms_clear'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['crforms_clear'] ) ) : array();

		$this->plugin->settings()->save_tab( $tab, $input, $clear );

		/**
		 * Fires after a settings tab is saved.
		 *
		 * @param string $tab Tab key.
		 */
		do_action( 'crforms_settings_saved', $tab );

		$this->back( admin_url( 'admin.php?page=craftroq-forms-settings&tab=' . $tab ), 'settings_saved' );
	}

	/**
	 * Streams the entries of a form as CSV.
	 */
	public function export_entries(): void {
		$this->authorize();
		check_admin_referer( 'crforms_export_entries' );

		$form_id = isset( $_REQUEST['form_id'] ) ? absint( $_REQUEST['form_id'] ) : 0;
		$form    = $this->plugin->forms()->find( $form_id );

		if ( ! $form ) {
			wp_die( esc_html__( 'Please choose a form to export.', 'craftroq-forms' ) );
		}

		$status = isset( $_REQUEST['status'] ) ? sanitize_key( $_REQUEST['status'] ) : '';
		( new Csv( $this->plugin ) )->stream(
			$form,
			array(
				'status'  => in_array( $status, array( 'unread', 'read', 'trash' ), true ) ? $status : '',
				'starred' => 'starred' === $status,
				'search'  => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '',
			)
		);
		exit;
	}

	/**
	 * Downloads forms as JSON.
	 */
	public function export_forms(): void {
		$this->authorize();
		check_admin_referer( 'crforms_export_forms' );

		$ids   = isset( $_POST['form_ids'] ) ? array_map( 'absint', (array) $_POST['form_ids'] ) : array();
		$forms = array();

		foreach ( $ids as $id ) {
			$form = $this->plugin->forms()->find( $id );
			if ( $form ) {
				$data = $form->to_array();
				unset( $data['id'], $data['created_at'], $data['updated_at'] );
				$forms[] = $data;
			}
		}

		if ( array() === $forms ) {
			$this->back( admin_url( 'admin.php?page=craftroq-forms-tools' ), 'nothing_selected' );
		}

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=craftroq-forms-export-' . gmdate( 'Y-m-d' ) . '.json' );

		echo wp_json_encode(
			array(
				'plugin'  => 'craftroq-forms',
				'version' => CRFORMS_VERSION,
				'forms'   => $forms,
			),
			JSON_PRETTY_PRINT
		);
		exit;
	}

	/**
	 * Imports forms from a JSON export.
	 */
	public function import_forms(): void {
		$this->authorize();
		check_admin_referer( 'crforms_import_forms' );

		$tools = admin_url( 'admin.php?page=craftroq-forms-tools' );
		$file  = isset( $_FILES['import_file']['tmp_name'] ) ? sanitize_text_field( (string) $_FILES['import_file']['tmp_name'] ) : '';

		if ( '' === $file || ! is_uploaded_file( $file ) ) {
			$this->back( $tools, 'import_failed' );
		}

		$json = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading an uploaded file.

		if ( ! is_array( $json ) || ( $json['plugin'] ?? '' ) !== 'craftroq-forms' || ! is_array( $json['forms'] ?? null ) ) {
			$this->back( $tools, 'import_failed' );
		}

		$controller = new FormsController( $this->plugin );
		$count      = 0;

		foreach ( $json['forms'] as $form ) {
			if ( ! is_array( $form ) ) {
				continue;
			}

			$status = in_array( $form['status'] ?? '', array( 'publish', 'draft' ), true ) ? $form['status'] : 'draft';

			if ( $controller->save( 0, $form['title'] ?? '', $form['fields'] ?? array(), $form['settings'] ?? array(), $status ) ) {
				++$count;
			}
		}

		$this->back( admin_url( 'admin.php?page=craftroq-forms' ), 'imported', array( 'crforms_count' => $count ) );
	}
}
