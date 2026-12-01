<?php
/**
 * Entries at a glance on the WordPress dashboard.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Admin;

use CraftRoq\CRForms\Entries\Entry;
use CraftRoq\CRForms\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * The "CraftRoq Forms" dashboard widget: entries in the last seven days,
 * unread entries, the busiest forms of the week and the latest entries.
 */
final class DashboardWidget {

	public const ID = 'crforms_dashboard';

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Hooks the widget.
	 */
	public function register(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'add' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Adds the widget for users who can manage forms.
	 */
	public function add(): void {
		/**
		 * Filters whether the dashboard widget is added.
		 *
		 * @param bool $show Default true.
		 */
		if ( ! current_user_can( crforms_capability() ) || ! apply_filters( 'crforms_dashboard_widget', true ) ) {
			return;
		}

		wp_add_dashboard_widget( self::ID, __( 'CraftRoq Forms', 'craftroq-forms' ), array( $this, 'render' ) );
	}

	/**
	 * Styles for the widget, on the dashboard only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( string $hook ): void {
		if ( 'index.php' === $hook && current_user_can( crforms_capability() ) ) {
			wp_enqueue_style( 'crforms-dashboard', $this->plugin->url( 'assets/css/dashboard.css' ), array(), CRFORMS_VERSION );
		}
	}

	/**
	 * Prints the widget.
	 */
	public function render(): void {
		$entries  = $this->plugin->entries();
		$forms    = $this->plugin->forms();
		$week_ago = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );
		$week     = $entries->count( array( 'after' => $week_ago ) );
		$unread   = $entries->unread_count();
		$list_url = admin_url( 'admin.php?page=craftroq-forms-entries' );

		if ( 0 === $forms->count( array( 'status' => array( 'publish', 'draft' ) ) ) ) {
			printf(
				'<p>%1$s</p><p><a class="button button-primary" href="%2$s">%3$s</a></p>',
				esc_html__( 'You have not built a form yet. Start from a template, such as a contact or order form, and add it to a page with the CraftRoq Form block.', 'craftroq-forms' ),
				esc_url( admin_url( 'admin.php?page=craftroq-forms-new' ) ),
				esc_html__( 'Create your first form', 'craftroq-forms' )
			);
			return;
		}

		echo '<div class="crforms-dash__stats">';
		printf(
			'<a class="crforms-dash__stat" href="%1$s"><span class="crforms-dash__num">%2$s</span><span class="crforms-dash__label">%3$s</span></a>',
			esc_url( $list_url ),
			esc_html( number_format_i18n( $week ) ),
			esc_html__( 'Entries in the last 7 days', 'craftroq-forms' )
		);
		printf(
			'<a class="crforms-dash__stat%1$s" href="%2$s"><span class="crforms-dash__num">%3$s</span><span class="crforms-dash__label">%4$s</span></a>',
			$unread > 0 ? ' is-unread' : '',
			esc_url( add_query_arg( 'status', 'unread', $list_url ) ),
			esc_html( number_format_i18n( $unread ) ),
			esc_html__( 'Unread', 'craftroq-forms' )
		);
		echo '</div>';

		$busiest = $entries->counts_by_form( $week_ago );
		arsort( $busiest );
		$busiest = array_slice( $busiest, 0, 5, true );

		if ( array() !== $busiest ) {
			printf( '<h3 class="crforms-dash__heading">%s</h3><ul class="crforms-dash__forms">', esc_html__( 'This week by form', 'craftroq-forms' ) );
			foreach ( $busiest as $form_id => $count ) {
				$form = $forms->find( (int) $form_id );
				printf(
					'<li><a href="%1$s">%2$s</a><span class="crforms-dash__count">%3$s</span></li>',
					esc_url( add_query_arg( 'form_id', (int) $form_id, $list_url ) ),
					esc_html( $form ? $form->title : __( '(deleted form)', 'craftroq-forms' ) ),
					esc_html( number_format_i18n( $count ) )
				);
			}
			echo '</ul>';
		}

		$latest = $entries->query( array( 'per_page' => 5 ) );

		if ( array() === $latest ) {
			printf( '<p class="crforms-dash__empty">%s</p>', esc_html__( 'No entries yet. They will appear here as soon as someone sends a form.', 'craftroq-forms' ) );
		} else {
			printf( '<h3 class="crforms-dash__heading">%s</h3><ul class="crforms-dash__latest">', esc_html__( 'Latest entries', 'craftroq-forms' ) );
			foreach ( $latest as $entry ) {
				$form = $forms->find( $entry->form_id );
				printf(
					'<li class="%1$s"><a href="%2$s">%3$s</a> <span class="crforms-dash__meta">%4$s</span></li>',
					'unread' === $entry->status ? 'is-unread' : '',
					esc_url( $entry->admin_url() ),
					esc_html( $this->title( $entry ) ),
					esc_html(
						sprintf(
							/* translators: 1: form title, 2: time ago, e.g. "5 mins" */
							__( '%1$s, %2$s ago', 'craftroq-forms' ),
							$form ? $form->title : __( '(deleted form)', 'craftroq-forms' ),
							human_time_diff( $entry->timestamp() )
						)
					)
				);
			}
			echo '</ul>';
		}

		printf(
			'<p class="crforms-dash__footer"><a href="%1$s">%2$s</a> | <a href="%3$s">%4$s</a></p>',
			esc_url( $list_url ),
			esc_html__( 'All entries', 'craftroq-forms' ),
			esc_url( admin_url( 'admin.php?page=craftroq-forms' ) ),
			esc_html__( 'All forms', 'craftroq-forms' )
		);
	}

	/**
	 * A short name for an entry: the sender's name or email, else its number.
	 *
	 * @param Entry $entry Entry.
	 */
	private function title( Entry $entry ): string {
		$fallback = '';

		foreach ( $entry->data as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$type = (string) ( $item['type'] ?? '' );
			if ( 'name' !== $type && 'email' !== $type ) {
				continue;
			}

			$text = trim( $this->plugin->smart_tags()->format( $item, null, false ) );
			if ( '' === $text ) {
				continue;
			}
			if ( 'name' === $type ) {
				return wp_trim_words( $text, 6 );
			}
			$fallback = '' === $fallback ? $text : $fallback;
		}

		/* translators: %d: entry ID */
		return '' !== $fallback ? $fallback : sprintf( __( 'Entry #%d', 'craftroq-forms' ), $entry->id );
	}
}
