<?php
/**
 * Field type registry.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields;

use CraftRoq\CRForms\Uploads\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * Holds every available field type. Add-ons register types on the
 * crforms_register_fields action.
 */
final class Registry {

	/**
	 * Registered types, keyed by type key.
	 *
	 * @var array<string, FieldType>
	 */
	private array $types = array();

	/**
	 * Registers the built-in field types.
	 *
	 * @param Uploads $uploads File storage for upload and signature fields.
	 */
	public function register_defaults( Uploads $uploads ): void {
		$types = array(
			new Types\Text(),
			new Types\Textarea(),
			new Types\Email(),
			new Types\Number(),
			new Types\Select(),
			new Types\Radio(),
			new Types\Checkbox(),
			new Types\Name(),
			new Types\Phone(),
			new Types\Url(),
			new Types\Date(),
			new Types\Hidden(),
			new Types\Consent(),
			new Types\FileUpload( $uploads ),
			new Types\Rating(),
			new Types\Range(),
			new Types\Address(),
			new Types\Signature( $uploads ),
			new Types\Repeater(),
			new Types\Product(),
			new Types\Calculation(),
			new Types\Total(),
			new Types\Html(),
			new Types\Section(),
			new Types\PageBreak(),
		);

		foreach ( $types as $type ) {
			$this->register( $type );
		}
	}

	/**
	 * Registers a field type, replacing one with the same key.
	 *
	 * @param FieldType $type Field type.
	 */
	public function register( FieldType $type ): void {
		$this->types[ $type->type() ] = $type;
	}

	/**
	 * Removes a field type.
	 *
	 * @param string $type Type key.
	 */
	public function unregister( string $type ): void {
		unset( $this->types[ $type ] );
	}

	/**
	 * One field type, or null when it is not registered (for example a Pro field with Pro inactive).
	 *
	 * @param string $type Type key.
	 */
	public function get( string $type ): ?FieldType {
		return $this->types[ $type ] ?? null;
	}

	/**
	 * Every registered type, sorted for the palette.
	 *
	 * @return array<string, FieldType>
	 */
	public function all(): array {
		$types = $this->types;
		uasort( $types, fn( FieldType $a, FieldType $b ) => $a->order() <=> $b->order() );

		return $types;
	}

	/**
	 * Field type for a field definition.
	 *
	 * @param array<string, mixed> $field Field definition.
	 */
	public function for_field( array $field ): ?FieldType {
		return $this->get( (string) ( $field['type'] ?? '' ) );
	}
}
