<?php
/**
 * What happens after a message arrives: answers, private notes, a star, and how far it is.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/** How far a message is: "answered" or "closed". Without it, it still waits for an answer. */
const STATE = '_openplug_state';

/** Star of a message. */
const STAR = '_openplug_star';

/** Answers sent and private notes, one row each. */
const TALK = '_openplug_talk';

/**
 * How far a message is.
 *
 * @param int $id Entry ID.
 * @return string waiting, answered or closed.
 */
function message_state( $id ) {
	$state = (string) get_post_meta( $id, STATE, true );
	return in_array( $state, array( 'answered', 'closed' ), true ) ? $state : 'waiting';
}

/**
 * Names of the states.
 *
 * @return string[]
 */
function state_names() {
	return array(
		'waiting'  => __( 'To answer', 'openplug-forms' ),
		'answered' => __( 'Answered', 'openplug-forms' ),
		'closed'   => __( 'Closed', 'openplug-forms' ),
	);
}

/**
 * Says how far a message is.
 *
 * @param int    $id    Entry ID.
 * @param string $state waiting, answered or closed.
 * @return bool Whether it changed.
 */
function set_message_state( $id, $state ) {
	if ( message_state( $id ) === $state ) {
		return false;
	}
	// Who decides about a message has read it.
	delete_post_meta( $id, '_openplug_new' );
	return 'waiting' === $state ? delete_post_meta( $id, STATE ) : (bool) update_post_meta( $id, STATE, $state );
}

/**
 * Answers and notes of a message, the oldest first.
 *
 * @param int $id Entry ID.
 * @return array[] Each with id, kind (answer or note), text, by, at, and for an answer to, subject and problem.
 */
function talk( $id ) {
	$found = array();
	foreach ( get_post_meta( $id, TALK ) as $line ) {
		if ( is_array( $line ) && isset( $line['id'], $line['kind'], $line['text'] ) ) {
			$found[] = $line + array( 'by' => 0, 'at' => 0, 'to' => '', 'subject' => '', 'problem' => '' );
		}
	}
	return $found;
}

/**
 * Adds a line to a message.
 *
 * @param int   $id   Entry ID.
 * @param array $line kind and text, and for an answer to, subject and problem.
 * @return array The line.
 */
function add_talk( $id, array $line ) {
	$line += array(
		'id' => bin2hex( random_bytes( 6 ) ),
		'by' => get_current_user_id(),
		'at' => time(),
	);
	add_post_meta( $id, TALK, wp_slash( $line ) );
	delete_post_meta( $id, '_openplug_new' );
	return $line;
}

/**
 * Deletes a private note. An answer that has left stays.
 *
 * @param int    $id   Entry ID.
 * @param string $line ID of the line.
 * @return bool
 */
function delete_note( $id, $line ) {
	foreach ( talk( $id ) as $one ) {
		if ( $one['id'] === $line && 'note' === $one['kind'] ) {
			foreach ( get_post_meta( $id, TALK ) as $stored ) {
				if ( is_array( $stored ) && isset( $stored['id'] ) && $stored['id'] === $line ) {
					return delete_post_meta( $id, TALK, wp_slash( $stored ) );
				}
			}
		}
	}
	return false;
}

/**
 * Subject an answer starts from.
 *
 * @param \WP_Post $post Message.
 * @return string
 */
function answer_subject( $post ) {
	$form = get_post( $post->post_parent );
	$name = $form && FORM === $form->post_type && '' !== $form->post_title ? $form->post_title : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	/* translators: Subject of the answer to a message. %s: name of the form. */
	return sprintf( __( 'Re: %s', 'openplug-forms' ), $name );
}

/**
 * Where the visitor writes back: the mailbox that gets the messages of the form.
 *
 * @param \WP_Post $post Message.
 * @return string
 */
function answer_mailbox( $post ) {
	$form = get_post( $post->post_parent );
	$to   = $form && FORM === $form->post_type ? recipients( form_settings( $form->ID ), entry_rows( $post->ID ) ) : array();
	return $to ? $to[0] : (string) get_option( 'admin_email' );
}

/**
 * Answers a message by email. The answer stays with the message, also when it could not leave.
 *
 * @param \WP_Post $post    Message.
 * @param string   $text    Answer, plain text.
 * @param string   $subject Subject, empty for the usual one.
 * @return array|\WP_Error The line that was added: see talk().
 */
function answer_message( $post, $text, $subject = '' ) {
	$text = trim( sanitize_textarea_field( $text ) );
	$rows = entry_rows( $post->ID );
	$to   = visitor_email( $rows );
	if ( 'publish' !== $post->post_status ) {
		return new \WP_Error( 'openplug_not_here', __( 'This message is in spam or in the Trash: take it out of there, then answer.', 'openplug-forms' ), array( 'status' => 409 ) );
	}
	if ( '' === $to || ! is_email( $to ) ) {
		return new \WP_Error( 'openplug_no_address', __( 'Who wrote this left no email address.', 'openplug-forms' ), array( 'status' => 409 ) );
	}
	if ( '' === $text ) {
		return new \WP_Error( 'openplug_empty', __( 'Write the answer first.', 'openplug-forms' ), array( 'status' => 400 ) );
	}
	$subject = one_line( '' === trim( $subject ) ? answer_subject( $post ) : sanitize_text_field( $subject ) );
	// Two clicks: the same answer leaves once.
	$key    = 'openplug_forms_' . md5( 'answer' . wp_salt() . $post->ID . '|' . $subject . '|' . $text );
	$before = claim( $key );
	if ( '' !== $before ) {
		for ( $i = 0; 'sending' === $before && $i < 20; $i++ ) {
			usleep( 300000 );
			$before = progress( $key );
		}
		wp_cache_delete( $post->ID, 'post_meta' );
		$same = wp_list_filter( talk( $post->ID ), array( 'kind' => 'answer', 'text' => $text, 'subject' => $subject ) );
		return $same ? end( $same ) : new \WP_Error( 'openplug_busy', __( 'This answer is already leaving: look here again in a moment.', 'openplug-forms' ), array( 'status' => 409 ) );
	}
	$old     = in_site_language(
		function () use ( $post, $rows ) {
			/* translators: %s: date. */
			$old = array( 'title' => sprintf( __( 'What you wrote on %s', 'openplug-forms' ), wp_date( get_option( 'date_format' ), (int) get_post_timestamp( $post ) ) ), 'text' => '' );
			foreach ( $rows as $row ) {
				if ( '' !== row_text( $row ) && 'hidden' !== $row['type'] ) {
					$old['text'] .= $row['label'] . ': ' . row_text( $row ) . "\n";
				}
			}
			return $old;
		}
	);
	$mail = array(
		'to'          => $to,
		'subject'     => $subject,
		'message'     => $text . "\n\n--\n" . $old['title'] . "\n\n" . rtrim( $old['text'] ),
		'headers'     => array( 'Reply-To: ' . answer_mailbox( $post ) ),
		'attachments' => array(),
	);
	if ( settings()->get( 'tidy' ) ) {
		$mail['html'] = letter( '', '<div style="font-size:16px;line-height:1.6;color:#1e1e1e">' . make_clickable( nl2br( esc_html( $text ) ) ) . '</div><div style="margin:28px 0 0;padding:12px 16px;border-left:3px solid #e2e4e7;font-size:14px;line-height:1.5;color:#646970"><strong>' . esc_html( $old['title'] ) . '</strong><br>' . nl2br( esc_html( rtrim( $old['text'] ) ) ) . '</div>' );
	}
	$problem = send_mail( $mail );
	$line    = add_talk(
		$post->ID,
		array(
			'kind'    => 'answer',
			'text'    => $text,
			'to'      => $to,
			'subject' => $subject,
			'problem' => sanitize_text_field( $problem ),
		)
	);
	if ( '' === $problem ) {
		set_message_state( $post->ID, 'answered' );
		set_transient( $key, 'sent', MINUTE_IN_SECONDS );
	} else {
		delete_transient( $key );
	}
	return $line;
}

/**
 * What the visitor and the people of the site have written about a message, for a copy of the personal data.
 *
 * @param int $id Entry ID.
 * @return array[] name and value.
 */
function talk_items( $id ) {
	$items = array();
	foreach ( talk( $id ) as $line ) {
		$items[] = array(
			'name'  => 'note' === $line['kind'] ? __( 'Note', 'openplug-forms' ) : ( '' === $line['problem'] ? __( 'Answer sent', 'openplug-forms' ) : __( 'Answer that did not leave', 'openplug-forms' ) ),
			'value' => esc_html( wp_date( get_option( 'date_format' ), $line['at'] ) . ' · ' . $line['text'] ),
		);
	}
	return $items;
}

/**
 * Handles the boxes of the page of a message.
 */
function handle_talk() {
	$id   = isset( $_POST['entry'] ) ? absint( $_POST['entry'] ) : 0;
	$what = isset( $_POST['what'] ) ? sanitize_key( $_POST['what'] ) : '';
	check_admin_referer( 'openplug_forms_talk_' . $id );
	$post = get_post( $id );
	if ( ! $post || ENTRY !== $post->post_type || ! current_user_can( READERS ) || ! current_user_can( 'edit_post', $id ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-forms' ), '', array( 'response' => 403 ) );
	}
	$text  = isset( $_POST['text'] ) && is_string( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : '';
	$back  = array( 'view' => $id );
	$draft = 'openplug_forms_writing_' . get_current_user_id();
	if ( 'answer' === $what ) {
		$line = answer_message( $post, $text, isset( $_POST['subject'] ) && is_string( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '' );
		if ( is_wp_error( $line ) ) {
			settings()->finish( 'messages', esc_html( $line->get_error_message() ), 'error', $back );
		}
		if ( '' !== $line['problem'] ) {
			// The words come back in the box, to try again.
			set_transient( $draft, array( 'entry' => $id, 'text' => $text, 'subject' => $line['subject'] ), HOUR_IN_SECONDS );
			/* translators: %s: the reason, in the words of who sends the email. */
			settings()->finish( 'messages', esc_html( sprintf( __( 'Your answer did not leave: %s', 'openplug-forms' ), $line['problem'] ) . ' ' . mail_advice() ), 'error', $back );
		}
		delete_transient( $draft );
		/* translators: %s: email address. */
		settings()->finish( 'messages', esc_html( sprintf( __( 'Your answer has left for %s.', 'openplug-forms' ), $line['to'] ) ), 'success', $back );
	}
	if ( 'note' === $what ) {
		if ( '' === trim( $text ) ) {
			settings()->finish( 'messages', esc_html__( 'Write the note first.', 'openplug-forms' ), 'error', $back );
		}
		add_talk( $id, array( 'kind' => 'note', 'text' => trim( $text ) ) );
		settings()->finish( 'messages', esc_html__( 'Note added. Only who reads the messages here sees it.', 'openplug-forms' ), 'success', $back );
	}
	if ( 'forget' === $what ) {
		$done = delete_note( $id, isset( $_POST['line'] ) ? sanitize_key( $_POST['line'] ) : '' );
		settings()->finish( 'messages', esc_html( $done ? __( 'Note deleted.', 'openplug-forms' ) : __( 'This note is not there any more.', 'openplug-forms' ) ), $done ? 'success' : 'error', $back );
	}
	if ( 'retry' === $what ) {
		list( $done, $problem ) = retry_deliveries( 0, $id );
		$good = $done ? __( 'It has arrived.', 'openplug-forms' ) : __( 'There is nothing left to send.', 'openplug-forms' );
		settings()->finish( 'messages', esc_html( '' === $problem ? $good : $problem ), '' === $problem ? 'success' : 'error', $back );
	}
	if ( 'star' === $what ) {
		get_post_meta( $id, STAR, true ) ? delete_post_meta( $id, STAR ) : update_post_meta( $id, STAR, 1 );
	} elseif ( isset( state_names()[ $what ] ) ) {
		set_message_state( $id, $what );
	}
	wp_safe_redirect( settings()->url( 'messages', $back ) );
	exit;
}

/**
 * Prints the start of a small form of the page of a message.
 *
 * @param int    $id    Entry ID.
 * @param string $class Class.
 */
function open_talk( $id, $class = '' ) {
	echo '<form method="post" class="' . esc_attr( $class ) . '" action="' . esc_url( settings()->url( 'messages', array( 'view' => $id ) ) ) . '"><input type="hidden" name="opforms_do" value="talk"><input type="hidden" name="entry" value="' . (int) $id . '">';
	wp_nonce_field( 'openplug_forms_talk_' . $id, '_wpnonce', false );
}

/**
 * Name of who wrote a line.
 *
 * @param int $id User ID.
 * @return string
 */
function writer( $id ) {
	$user = $id ? get_userdata( $id ) : null;
	return $user ? $user->display_name : __( 'Somebody who is not here any more', 'openplug-forms' );
}

/**
 * Prints the star and how far a message is.
 *
 * @param \WP_Post $post Message.
 */
function render_state( $post ) {
	$now  = message_state( $post->ID );
	$star = (bool) get_post_meta( $post->ID, STAR, true );
	open_talk( $post->ID, 'opforms-state' );
	echo '<div class="opforms-switch" role="group" aria-label="' . esc_attr__( 'How far it is', 'openplug-forms' ) . '">';
	foreach ( state_names() as $state => $name ) {
		echo '<button type="submit" class="button" name="what" value="' . esc_attr( $state ) . '" aria-pressed="' . ( $state === $now ? 'true' : 'false' ) . '">' . esc_html( $name ) . '</button>';
	}
	echo '</div><button type="submit" class="button opforms-star" name="what" value="star" aria-pressed="' . ( $star ? 'true' : 'false' ) . '"><span aria-hidden="true">' . ( $star ? '★' : '☆' ) . '</span> ' . esc_html__( 'Star', 'openplug-forms' ) . '</button></form>';
}

/**
 * Prints the answers already sent, and the box to write one.
 *
 * @param \WP_Post $post    Message.
 * @param string   $visitor Address of the visitor.
 */
function render_answers( $post, $visitor ) {
	$answers = wp_list_filter( talk( $post->ID ), array( 'kind' => 'answer' ) );
	echo '<section class="card openplug-panel" id="opforms-answer"><div class="openplug-head"><h2>' . esc_html__( 'Answer', 'openplug-forms' ) . '</h2></div>';
	if ( $answers ) {
		echo '<ol class="opforms-talk">';
		foreach ( $answers as $line ) {
			echo '<li><p class="opforms-who"><strong>' . esc_html( writer( $line['by'] ) ) . '</strong> · ' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $line['at'] ) ) . '</p><p>' . nl2br( esc_html( $line['text'] ) ) . '</p>';
			if ( '' !== $line['problem'] ) {
				echo '<p><span class="openplug-mood openplug-bad">' . esc_html__( 'Did not leave', 'openplug-forms' ) . '</span> ' . esc_html( $line['problem'] ) . '</p>';
			}
			echo '</li>';
		}
		echo '</ol>';
	}
	echo '<div class="openplug-body">';
	if ( '' === $visitor ) {
		echo '<p>' . esc_html__( 'Who wrote this left no email address, so it cannot be answered from here.', 'openplug-forms' ) . '</p></div></section>';
		return;
	}
	$draft = get_transient( 'openplug_forms_writing_' . get_current_user_id() );
	$mine  = is_array( $draft ) && $draft['entry'] === $post->ID;
	$text  = $mine ? $draft['text'] : '';
	$usual = answer_subject( $post );
	$about = $mine && ! empty( $draft['subject'] ) ? $draft['subject'] : $usual;
	open_talk( $post->ID, 'opforms-write' );
	/* translators: %s: email address. */
	echo '<p><label for="opforms-text"><strong>' . esc_html( sprintf( __( 'Write to %s', 'openplug-forms' ), $visitor ) ) . '</strong></label><textarea id="opforms-text" name="text" rows="7" class="large-text" required aria-describedby="opforms-back">' . esc_textarea( $text ) . '</textarea></p>';
	if ( Ai::ready() ) {
		echo '<p>';
		Ai::button( ANSWER_IDEA, 'opforms-text', array( 'entry' => $post->ID ), __( 'Suggest an answer', 'openplug-forms' ) );
		echo ' <span class="description hide-if-no-js">' . esc_html__( 'Your AI receives what they wrote, without the fields for name, email, phone and address.', 'openplug-forms' ) . '</span></p>';
	}
	echo '<details class="opforms-subject"' . ( $about === $usual ? '' : ' open' ) . '><summary>' . esc_html__( 'Change the subject', 'openplug-forms' ) . '</summary><p><label for="opforms-subject">' . esc_html__( 'Subject', 'openplug-forms' ) . '</label><input type="text" class="large-text" id="opforms-subject" name="subject" maxlength="200" value="' . esc_attr( $about ) . '"></p></details>';
	/* translators: %s: email address. */
	echo '<p class="description" id="opforms-back">' . esc_html( sprintf( __( 'It leaves by email, with their message below it. If they write back, their email reaches %s: it does not appear here.', 'openplug-forms' ), answer_mailbox( $post ) ) ) . '</p>';
	echo '<p><button type="submit" name="what" value="answer" class="button button-primary">' . esc_html__( 'Send the answer', 'openplug-forms' ) . '</button> <a class="button" href="' . esc_url( 'mailto:' . $visitor . '?subject=' . rawurlencode( answer_subject( $post ) ), array( 'mailto' ) ) . '">' . esc_html__( 'Write from my mail program', 'openplug-forms' ) . '</a></p></form></div></section>';
}

/**
 * Prints the private notes, and the box to add one.
 *
 * @param \WP_Post $post Message.
 */
function render_notes( $post ) {
	echo '<section class="card openplug-panel"><div class="openplug-head"><h2>' . esc_html__( 'Private notes', 'openplug-forms' ) . '</h2><p>' . esc_html__( 'Visitors never see them.', 'openplug-forms' ) . '</p></div>';
	$notes = wp_list_filter( talk( $post->ID ), array( 'kind' => 'note' ) );
	if ( $notes ) {
		echo '<ol class="opforms-talk">';
		foreach ( $notes as $line ) {
			echo '<li><p class="opforms-who"><strong>' . esc_html( writer( $line['by'] ) ) . '</strong> · ' . esc_html( wp_date( get_option( 'date_format' ), $line['at'] ) ) . '</p><p>' . nl2br( esc_html( $line['text'] ) ) . '</p>';
			open_talk( $post->ID );
			echo '<input type="hidden" name="line" value="' . esc_attr( $line['id'] ) . '"><button type="submit" name="what" value="forget" class="button-link button-link-delete">' . esc_html__( 'Delete this note', 'openplug-forms' ) . '</button></form></li>';
		}
		echo '</ol>';
	}
	echo '<div class="openplug-body">';
	open_talk( $post->ID, 'opforms-write' );
	echo '<p><label class="screen-reader-text" for="opforms-note">' . esc_html__( 'New note', 'openplug-forms' ) . '</label><textarea id="opforms-note" name="text" rows="3" class="large-text" required placeholder="' . esc_attr__( 'Called back, waits for the measures…', 'openplug-forms' ) . '"></textarea></p><p><button type="submit" name="what" value="note" class="button">' . esc_html__( 'Add the note', 'openplug-forms' ) . '</button></p></form></div></section>';
}
