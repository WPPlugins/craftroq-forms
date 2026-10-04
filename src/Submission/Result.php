<?php
/**
 * Outcome of a submission.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * What happened to a submission, and what to show the visitor.
 */
final class Result {

	/**
	 * Constructor.
	 *
	 * @param bool                 $success  Whether the submission was accepted.
	 * @param string               $message  Confirmation (HTML) or general error (text).
	 * @param array<int, string>   $errors   Field errors keyed by field ID.
	 * @param string               $redirect URL to send the visitor to.
	 * @param int                  $entry_id Saved entry ID.
	 * @param array<int, mixed>    $values   Submitted values, to refill the form after an error.
	 * @param bool                 $hide     Whether to hide the form after success.
	 */
	public function __construct(
		public readonly bool $success,
		public readonly string $message = '',
		public readonly array $errors = array(),
		public readonly string $redirect = '',
		public readonly int $entry_id = 0,
		public readonly array $values = array(),
		public readonly bool $hide = true
	) {}

	/**
	 * A failed submission.
	 *
	 * @param string             $message General error.
	 * @param array<int, string> $errors  Field errors.
	 * @param array<int, mixed>  $values  Submitted values.
	 */
	public static function failure( string $message, array $errors = array(), array $values = array() ): self {
		return new self( false, $message, $errors, '', 0, $values );
	}

	/**
	 * JSON response for the front-end script.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'success'  => $this->success,
			'message'  => $this->message,
			'errors'   => (object) $this->errors,
			'redirect' => $this->redirect,
			'hideForm' => $this->hide,
		);
	}
}
