<?php
/**
 * Repeater field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * A group of columns visitors can repeat: attendees, items, references.
 * Stored as a list of rows, each a map of column label => value.
 */
final class Repeater extends FieldType {

	private const TYPES = array( 'text', 'email', 'number', 'phone', 'date', 'select' );

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'repeater';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Repeater', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'repeat';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return 'fancy';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 270;
	}

	/**
	 * {@inheritDoc}
	 */
	public function uses_fieldset( array $field ): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function supports(): array {
		return array( 'label', 'description', 'required', 'css_class', 'hide_label' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return array(
			'columns'  => array(
				'type'      => 'repeater',
				'label'     => __( 'Columns', 'craftroq-forms' ),
				'add_label' => __( 'Add column', 'craftroq-forms' ),
				'title_key' => 'label',
				'controls'  => array(
					'label'    => array(
						'type'  => 'text',
						'label' => __( 'Label', 'craftroq-forms' ),
					),
					'type'     => array(
						'type'    => 'select',
						'label'   => __( 'Type', 'craftroq-forms' ),
						'options' => array(
							'text'   => __( 'Text', 'craftroq-forms' ),
							'email'  => __( 'Email', 'craftroq-forms' ),
							'number' => __( 'Number', 'craftroq-forms' ),
							'phone'  => __( 'Phone', 'craftroq-forms' ),
							'date'   => __( 'Date', 'craftroq-forms' ),
							'select' => __( 'Dropdown', 'craftroq-forms' ),
						),
					),
					'options'  => array(
						'type'  => 'text',
						'label' => __( 'Dropdown options', 'craftroq-forms' ),
						'help'  => __( 'Separate options with commas.', 'craftroq-forms' ),
						'show'  => array( 'type' => array( 'select' ) ),
					),
					'required' => array(
						'type'  => 'checkbox',
						'label' => __( 'Required', 'craftroq-forms' ),
					),
				),
				'defaults'  => array(
					'label'    => __( 'Column', 'craftroq-forms' ),
					'type'     => 'text',
					'options'  => '',
					'required' => false,
				),
				'tab'       => 'general',
			),
			'min_rows' => array(
				'type'  => 'number',
				'label' => __( 'Minimum rows', 'craftroq-forms' ),
				'min'   => 1,
				'max'   => 50,
				'tab'   => 'general',
			),
			'max_rows' => array(
				'type'  => 'number',
				'label' => __( 'Maximum rows', 'craftroq-forms' ),
				'min'   => 1,
				'max'   => 50,
				'tab'   => 'general',
			),
			'add_text' => array(
				'type'  => 'text',
				'label' => __( '"Add" button text', 'craftroq-forms' ),
				'tab'   => 'advanced',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array(
			'label'    => __( 'Attendees', 'craftroq-forms' ),
			'columns'  => array(
				array(
					'label'    => __( 'Name', 'craftroq-forms' ),
					'type'     => 'text',
					'options'  => '',
					'required' => true,
				),
				array(
					'label'    => __( 'Email', 'craftroq-forms' ),
					'type'     => 'email',
					'options'  => '',
					'required' => false,
				),
			),
			'min_rows' => 1,
			'max_rows' => 10,
			'add_text' => __( 'Add another', 'craftroq-forms' ),
		);
	}

	/**
	 * Columns with clean settings.
	 *
	 * @param array<string, mixed> $field Field.
	 * @return array<int, array{label: string, type: string, options: string[], required: bool}>
	 */
	private function columns( array $field ): array {
		$columns = array();
		$seen    = array();

		foreach ( (array) ( $field['columns'] ?? array() ) as $column ) {
			if ( ! is_array( $column ) ) {
				continue;
			}
			$type  = in_array( $column['type'] ?? '', self::TYPES, true ) ? (string) $column['type'] : 'text';
			$label = '' !== trim( (string) ( $column['label'] ?? '' ) ) ? trim( (string) $column['label'] ) : __( 'Column', 'craftroq-forms' );

			// Saved rows are keyed by label, so two columns with the same label would overwrite each other.
			$base   = $label;
			$number = 1;
			while ( isset( $seen[ mb_strtolower( $label ) ] ) ) {
				$label = $base . ' (' . ( ++$number ) . ')';
			}
			$seen[ mb_strtolower( $label ) ] = true;

			$columns[] = array(
				'label'    => $label,
				'type'     => $type,
				'options'  => array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $column['options'] ?? '' ) ) ), fn( string $option ) => '' !== $option ) ),
				'required' => ! empty( $column['required'] ),
			);
		}

		return $columns;
	}

	/**
	 * Row limits.
	 *
	 * @param array<string, mixed> $field Field.
	 * @return array{0: int, 1: int}
	 */
	private function limits( array $field ): array {
		$max = max( 1, min( 50, (int) ( $field['max_rows'] ?? 10 ) ) );
		$min = max( 1, min( $max, (int) ( $field['min_rows'] ?? 1 ) ) );

		return array( $min, $max );
	}

	/**
	 * {@inheritDoc}
	 */
	public function initial_value( array $field ): mixed {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize( mixed $raw ): mixed {
		$rows = array();

		foreach ( is_array( $raw ) ? $raw : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$clean = array();
			foreach ( $row as $index => $cell ) {
				if ( is_int( $index ) || ctype_digit( (string) $index ) ) {
					$clean[ (int) $index ] = is_scalar( $cell ) ? trim( sanitize_text_field( (string) $cell ) ) : '';
				}
			}
			// Drop rows the visitor left completely empty.
			if ( array() !== array_filter( $clean, fn( string $cell ) => '' !== $cell ) ) {
				$rows[] = $clean;
			}
		}

		return $rows;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_empty( mixed $value ): bool {
		return array() === (array) $value;
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$columns       = $this->columns( $field );
		[ $min, $max ] = $this->limits( $field );
		$rows          = (array) $value;

		if ( count( $rows ) > $max ) {
			/* translators: %d: maximum number of rows */
			return new \WP_Error( 'too_many_rows', sprintf( __( 'Please add no more than %d rows.', 'craftroq-forms' ), $max ) );
		}

		if ( ! empty( $field['required'] ) && count( $rows ) < $min ) {
			/* translators: %d: minimum number of rows */
			return new \WP_Error( 'too_few_rows', sprintf( _n( 'Please fill in at least %d row.', 'Please fill in at least %d rows.', $min, 'craftroq-forms' ), $min ) );
		}

		$clean = array();

		foreach ( array_values( $rows ) as $number => $row ) {
			$item = array();

			foreach ( $columns as $index => $column ) {
				$cell = (string) ( $row[ $index ] ?? '' );
				/* translators: 1: row number, 2: column label */
				$where = sprintf( __( 'Row %1$d, %2$s', 'craftroq-forms' ), $number + 1, $column['label'] );

				if ( '' === $cell ) {
					if ( $column['required'] ) {
						/* translators: %s: row and column */
						return new \WP_Error( 'cell_required', sprintf( __( '%s: this is required.', 'craftroq-forms' ), $where ) );
					}
				} elseif ( 'email' === $column['type'] && ! is_email( $cell ) ) {
					/* translators: %s: row and column */
					return new \WP_Error( 'cell_email', sprintf( __( '%s: please enter a valid email address.', 'craftroq-forms' ), $where ) );
				} elseif ( 'number' === $column['type'] && ! is_numeric( $cell ) ) {
					/* translators: %s: row and column */
					return new \WP_Error( 'cell_number', sprintf( __( '%s: please enter a number.', 'craftroq-forms' ), $where ) );
				} elseif ( 'select' === $column['type'] && ! in_array( $cell, $column['options'], true ) ) {
					/* translators: %s: row and column */
					return new \WP_Error( 'cell_choice', sprintf( __( '%s: please choose one of the options.', 'craftroq-forms' ), $where ) );
				} elseif ( 'date' === $column['type'] && null === self::parse_date( $cell ) ) {
					/* translators: %s: row and column */
					return new \WP_Error( 'cell_date', sprintf( __( '%s: please enter a valid date.', 'craftroq-forms' ), $where ) );
				}

				$item[ $column['label'] ] = $cell;
			}

			$clean[] = $item;
		}

		return $clean;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		$lines = array();

		foreach ( (array) $value as $number => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$cells = array();
			foreach ( $row as $label => $cell ) {
				if ( '' !== (string) $cell ) {
					$cells[] = $label . ': ' . $cell;
				}
			}
			$lines[] = ( (int) $number + 1 ) . '. ' . implode( ', ', $cells );
		}

		return implode( "\n", $lines );
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_html( array $field, mixed $value ): string {
		$rows = array_filter( (array) $value, 'is_array' );

		if ( array() === $rows ) {
			return '';
		}

		$labels = array_keys( (array) reset( $rows ) );
		$html   = '<table style="border-collapse:collapse;width:100%"><thead><tr>';

		foreach ( $labels as $label ) {
			$html .= '<th style="text-align:left;padding:6px 8px;border-bottom:1px solid #e5e7eb;font-size:12px;color:#64748b">' . esc_html( (string) $label ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			$html .= '<tr>';
			foreach ( $labels as $label ) {
				$html .= '<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9">' . esc_html( (string) ( $row[ $label ] ?? '' ) ) . '</td>';
			}
			$html .= '</tr>';
		}

		return $html . '</tbody></table>';
	}

	/**
	 * Markup of one row. "__INDEX__" is replaced by the row number.
	 *
	 * @param array<string, mixed>  $field  Field.
	 * @param array<string, mixed>  $ctx    Render context.
	 * @param string                $index  Row index.
	 * @param array<int, string>    $values Cell values.
	 */
	private function row( array $field, array $ctx, string $index, array $values ): string {
		$html = '<div class="crforms-repeater__row" data-index="' . esc_attr( $index ) . '"><div class="crforms-repeater__cells">';

		foreach ( $this->columns( $field ) as $c => $column ) {
			$id    = $ctx['id'] . '-r' . $index . '-c' . $c;
			$name  = $ctx['name'] . '[' . $index . '][' . $c . ']';
			$value = (string) ( $values[ $c ] ?? '' );
			$label = esc_html( $column['label'] ) . ( $column['required'] ? ' <span class="crforms-required" aria-hidden="true">*</span>' : '' );

			if ( 'select' === $column['type'] ) {
				$input = '<select' . self::attributes(
					array(
						'id'       => $id,
						'name'     => $name,
						'class'    => 'crforms-input crforms-select',
						// Not "required": a row left empty is dropped, so the cell is only required once its row has content (checked in form.js and on the server).
						'data-required' => $column['required'] ? '1' : null,
					)
				) . '>' . self::select_placeholder();
				foreach ( $column['options'] as $option ) {
					$input .= sprintf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $option ), $option === $value ? ' selected' : '', esc_html( $option ) );
				}
				$input .= '</select>';
			} else {
				$input = '<input' . self::attributes(
					array(
						'type'     => 'phone' === $column['type'] ? 'tel' : $column['type'],
						'id'       => $id,
						'name'     => $name,
						'value'    => $value,
						'class'    => 'crforms-input',
						'data-required' => $column['required'] ? '1' : null,
						'step'     => 'number' === $column['type'] ? 'any' : null,
					)
				) . '>';
			}

			$html .= '<div class="crforms-repeater__cell"><label class="crforms-sublabel" for="' . esc_attr( $id ) . '">' . $label . '</label>' . $input . '</div>';
		}

		return $html . '</div><button type="button" class="crforms-repeater__remove" aria-label="' . esc_attr__( 'Remove row', 'craftroq-forms' ) . '">×</button></div>';
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		[ $min, $max ] = $this->limits( $field );
		$rows          = array_values( array_filter( is_array( $value ) ? $value : array(), 'is_array' ) );
		$count         = max( $min, count( $rows ) );
		$html          = sprintf(
			'<div class="crforms-repeater" data-min="%1$d" data-max="%2$d"><div class="crforms-repeater__rows">',
			$min,
			$max
		);

		for ( $i = 0; $i < $count; $i++ ) {
			$html .= $this->row( $field, $ctx, (string) $i, $rows[ $i ] ?? array() );
		}

		$add = '' !== (string) ( $field['add_text'] ?? '' ) ? (string) $field['add_text'] : __( 'Add another', 'craftroq-forms' );

		return $html . sprintf(
			'</div><button type="button" class="crforms-repeater__add"><span aria-hidden="true">+</span> %1$s</button><template class="crforms-repeater__template">%2$s</template></div>',
			esc_html( $add ),
			$this->row( $field, $ctx, '__INDEX__', array() )
		);
	}
}
