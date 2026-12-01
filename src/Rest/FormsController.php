<?php
/**
 * REST endpoints used by the form builder.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Rest;

use CraftRoq\CRForms\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * craftroq-forms/v1/forms: list, read, create and save forms.
 */
final class FormsController {

	public const NAMESPACE = 'craftroq-forms/v1';

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Registers the routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/forms',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'can_list' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/forms/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
	}

	/**
	 * Permission check.
	 */
	public function can_manage(): bool {
		return current_user_can( crforms_capability() );
	}

	/**
	 * Permission check for the list: anyone who can edit posts may pick a form
	 * in the block. The list holds only ID, title and status.
	 */
	public function can_list(): bool {
		return current_user_can( 'edit_posts' ) || $this->can_manage();
	}

	/**
	 * Lists forms (ID, title and status only) for pickers such as the block.
	 */
	public function index(): \WP_REST_Response {
		$forms = $this->plugin->forms()->query( array( 'status' => array( 'publish', 'draft' ) ) );

		return rest_ensure_response(
			array_map(
				fn( $form ) => array(
					'id'     => $form->id,
					'title'  => $form->title,
					'status' => $form->status,
				),
				$forms
			)
		);
	}

	/**
	 * One form.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function show( \WP_REST_Request $request ) {
		$form = $this->plugin->forms()->find( (int) $request['id'] );

		return $form ? rest_ensure_response( $form->to_array() ) : $this->not_found();
	}

	/**
	 * Creates a form, optionally from a template.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$template = $this->plugin->templates()->get( (string) ( $request['template'] ?? 'blank' ) ) ?? array();
		$title    = $request['title'] ?? ( $template['title'] ?? '' );
		$fields   = $request['fields'] ?? ( $template['fields'] ?? array() );
		$settings = $request['settings'] ?? ( $template['settings'] ?? array() );

		$id = $this->save( 0, $title, $fields, $settings, 'publish' );

		if ( ! $id ) {
			return new \WP_Error( 'crforms_save_failed', __( 'The form could not be saved.', 'craftroq-forms' ), array( 'status' => 500 ) );
		}

		$response = rest_ensure_response( $this->plugin->forms()->find( $id )?->to_array() );
		$response->set_status( 201 );

		return $response;
	}

	/**
	 * Saves the builder.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$form = $this->plugin->forms()->find( (int) $request['id'] );

		if ( ! $form ) {
			return $this->not_found();
		}

		// Another tab or admin saved since this builder loaded the form: refuse
		// unless the builder chose to overwrite.
		$loaded = $request['updated_at'];
		if ( is_string( $loaded ) && '' !== $loaded && empty( $request['force'] ) && $loaded !== $form->updated_at ) {
			return new \WP_Error(
				'crforms_conflict',
				__( 'This form was changed somewhere else since you opened it.', 'craftroq-forms' ),
				array(
					'status'     => 409,
					'updated_at' => $form->updated_at,
				)
			);
		}

		$status = in_array( $request['status'], array( 'publish', 'draft' ), true ) ? (string) $request['status'] : ( 'trash' === $form->status ? 'draft' : $form->status );

		// Settings sent are merged over the stored ones, so a partial update (PATCH) keeps the rest.
		$settings = is_array( $request['settings'] ) ? array_merge( $form->settings, $request['settings'] ) : $form->settings;

		$saved = $this->save(
			$form->id,
			$request['title'] ?? $form->title,
			$request['fields'] ?? $form->fields,
			$settings,
			$status
		);

		if ( ! $saved ) {
			return new \WP_Error( 'crforms_save_failed', __( 'The form could not be saved.', 'craftroq-forms' ), array( 'status' => 500 ) );
		}

		return rest_ensure_response( $this->plugin->forms()->find( $form->id )?->to_array() );
	}

	/**
	 * Cleans and stores a form.
	 *
	 * @param int    $id       Form ID, 0 to create.
	 * @param mixed  $title    Raw title.
	 * @param mixed  $fields   Raw fields.
	 * @param mixed  $settings Raw settings.
	 * @param string $status   Status.
	 * @return int Form ID, or 0 when it could not be stored.
	 */
	public function save( int $id, mixed $title, mixed $fields, mixed $settings, string $status ): int {
		$sanitizer = $this->plugin->sanitizer();
		$fields    = $sanitizer->fields( $fields );
		$max_id    = (int) max( array_merge( array( 0 ), array_column( $fields, 'id' ) ) );
		$settings  = $sanitizer->settings( $settings, $max_id );
		$title     = $sanitizer->title( $title );

		if ( 0 === $id ) {
			return $this->plugin->forms()->create( $title, $fields, $settings, $status );
		}

		$existing = $this->plugin->forms()->find( $id );

		// Options an add-on stored are not in the schema while it is switched off,
		// so the cleaning above dropped them. Keep the stored ones (they were
		// cleaned when they were saved), so they work again when it returns.
		if ( $existing ) {
			$settings += $existing->settings;

			foreach ( $fields as $index => $field ) {
				$stored = $existing->field( (int) $field['id'] );

				if ( $stored && ( $stored['type'] ?? '' ) === $field['type'] ) {
					$fields[ $index ] = $field + $stored;
				}
			}
		}

		$updated = $this->plugin->forms()->update(
			$id,
			array(
				'title'    => $title,
				'status'   => $status,
				'fields'   => $fields,
				'settings' => $settings,
			)
		);

		return $updated ? $id : 0;
	}

	/**
	 * Not found error.
	 */
	private function not_found(): \WP_Error {
		return new \WP_Error( 'crforms_not_found', __( 'Form not found.', 'craftroq-forms' ), array( 'status' => 404 ) );
	}
}
