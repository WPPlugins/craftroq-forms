<?php
/**
 * CSV export of entries.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Admin;

use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Streams a form's entries as a spreadsheet-safe CSV file.
 */
final class Csv {

	private const BATCH = 500;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Sends the CSV to the browser.
	 *
	 * @param Form                 $form    Form.
	 * @param array<string, mixed> $filters status, starred, search.
	 */
	public function stream( Form $form, array $filters ): void {
		$columns = array();
		foreach ( $form->fields as $field ) {
			$type = $this->plugin->fields()->for_field( $field );
			if ( null === $type || $type->is_input() ) {
				$columns[ (int) $field['id'] ] = (string) ( $field['label'] ?? '' );
			}
		}

		$filename = sanitize_file_name( $form->title . '-entries-' . gmdate( 'Y-m-d' ) ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming to the response.

		if ( false === $out ) {
			return;
		}

		// Byte order mark so Excel reads the file as UTF-8.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

		fputcsv( $out, array_map( array( $this, 'cell' ), array_merge( array( __( 'Entry ID', 'craftroq-forms' ), __( 'Date', 'craftroq-forms' ) ), array_values( $columns ), array( __( 'Status', 'craftroq-forms' ), __( 'Starred', 'craftroq-forms' ), __( 'User ID', 'craftroq-forms' ), __( 'IP address', 'craftroq-forms' ), __( 'Page URL', 'craftroq-forms' ) ) ) ), ',', '"', '\\' );

		$tags = $this->plugin->smart_tags();

		for ( $page = 1; ; $page++ ) {
			$entries = $this->plugin->entries()->query(
				array_merge(
					$filters,
					array(
						'form_id'  => $form->id,
						'per_page' => self::BATCH,
						'paged'    => $page,
						'order'    => 'ASC',
					)
				)
			);

			foreach ( $entries as $entry ) {
				$row = array( $entry->id, wp_date( 'Y-m-d H:i:s', $entry->timestamp() ) );

				foreach ( array_keys( $columns ) as $field_id ) {
					$item  = $entry->data[ $field_id ] ?? null;
					$row[] = is_array( $item ) ? $tags->format( $item, $form->field( $field_id ), false ) : '';
				}

				$row[] = $entry->status;
				$row[] = $entry->starred ? __( 'Yes', 'craftroq-forms' ) : '';
				$row[] = $entry->user_id ? $entry->user_id : '';
				$row[] = $entry->ip;
				$row[] = $entry->source_url;

				fputcsv( $out, array_map( array( $this, 'cell' ), $row ), ',', '"', '\\' );
			}

			if ( count( $entries ) < self::BATCH ) {
				break;
			}
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}

	/**
	 * Neutralises values a spreadsheet would run as a formula.
	 *
	 * @param mixed $value Cell value.
	 */
	public function cell( mixed $value ): string {
		$value = (string) $value;

		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}

		return $value;
	}
}
