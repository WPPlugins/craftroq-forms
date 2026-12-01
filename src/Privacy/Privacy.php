<?php
/**
 * Personal data export and erasure.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Privacy;

use CraftRoq\CRForms\Entries\Entry;
use CraftRoq\CRForms\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Connects entries to Tools › Export/Erase Personal Data. An entry belongs to
 * a person when one of its email fields holds their address, or when they
 * submitted it while logged in.
 */
final class Privacy {

	private const PER_PAGE = 50;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Hooks the exporter, the eraser and the policy text.
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
		add_action( 'admin_init', array( $this, 'policy_text' ) );
	}

	/**
	 * Registers the exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public function add_exporter( array $exporters ): array {
		$exporters['craftroq-forms'] = array(
			'exporter_friendly_name' => __( 'CraftRoq Forms entries', 'craftroq-forms' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Registers the eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public function add_eraser( array $erasers ): array {
		$erasers['craftroq-forms'] = array(
			'eraser_friendly_name' => __( 'CraftRoq Forms entries', 'craftroq-forms' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Exports a person's entries.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array<int, mixed>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array {
		$batch  = $this->batch( $email, $page );
		$export = array();
		$tags   = $this->plugin->smart_tags();

		foreach ( $batch['entries'] as $entry ) {
			$form = $this->plugin->forms()->find( $entry->form_id );
			$data = array(
				array(
					'name'  => __( 'Form', 'craftroq-forms' ),
					'value' => $form ? $form->title : '#' . $entry->form_id,
				),
				array(
					'name'  => __( 'Submitted', 'craftroq-forms' ),
					'value' => $entry->date(),
				),
			);

			foreach ( $entry->data as $field_id => $item ) {
				$data[] = array(
					'name'  => (string) ( $item['label'] ?? '' ),
					'value' => $tags->format( (array) $item, $form?->field( (int) $field_id ), false ),
				);
			}

			if ( '' !== $entry->ip ) {
				$data[] = array(
					'name'  => __( 'IP address', 'craftroq-forms' ),
					'value' => $entry->ip,
				);
			}

			$export[] = array(
				'group_id'    => 'craftroq-forms',
				'group_label' => __( 'Form entries', 'craftroq-forms' ),
				'item_id'     => 'crforms-entry-' . $entry->id,
				'data'        => $data,
			);
		}

		return array(
			'data' => $export,
			'done' => $batch['done'],
		);
	}

	/**
	 * Deletes a person's entries.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1. Unused: all matches are collected first, then deleted in one go.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( string $email, int $page = 1 ): array {
		$ids = array();

		// Collect before deleting, so deletions do not shift the pages being read.
		for ( $current = 1; ; $current++ ) {
			$batch = $this->batch( $email, $current );
			$ids   = array_merge( $ids, array_map( fn( Entry $entry ) => $entry->id, $batch['entries'] ) );

			if ( $batch['done'] ) {
				break;
			}
		}

		if ( array() !== $ids ) {
			$this->plugin->entries()->delete( $ids );
		}

		return array(
			'items_removed'  => array() !== $ids,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Suggests privacy policy text.
	 */
	public function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content(
			'CraftRoq Forms',
			'<p>' . esc_html__( 'When you submit a form on this site, we store the information you enter, the page you submitted it from and the time. Depending on our settings we also store your IP address and browser details to help prevent spam. Entries are kept until we delete them or, if set, for a limited number of days.', 'craftroq-forms' ) . '</p>'
			. '<p>' . esc_html__( 'If you save a form to finish later, we keep your answers for up to 30 days, or until you send the form, so that you can come back to it with your private link. If you ask us to email you the link, we keep your email address with the saved answers.', 'craftroq-forms' ) . '</p>'
		);
	}

	/**
	 * A page of a person's entries.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array{entries: Entry[], done: bool}
	 */
	private function batch( string $email, int $page ): array {
		$email = strtolower( trim( $email ) );

		if ( ! is_email( $email ) ) {
			return array(
				'entries' => array(),
				'done'    => true,
			);
		}

		$user       = get_user_by( 'email', $email );
		$candidates = $this->plugin->entries()->query(
			array(
				'search'     => $email,
				'or_user_id' => $user ? $user->ID : 0,
				'status'     => 'any',
				'per_page'   => self::PER_PAGE,
				'paged'      => $page,
				'order'      => 'ASC',
			)
		);

		$entries = array_filter(
			$candidates,
			function ( Entry $entry ) use ( $email, $user ) {
				if ( $user && $entry->user_id === $user->ID ) {
					return true;
				}
				foreach ( $entry->data as $item ) {
					if ( 'email' === ( $item['type'] ?? '' ) && is_string( $item['value'] ?? null ) && strtolower( $item['value'] ) === $email ) {
						return true;
					}
				}
				return false;
			}
		);

		return array(
			'entries' => array_values( $entries ),
			'done'    => count( $candidates ) < self::PER_PAGE,
		);
	}
}
