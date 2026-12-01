<?php
/**
 * Smart tag replacement.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Notifications;

use CraftRoq\CRForms\Fields\Registry;
use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces {tags} in notifications, confirmations and default values.
 */
final class SmartTags {

	/**
	 * Constructor.
	 *
	 * @param Registry $fields Field types, used to format values.
	 */
	public function __construct( private Registry $fields ) {}

	/**
	 * Tags offered in the builder's tag picker.
	 *
	 * @param string $context 'entry' for tags available after submission, 'render' for default values.
	 * @return array<string, string> Tag => description.
	 */
	public function available( string $context = 'entry' ): array {
		$tags = array(
			'{site_name}'         => __( 'Site title', 'craftroq-forms' ),
			'{site_url}'          => __( 'Site URL', 'craftroq-forms' ),
			'{admin_email}'       => __( 'Site admin email', 'craftroq-forms' ),
			'{form_title}'        => __( 'Form title', 'craftroq-forms' ),
			'{date}'              => __( 'Current date', 'craftroq-forms' ),
			'{time}'              => __( 'Current time', 'craftroq-forms' ),
			'{page_url}'          => __( 'Page URL', 'craftroq-forms' ),
			'{user_id}'           => __( 'Logged-in user ID', 'craftroq-forms' ),
			'{user_email}'        => __( 'Logged-in user email', 'craftroq-forms' ),
			'{user_display_name}' => __( 'Logged-in user name', 'craftroq-forms' ),
		);

		if ( 'entry' === $context ) {
			$tags = array(
				'{all_fields}' => __( 'All fields', 'craftroq-forms' ),
				'{entry_id}'   => __( 'Entry ID', 'craftroq-forms' ),
				'{entry_url}'  => __( 'Entry admin link', 'craftroq-forms' ),
				'{ip}'         => __( 'Visitor IP', 'craftroq-forms' ),
			) + $tags;
		} else {
			$tags['{query:name}'] = __( 'URL query value, e.g. {query:utm_source}', 'craftroq-forms' );
		}

		/**
		 * Filters the tags listed in the builder.
		 *
		 * @param array<string, string> $tags    Tag => description.
		 * @param string                $context 'entry' or 'render'.
		 */
		return (array) apply_filters( 'crforms_smart_tags_list', $tags, $context );
	}

	/**
	 * Replaces tags in a string.
	 *
	 * @param string               $text    Text with tags.
	 * @param Form                 $form    Form.
	 * @param array<int, mixed>    $data    Entry values keyed by field ID; empty while rendering.
	 * @param array<string, mixed> $context entry_id, ip, page_url, and 'html' => true to escape for HTML.
	 */
	public function replace( string $text, Form $form, array $data = array(), array $context = array() ): string {
		if ( ! str_contains( $text, '{' ) ) {
			return $text;
		}

		$html = ! empty( $context['html'] );
		$user = wp_get_current_user();

		$values = array(
			'site_name'         => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'site_url'          => home_url( '/' ),
			'admin_email'       => (string) get_option( 'admin_email' ),
			'form_title'        => $form->title,
			'form_id'           => (string) $form->id,
			'date'              => wp_date( (string) get_option( 'date_format' ) ),
			'time'              => wp_date( (string) get_option( 'time_format' ) ),
			'page_url'          => (string) ( $context['page_url'] ?? self::current_url() ),
			'user_id'           => $user->ID ? (string) $user->ID : '',
			'user_email'        => $user->ID ? $user->user_email : '',
			'user_display_name' => $user->ID ? $user->display_name : '',
			'user_first_name'   => $user->ID ? $user->first_name : '',
			'user_last_name'    => $user->ID ? $user->last_name : '',
			'entry_id'          => isset( $context['entry_id'] ) ? (string) $context['entry_id'] : '',
			'ip'                => (string) ( $context['ip'] ?? '' ),
		);

		if ( ! empty( $context['entry_id'] ) ) {
			$values['entry_url'] = add_query_arg(
				array(
					'page'     => 'craftroq-forms-entries',
					'entry_id' => (int) $context['entry_id'],
				),
				admin_url( 'admin.php' )
			);
		}

		/**
		 * Filters the simple tag values. Add a key to support a new {key} tag.
		 *
		 * @param array<string, string> $values  Tag name => plain text value.
		 * @param Form                  $form    Form.
		 * @param array<int, mixed>     $data    Entry values.
		 * @param array<string, mixed>  $context Context.
		 */
		$values = (array) apply_filters( 'crforms_smart_tags', $values, $form, $data, $context );

		return (string) preg_replace_callback(
			'/\{([a-z_]+)(?::([A-Za-z0-9_\-]+))?\}/',
			function ( array $matches ) use ( $values, $form, $data, $html ): string {
				$tag = $matches[1];
				$arg = $matches[2] ?? '';

				if ( 'all_fields' === $tag ) {
					return $this->all_fields( $form, $data, $html );
				}

				if ( 'field' === $tag ) {
					return $this->field_value( $form, $data, (int) $arg, $html );
				}

				if ( 'query' === $tag ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a public query value to prefill a field.
					$query = isset( $_GET[ $arg ] ) && is_scalar( $_GET[ $arg ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $arg ] ) ) : '';
					return $html ? esc_html( $query ) : $query;
				}

				if ( array_key_exists( $tag, $values ) ) {
					return $html ? esc_html( (string) $values[ $tag ] ) : (string) $values[ $tag ];
				}

				return $matches[0];
			},
			$text
		);
	}

	/**
	 * Display value of one field.
	 *
	 * @param Form              $form     Form.
	 * @param array<int, mixed> $data     Entry values.
	 * @param int               $field_id Field ID.
	 * @param bool              $html     Whether to return HTML.
	 */
	public function field_value( Form $form, array $data, int $field_id, bool $html ): string {
		if ( ! isset( $data[ $field_id ] ) || ! is_array( $data[ $field_id ] ) ) {
			return '';
		}

		return $this->format( $data[ $field_id ], $form->field( $field_id ), $html );
	}

	/**
	 * Formats one stored value.
	 *
	 * @param array<string, mixed>      $item  Stored item: label, type, value.
	 * @param array<string, mixed>|null $field Current field definition, if the field still exists.
	 * @param bool                      $html  Whether to return HTML.
	 */
	public function format( array $item, ?array $field, bool $html ): string {
		$field = $field ?? array(
			'type'  => $item['type'] ?? '',
			'label' => $item['label'] ?? '',
		);
		$type  = $this->fields->for_field( $field );
		$value = $item['value'] ?? '';

		if ( null === $type ) {
			$text = is_array( $value ) ? implode( ', ', array_filter( array_map( fn( $v ) => is_scalar( $v ) ? (string) $v : '', $value ), fn( string $v ) => '' !== $v ) ) : (string) $value;
			return $html ? nl2br( esc_html( $text ) ) : $text;
		}

		return $html ? $type->to_html( $field, $value ) : $type->to_text( $field, $value );
	}

	/**
	 * Every non-empty value as an HTML table or plain text list.
	 *
	 * @param Form              $form Form.
	 * @param array<int, mixed> $data Entry values.
	 * @param bool              $html Whether to return HTML.
	 */
	public function all_fields( Form $form, array $data, bool $html ): string {
		$rows = array();

		foreach ( $data as $field_id => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$value = $this->format( $item, $form->field( (int) $field_id ), $html );

			if ( '' === trim( wp_strip_all_tags( $value ) ) && ! str_contains( $value, '<img' ) ) {
				continue;
			}

			$rows[] = array( (string) ( $item['label'] ?? '' ), $value );
		}

		if ( ! $html ) {
			return implode( "\n\n", array_map( fn( $row ) => $row[0] . ":\n" . $row[1], $rows ) );
		}

		$out = '<table class="crforms-all-fields" role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">';
		foreach ( $rows as $row ) {
			$out .= '<tr><td style="padding:12px 0 4px;font-weight:600;color:#1d2327;">' . esc_html( $row[0] ) . '</td></tr>';
			$out .= '<tr><td style="padding:0 0 12px;border-bottom:1px solid #e5e7eb;color:#3c434a;">' . $row[1] . '</td></tr>';
		}

		return $out . '</table>';
	}

	/**
	 * URL of the current request.
	 */
	public static function current_url(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$port = wp_parse_url( home_url(), PHP_URL_PORT );

		return esc_url_raw( ( is_ssl() ? 'https://' : 'http://' ) . $host . ( $port ? ':' . $port : '' ) . $uri );
	}
}
