<?php
/**
 * Sends notification emails.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Notifications;

use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Sends each enabled notification of a form after a successful submission.
 */
final class Mailer {

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Hooks into submissions.
	 */
	public function register(): void {
		add_action( 'crforms_submission_complete', array( $this, 'send_all' ), 10, 4 );
	}

	/**
	 * Sends every enabled notification.
	 *
	 * @param int                  $entry_id Entry ID, 0 when entries are not stored.
	 * @param Form                 $form     Form.
	 * @param array<int, mixed>    $data     Entry values.
	 * @param array<string, mixed> $context  Submission context.
	 */
	public function send_all( int $entry_id, Form $form, array $data, array $context ): void {
		/**
		 * Filters whether the notifications of a submission go out now. Payment
		 * add-ons hold them back until the payment is complete.
		 *
		 * @param bool                 $send     Default true.
		 * @param int                  $entry_id Entry ID.
		 * @param Form                 $form     Form.
		 * @param array<int, mixed>    $data     Entry values.
		 * @param array<string, mixed> $context  Submission context.
		 */
		if ( ! apply_filters( 'crforms_send_notifications', true, $entry_id, $form, $data, $context ) ) {
			return;
		}

		$notifications = array_filter( (array) $form->setting( 'notifications', array() ), fn( $notification ) => is_array( $notification ) && ! empty( $notification['enabled'] ) );

		if ( array() === $notifications ) {
			return;
		}

		$send = function () use ( $notifications, $entry_id, $form, $data, $context ): void {
			foreach ( $notifications as $index => $notification ) {
				$this->send( (array) $notification, (int) $index, $entry_id, $form, $data, $context );
			}
		};

		if ( ! $this->can_defer() ) {
			$send();
			return;
		}

		// Send once the visitor has their response, so a slow mail server does not keep them waiting.
		add_action(
			'shutdown',
			function () use ( $send ): void {
				ignore_user_abort( true );
				if ( function_exists( 'fastcgi_finish_request' ) ) {
					fastcgi_finish_request();
				} elseif ( function_exists( 'litespeed_finish_request' ) ) {
					litespeed_finish_request();
				}
				$send();
			},
			// After other shutdown work that may still print output, such as page caches.
			1000
		);
	}

	/**
	 * Whether notifications can wait until the response has been sent.
	 */
	private function can_defer(): bool {
		// Only for a visitor's submission; add-ons that send later (e.g. after a payment) send right away.
		$can = doing_action( 'crforms_submission_complete' )
			&& ( function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' ) );

		/**
		 * Filters whether notifications are sent after the response, on servers
		 * that can finish a response early (PHP-FPM, LiteSpeed).
		 *
		 * @param bool $defer Default true on those servers during a submission.
		 */
		return (bool) apply_filters( 'crforms_defer_notifications', $can );
	}

	/**
	 * Sends one notification.
	 *
	 * @param array<string, mixed> $notification Notification settings.
	 * @param int                  $index        Position in the form's list.
	 * @param int                  $entry_id     Entry ID.
	 * @param Form                 $form         Form.
	 * @param array<int, mixed>    $data         Entry values.
	 * @param array<string, mixed> $context      Submission context.
	 */
	public function send( array $notification, int $index, int $entry_id, Form $form, array $data, array $context ): bool {
		$tags     = $this->plugin->smart_tags();
		$settings = $this->plugin->settings();
		$context  = array_merge( $context, array( 'entry_id' => $entry_id ) );
		$text     = fn( string $value ) => trim( $tags->replace( $value, $form, $data, $context ) );

		$to = $this->emails( $text( (string) ( $notification['to'] ?? '' ) ) );
		if ( array() === $to ) {
			return false;
		}

		$from_name  = $text( (string) ( $notification['from_name'] ?? '' ) );
		$from_email = $text( (string) ( $notification['from_email'] ?? '' ) );
		$from_name  = '' !== $from_name ? $from_name : $settings->from_name();
		$from_email = is_email( $from_email ) ? $from_email : $settings->from_email();

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			sprintf( 'From: %s <%s>', $this->header_text( $from_name ), $from_email ),
		);

		$reply_to = $this->emails( $text( (string) ( $notification['reply_to'] ?? '' ) ) );

		// Left empty: replies go to the first email address the visitor entered,
		// unless this email is going to the visitor (an auto-reply).
		if ( array() === $reply_to && '' === trim( (string) ( $notification['reply_to'] ?? '' ) ) ) {
			foreach ( $data as $item ) {
				$address = is_array( $item ) && 'email' === ( $item['type'] ?? '' ) ? (string) ( $item['value'] ?? '' ) : '';
				if ( is_email( $address ) ) {
					$reply_to = in_array( strtolower( $address ), array_map( 'strtolower', $to ), true ) ? array() : array( $address );
					break;
				}
			}
		}

		if ( array() !== $reply_to ) {
			$headers[] = 'Reply-To: ' . implode( ', ', $reply_to );
		}

		foreach ( array(
			'cc'  => 'Cc',
			'bcc' => 'Bcc',
		) as $key => $header ) {
			$addresses = $this->emails( $text( (string) ( $notification[ $key ] ?? '' ) ) );
			if ( array() !== $addresses ) {
				$headers[] = $header . ': ' . implode( ', ', $addresses );
			}
		}

		$subject = $this->header_text( $text( (string) ( $notification['subject'] ?? '' ) ) );
		$body    = $tags->replace( (string) ( $notification['message'] ?? '{all_fields}' ), $form, $data, array_merge( $context, array( 'html' => true ) ) );
		$message = $this->wrap( wpautop( $body ), $form, $subject );

		/**
		 * Filters the files attached to a notification.
		 *
		 * @param string[]             $attachments  Absolute file paths.
		 * @param array<string, mixed> $notification Notification settings.
		 * @param Form                 $form         Form.
		 * @param array<int, mixed>    $data         Entry values.
		 */
		$attachments = (array) apply_filters( 'crforms_notification_attachments', array(), $notification, $form, $data );

		/**
		 * Filters an outgoing notification just before it is sent.
		 *
		 * @param array<string, mixed> $email   to, subject, message, headers, attachments.
		 * @param Form                 $form    Form.
		 * @param int                  $entry_id Entry ID.
		 * @param int                  $index   Notification position.
		 */
		$email = (array) apply_filters(
			'crforms_notification_email',
			array(
				'to'          => $to,
				'subject'     => $subject,
				'message'     => $message,
				'headers'     => $headers,
				'attachments' => $attachments,
			),
			$form,
			$entry_id,
			$index
		);

		Smtp::begin();
		$sent = wp_mail( $email['to'], $email['subject'], $email['message'], $email['headers'], $email['attachments'] );
		Smtp::end();

		Smtp::log( (array) $email['to'], (string) $email['subject'], $sent, $form->title );

		return $sent;
	}

	/**
	 * Valid addresses from a comma separated list.
	 *
	 * @param string $addresses Addresses.
	 * @return string[]
	 */
	private function emails( string $addresses ): array {
		$emails = array();

		foreach ( (array) preg_split( '/[,;\s]+/', $addresses ) as $email ) {
			$email = sanitize_email( $email );
			if ( is_email( $email ) ) {
				$emails[] = $email;
			}
		}

		return array_values( array_unique( $emails ) );
	}

	/**
	 * Strips line breaks so a value cannot inject extra headers.
	 *
	 * @param string $value Value.
	 */
	private function header_text( string $value ): string {
		return trim( (string) preg_replace( '/[\r\n\t]+/', ' ', wp_strip_all_tags( $value ) ) );
	}

	/**
	 * Wraps the body in the email template.
	 *
	 * @param string $body    HTML body.
	 * @param Form   $form    Form.
	 * @param string $subject Subject.
	 */
	private function wrap( string $body, Form $form, string $subject ): string {
		ob_start();
		$this->plugin->template(
			'emails/notification',
			array(
				'body'    => $body,
				'form'    => $form,
				'subject' => $subject,
			)
		);

		/**
		 * Filters the full HTML of a notification email.
		 *
		 * @param string $html Email HTML.
		 * @param string $body Body HTML.
		 * @param Form   $form Form.
		 */
		return (string) apply_filters( 'crforms_email_html', (string) ob_get_clean(), $body, $form );
	}
}
