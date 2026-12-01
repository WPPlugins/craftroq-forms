<?php
/**
 * Block editor block.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Block;

use CraftRoq\CRForms\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * The "CraftRoq Form" block, rendered on the server with the same renderer as the shortcode.
 */
final class Block {

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Hooks block registration.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Registers the block and its editor script.
	 */
	public function register_block(): void {
		wp_register_script(
			'crforms-block-editor',
			$this->plugin->url( 'assets/js/block.js' ),
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n', 'wp-api-fetch' ),
			CRFORMS_VERSION,
			array( 'in_footer' => true )
		);
		wp_set_script_translations( 'crforms-block-editor', 'craftroq-forms' );

		wp_add_inline_script(
			'crforms-block-editor',
			'window.crformsBlock = ' . wp_json_encode(
				array(
					'newFormUrl' => admin_url( 'admin.php?page=craftroq-forms-new' ),
					'editUrl'    => admin_url( 'admin.php?page=craftroq-forms&action=edit&form_id=' ),
					'canManage'  => current_user_can( crforms_capability() ),
				)
			) . ';',
			'before'
		);

		$this->plugin->renderer()->register_assets();

		register_block_type(
			$this->plugin->path( 'blocks/form' ),
			array(
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	/**
	 * Server render.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public function render( array $attributes ): string {
		$form_id = (int) ( $attributes['formId'] ?? 0 );

		if ( ! $form_id ) {
			return '';
		}

		$html = $this->plugin->renderer()->render(
			$form_id,
			array(
				'title'       => ! empty( $attributes['showTitle'] ),
				'description' => ! empty( $attributes['showDescription'] ),
			)
		);

		return '' !== $html ? '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>' : '';
	}
}
