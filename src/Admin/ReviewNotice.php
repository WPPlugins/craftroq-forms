<?php
/**
 * Asks for a review once the plugin has proved useful.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Admin;

use CraftRoq\CRForms\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * A dismissible notice on the plugin's own screens, shown after the site has
 * had the plugin for a week and received at least ten entries. Each user can
 * dismiss it for good or put it off for a month.
 */
final class ReviewNotice {

	public const INSTALLED_OPTION = 'crforms_installed_at';
	public const USER_META        = 'crforms_review_notice';
	public const REVIEW_URL       = 'https://wordpress.org/support/plugin/craftroq-forms/reviews/#new-post';

	private const MIN_DAYS    = 7;
	private const MIN_ENTRIES = 10;
	private const SNOOZE_DAYS = 30;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Hooks the notice and its buttons.
	 */
	public function register(): void {
		add_action( 'admin_post_crforms_review_notice', array( $this, 'handle' ) );
	}

	/**
	 * Prints the notice when it is due. Called by Admin on the plugin's screens.
	 */
	public function maybe_print(): void {
		if ( ! $this->is_due() ) {
			return;
		}

		$message = sprintf(
			'<p><strong>%1$s</strong></p><p>%2$s</p><p class="crforms-review-notice__actions"><a class="button button-primary" href="%3$s" target="_blank" rel="noopener">%4$s</a> <a class="button" href="%5$s">%6$s</a> <a href="%7$s">%8$s</a></p>',
			esc_html__( 'Is CraftRoq Forms working well for you?', 'craftroq-forms' ),
			esc_html(
				sprintf(
					/* translators: %s: number of entries */
					_n(
						'Your forms have collected %s entry so far. If the plugin has saved you time, a short review on WordPress.org helps other site owners find it.',
						'Your forms have collected %s entries so far. If the plugin has saved you time, a short review on WordPress.org helps other site owners find it.',
						$this->entry_count(),
						'craftroq-forms'
					),
					number_format_i18n( $this->entry_count() )
				)
			),
			esc_url( self::action_url( 'review' ) ),
			esc_html__( 'Leave a review', 'craftroq-forms' ),
			esc_url( self::action_url( 'later' ) ),
			esc_html__( 'Maybe later', 'craftroq-forms' ),
			esc_url( self::action_url( 'done' ) ),
			esc_html__( 'I already did', 'craftroq-forms' )
		);

		wp_admin_notice(
			$message,
			array(
				'type'               => 'info',
				'paragraph_wrap'     => false,
				'additional_classes' => array( 'crforms-review-notice' ),
			)
		);
	}

	/**
	 * Records the user's choice, then returns them or opens the review form.
	 */
	public function handle(): void {
		if ( ! current_user_can( crforms_capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'craftroq-forms' ), 403 );
		}

		check_admin_referer( 'crforms_review_notice' );

		$choice  = isset( $_GET['choice'] ) ? sanitize_key( $_GET['choice'] ) : '';
		$user_id = get_current_user_id();

		if ( 'later' === $choice ) {
			update_user_meta( $user_id, self::USER_META, (string) ( time() + self::SNOOZE_DAYS * DAY_IN_SECONDS ) );
		} else {
			update_user_meta( $user_id, self::USER_META, 'done' );
		}

		if ( 'review' === $choice ) {
			wp_redirect( self::REVIEW_URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Fixed WordPress.org URL.
			exit;
		}

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=craftroq-forms' ) );
		exit;
	}

	/**
	 * Whether the current user should see the notice now.
	 */
	private function is_due(): bool {
		if ( ! current_user_can( crforms_capability() ) ) {
			return false;
		}

		$installed = (int) get_option( self::INSTALLED_OPTION, 0 );

		// Sites that had the plugin before this notice existed start counting now.
		if ( 0 === $installed ) {
			add_option( self::INSTALLED_OPTION, time(), '', false );
			return false;
		}

		if ( time() - $installed < self::MIN_DAYS * DAY_IN_SECONDS ) {
			return false;
		}

		$state = (string) get_user_meta( get_current_user_id(), self::USER_META, true );

		if ( 'done' === $state || ( ctype_digit( $state ) && time() < (int) $state ) ) {
			return false;
		}

		/**
		 * Filters whether the review request may be shown. Return false to never show it.
		 *
		 * @param bool $show Default true.
		 */
		if ( ! apply_filters( 'crforms_show_review_notice', true ) ) {
			return false;
		}

		return $this->entry_count() >= self::MIN_ENTRIES;
	}

	/**
	 * Entries outside the trash, counted once per request.
	 */
	private function entry_count(): int {
		static $count = null;

		if ( null === $count ) {
			$count = $this->plugin->entries()->count();
		}

		return $count;
	}

	/**
	 * URL of one of the notice's buttons.
	 *
	 * @param string $choice review, later or done.
	 */
	private static function action_url( string $choice ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'crforms_review_notice',
					'choice' => $choice,
				),
				admin_url( 'admin-post.php' )
			),
			'crforms_review_notice'
		);
	}
}
