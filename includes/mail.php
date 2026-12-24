<?php
/**
 * Notification to the site and answer to the visitor.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Value of a field as text.
 *
 * @param array $row Field.
 * @return string
 */
function row_text( array $row ) {
	if ( ! empty( $row['of'] ) && '' !== $row['value'] ) {
		return $row['value'] . ' / ' . $row['of']; // Stars.
	}
	return implode( ', ', (array) $row['value'] );
}

/**
 * What {field_name}, {site} and {form} stand for.
 *
 * @param array[]  $rows Fields.
 * @param \WP_Post $form Form.
 * @return array
 */
function fill_values( array $rows, $form ) {
	$values = array(
		'{site}' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		'{form}' => $form->post_title,
	);
	// A field that was not asked leaves an empty space, not its name in braces.
	foreach ( array_keys( form_fields( $form->ID ) ) as $name ) {
		$values[ '{' . $name . '}' ] = '';
	}
	foreach ( $rows as $name => $row ) {
		$values[ '{' . $name . '}' ] = row_text( $row );
	}
	return $values;
}

/**
 * Replaces {field_name}, {all}, {site} and {form}.
 *
 * @param string   $text Text.
 * @param array[]  $rows Fields.
 * @param \WP_Post $form Form.
 * @return string
 */
function fill( $text, array $rows, $form ) {
	$all = '';
	foreach ( $rows as $row ) {
		if ( '' !== row_text( $row ) ) {
			$all .= $row['label'] . ":\n" . row_text( $row ) . "\n\n";
		}
	}
	return strtr( $text, array( '{all}' => rtrim( $all ) ) + fill_values( $rows, $form ) );
}

/**
 * Address of the visitor: the first email field with an answer.
 *
 * @param array[] $rows Fields.
 * @return string
 */
function visitor_email( array $rows ) {
	foreach ( $rows as $row ) {
		if ( 'email' === $row['type'] && '' !== $row['value'] ) {
			return $row['value'];
		}
	}
	return '';
}

/**
 * Sends an email. A plugin that breaks while sending must not take the message with it.
 *
 * @param array $mail wp_mail() arguments. With "html" too, the message travels in both ways.
 * @return string Problem, empty if the email left.
 */
function send_mail( array $mail ) {
	$html    = isset( $mail['html'] ) ? $mail['html'] : '';
	$text    = $mail['message'];
	$both    = function ( $mailer ) use ( $text ) {
		$mailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Name of the library.
	};
	if ( '' !== $html ) {
		$mail['message'] = $html;
		$mail['headers'] = array_merge( header_lines( $mail['headers'] ), array( 'Content-Type: text/html; charset=UTF-8' ) );
		add_action( 'phpmailer_init', $both, 5 );
	}
	record_mail( $mail + array( 'text' => $text ) );
	$problem = '';
	$listen  = function ( $error ) use ( &$problem ) {
		$problem = $error->get_error_message();
	};
	add_action( 'wp_mail_failed', $listen );
	try {
		$sent = wp_mail( $mail['to'], $mail['subject'], $mail['message'], $mail['headers'], $mail['attachments'] );
	} catch ( \Throwable $error ) {
		$sent    = false;
		$problem = $error->getMessage();
	}
	remove_action( 'wp_mail_failed', $listen );
	if ( '' !== $html ) {
		remove_action( 'phpmailer_init', $both, 5 );
		if ( isset( $GLOBALS['phpmailer'] ) && is_object( $GLOBALS['phpmailer'] ) ) {
			$GLOBALS['phpmailer']->AltBody = ''; // Older versions of WordPress would leave it to the next email.
		}
	}
	if ( $sent ) {
		return '';
	}
	return '' !== $problem ? $problem : __( 'WordPress could not send the email.', 'openplug-forms' );
}

/** Heaviest files of an email, in bytes. Many mailboxes stop at 25 MB, and in an email files weigh a third more. */
const MAIL_WEIGHT = 15 * MB_IN_BYTES;

/**
 * What an entry says if the sending of its email never came to an end.
 *
 * @return string
 */
function halfway() {
	return __( 'The sending stopped halfway.', 'openplug-forms' );
}

/**
 * Headers as a list, however they were written.
 *
 * @param mixed $headers Headers.
 * @return string[]
 */
function header_lines( $headers ) {
	return is_array( $headers ) ? $headers : array_filter( explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) ), 'strlen' );
}

/**
 * Remembers the emails of this request, for the test that shows them.
 *
 * @param array|null $mail Email, or null to read them.
 * @return array[]
 */
function record_mail( $mail = null ) {
	static $sent = array();
	if ( $mail ) {
		$sent[] = $mail;
	}
	return $sent;
}

/**
 * Sends the notification to the people of the site, in the language of the site.
 *
 * @param \WP_Post $form     Form.
 * @param array    $settings Settings of the form.
 * @param array[]  $rows     Fields.
 * @param string   $page     Page with the form.
 * @param int      $entry    Entry ID, 0 if it is not kept.
 * @param string   $first    A line before everything else, for tests.
 * @return string Problem, empty if the message left.
 */
function send_notification( $form, array $settings, array $rows, $page, $entry = 0, $first = '' ) {
	return in_site_language(
		function () use ( $form, $settings, $rows, $page, $entry, $first ) {
			return notify( $form, $settings, $rows, $page, $entry, $first );
		}
	);
}

/**
 * Writes the notification and sends it.
 *
 * @param \WP_Post $form     Form.
 * @param array    $settings Settings of the form.
 * @param array[]  $rows     Fields.
 * @param string   $page     Page with the form.
 * @param int      $entry    Entry ID, 0 if it is not kept.
 * @param string   $first    A line before everything else, for tests.
 * @return string Problem, empty if the message left.
 */
function notify( $form, array $settings, array $rows, $page, $entry, $first ) {
	/* translators: 1: form name, 2: site name. Keep the words in braces. */
	$subject = '' !== $settings['subject'] ? $settings['subject'] : __( 'New message from {form} on {site}', 'openplug-forms' );
	$visitor = visitor_email( $rows );
	$attach  = array();
	$weight  = 0;
	foreach ( $rows as $name => $row ) {
		foreach ( row_files( $row ) as $place => $file ) {
			if ( is_file( $file['path'] ) ) {
				// The name people gave to the file, not the random one it is kept under.
				$title            = isset( $attach[ $file['title'] ] ) ? $name . '-' . ( $place + 1 ) . '-' . $file['title'] : $file['title'];
				$attach[ $title ] = $file['path'];
				$weight          += (int) filesize( $file['path'] );
			}
		}
	}
	if ( $entry && $weight > MAIL_WEIGHT ) {
		// Mailboxes refuse emails that heavy, and the message would be lost with its files.
		$attach = array();
		$first  = trim( $first . ' ' . __( 'The files are too heavy for an email: you find them on the site, with this message.', 'openplug-forms' ) );
	}
	$test = false !== strpos( $first, test_line() );
	$message = ( '' === $first ? '' : $first . "\n\n" ) . fill( '{all}', $rows, $form ) . ( $page ? "\n\n--\n" . $page : '' );
	$mail    = array(
		'to'          => recipients( $settings, $rows ),
		/* translators: Before the subject of a test. */
		'subject'     => one_line( ( $test ? __( '[Test]', 'openplug-forms' ) . ' ' : '' ) . fill( $subject, $rows, $form ) ),
		'message'     => $message,
		'headers'     => $visitor ? array( 'Reply-To: ' . $visitor ) : array(),
		'attachments' => $attach,
	);

	/**
	 * Filters the notification. The message is the plain text: change it, and the email leaves as plain text.
	 *
	 * @param array    $mail wp_mail() arguments.
	 * @param array[]  $rows Fields.
	 * @param \WP_Post $form Form.
	 */
	$mail = (array) apply_filters( 'openplug_forms_mail', $mail, $rows, $form ) + $mail;
	if ( $entry ) {
		update_post_meta( $entry, '_openplug_to', wp_slash( implode( ', ', array_filter( (array) $mail['to'], 'is_string' ) ) ) );
	}
	if ( settings()->get( 'tidy' ) && $message === $mail['message'] && ! preg_grep( '/^\s*content-type\s*:/i', header_lines( $mail['headers'] ) ) ) {
		$mail['html'] = notification_letter( $form, $rows, $page, $entry, $first );
	}
	return send_mail( $mail );
}

/**
 * One mailbox, however its address is written: many services ignore what follows a plus, and some the dots.
 *
 * @param string $email Address.
 * @return string
 */
function mailbox( $email ) {
	list( $name, $domain ) = explode( '@', strtolower( $email ) . '@' );
	$name                  = explode( '+', $name )[0];
	if ( in_array( $domain, array( 'gmail.com', 'googlemail.com' ), true ) ) {
		return str_replace( '.', '', $name ) . '@gmail.com';
	}
	return $name . '@' . $domain;
}

/**
 * Text with addresses that can be read, but do not open.
 *
 * @param string $text Text.
 * @return string
 */
function without_links( $text ) {
	$text = preg_replace( '~\b[a-z][a-z0-9+.\-]*:/+~i', '', $text );
	return (string) preg_replace( '/(?<=[\p{L}\p{N}\-])\.(?=\p{L}{2})/u', '[.]', $text );
}

/**
 * Sends the automatic answer to the visitor, if the form has one.
 *
 * @param \WP_Post $form     Form.
 * @param array    $settings Settings of the form.
 * @param array[]  $rows     Fields.
 */
function send_answer( $form, array $settings, array $rows ) {
	$visitor = visitor_email( $rows );
	if ( ! $settings['reply'] || '' === $visitor || '' === $settings['reply_message'] ) {
		return;
	}

	/**
	 * Filters how many automatic answers the site sends in an hour. 0: no limit.
	 *
	 * @param int $limit Limit.
	 */
	$limit = (int) apply_filters( 'openplug_forms_answers', 100 );
	// Someone could type the addresses of other people: a few answers an hour to each, and not too many in all.
	if ( over_limit( 'reply', mailbox( $visitor ), 3, HOUR_IN_SECONDS ) || over_limit( 'answers', 'site', $limit, HOUR_IN_SECONDS ) ) {
		return;
	}
	foreach ( array( 'reply_subject', 'reply_message' ) as $part ) {
		$settings[ $part ] = in_language( $settings[ $part ], $form->ID );
	}
	write_answer( $form, $settings, rows_in_language( $rows, $form ), $visitor );
}

/**
 * Writes the automatic answer and sends it.
 *
 * @param \WP_Post $form     Form.
 * @param array    $settings Settings of the form.
 * @param array[]  $rows     Fields.
 * @param string   $visitor  Address of the visitor.
 * @param bool     $test     Whether it is a test.
 * @return string Problem, empty if the message left.
 */
function write_answer( $form, array $settings, array $rows, $visitor, $test = false ) {
	// Somebody could write anything to other people in the name of the site: at least, no links.
	foreach ( $rows as $name => $row ) {
		if ( in_array( $row['type'], array( 'text', 'textarea', 'url', 'hidden', 'file', 'address', 'signature' ), true ) ) {
			$rows[ $name ]['value'] = without_links( row_text( $row ) );
		}
	}
	/* translators: Keep the word in braces. */
	$subject = '' !== $settings['reply_subject'] ? $settings['reply_subject'] : __( 'We received your message - {site}', 'openplug-forms' );
	$mail    = array(
		'to'          => $visitor,
		/* translators: Before the subject of a test. */
		'subject'     => one_line( ( $test ? __( '[Test]', 'openplug-forms' ) . ' ' : '' ) . fill( $subject, $rows, $form ) ),
		'message'     => fill( $settings['reply_message'], $rows, $form ),
		'headers'     => array(),
		'attachments' => array(),
	);
	if ( settings()->get( 'tidy' ) ) {
		$mail['html'] = answer_letter( $form, $settings['reply_message'], $rows );
	}
	return send_mail( $mail );
}

/**
 * Sends the notification of an entry again.
 *
 * @param int $id Entry ID.
 * @return string Problem, empty if the message left.
 */
function notify_again( $id ) {
	$form = get_post( wp_get_post_parent_id( $id ) );
	if ( ! $form || FORM !== $form->post_type ) {
		return __( 'The form of this message is not there any more.', 'openplug-forms' );
	}
	remember_mail( $id, halfway() );
	$problem = send_notification( $form, form_settings( $form->ID ), entry_rows( $id ), (string) get_post_meta( $id, '_openplug_page', true ), $id );
	remember_mail( $id, $problem );
	return $problem;
}

/**
 * Text on a single line, for a subject.
 *
 * @param string $text Text.
 * @return string
 */
function one_line( $text ) {
	return mb_substr( trim( preg_replace( '/\s+/u', ' ', $text ) ), 0, 200 );
}
