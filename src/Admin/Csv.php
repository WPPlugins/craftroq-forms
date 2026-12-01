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
		$in_form = array();
		foreach ( $form->fields as $field ) {
			$in_form[ (int) $field['id'] ] = true;
			$type                          = $this->plugin->fields()->for_field( $field );
			if ( null === $type || $type->is_input() ) {
				$columns[ (int) $field['id'] ] = (string) ( $field['label'] ?? '' );
			}
		}

		// Answers to fields since removed from the form get columns after the form's own fields.
		$filters['form_id'] = $form->id;
		foreach ( $this->plugin->entries()->stored_fields( $filters ) as $field_id => $label ) {
			if ( ! isset( $in_form[ $field_id ] ) ) {
				/* translators: %s: label of a field removed from the form */
				$columns[ $field_id ] = sprintf( __( '%s (deleted)', 'craftroq-forms' ), '' !== $label ? $label : '#' . $field_id );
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

		fputcsv( $out, array_map( array( $this, 'cell' ), array_merge( array( __( 'Entry ID', 'craftroq-forms' ), __( 'Date', 'craftroq-forms' ) ), array_values( $columns ), array( __( 'Status', 'craftroq-forms' ), __( 'Starred', 'craftroq-forms' ), __( 'User ID', 'craftroq-forms' ), __( 'IP address', 'craftroq-forms' ), __( 'Page URL', 'craftroq-forms' ) ) ) ), ',', '"', '' );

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

				fputcsv( $out, array_map( array( $this, 'cell' ), $row ), ',', '"', '' );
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
