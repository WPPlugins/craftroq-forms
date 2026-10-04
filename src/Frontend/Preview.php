<?php
/**
 * Form preview for site managers.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Frontend;

use CraftRoq\CRForms\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Shows a form on its own page at /?crforms_preview=ID, including inactive forms.
 */
final class Preview {

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Hooks the preview page.
	 */
	public function register(): void {
		// After the no-JavaScript submission handler, which runs at the default priority.
		add_action( 'template_redirect', array( $this, 'maybe_render' ), 20 );
	}

	/**
	 * Preview URL of a form.
	 *
	 * @param int $form_id Form ID.
	 */
	public static function url( int $form_id ): string {
		return add_query_arg( 'crforms_preview', $form_id, home_url( '/' ) );
	}

	/**
	 * Prints the preview page when requested.
	 */
	public function maybe_render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page for managers.
		$form_id = isset( $_GET['crforms_preview'] ) ? absint( $_GET['crforms_preview'] ) : 0;

		if ( ! $form_id || ! current_user_can( crforms_capability() ) ) {
			return;
		}

		$form = $this->plugin->forms()->find( $form_id );
		if ( ! $form ) {
			return;
		}

		$markup = $this->plugin->renderer()->render(
			$form_id,
			array(
				'title'       => true,
				'description' => true,
			)
		);

		wp_enqueue_style( 'crforms-preview', $this->plugin->url( 'assets/css/preview.css' ), array(), CRFORMS_VERSION );

		nocache_headers();
		status_header( 200 );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
		<?php wp_head(); ?>
</head>
<body <?php body_class( 'crforms-preview' ); ?>>
<div class="crforms-preview-bar">
	<span>
		<?php
		/* translators: %s: form title */
		echo esc_html( sprintf( __( 'Preview: %s', 'craftroq-forms' ), $form->title ) );
		if ( ! $form->is_published() ) {
			echo ' — ' . esc_html__( 'inactive, only you can see it', 'craftroq-forms' );
		}
		?>
	</span>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=craftroq-forms&action=edit&form_id=' . $form_id ) ); ?>"><?php esc_html_e( 'Edit form', 'craftroq-forms' ); ?></a>
</div>
<main class="crforms-preview-main">
		<?php echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer. ?>
</main>
		<?php wp_footer(); ?>
</body>
</html>
		<?php
		exit;
	}
}
