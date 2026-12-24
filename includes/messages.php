<?php
/**
 * The messages: the list, each one on its own page, and what can be done with them.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Lists a message can be in.
 *
 * @return array Name => title.
 */
function message_lists() {
	return array(
		''       => __( 'All', 'openplug-forms' ),
		'new'    => __( 'New', 'openplug-forms' ),
		'waiting' => __( 'To answer', 'openplug-forms' ),
		'answered' => __( 'Answered', 'openplug-forms' ),
		'closed' => __( 'Closed', 'openplug-forms' ),
		'star'   => __( 'With a star', 'openplug-forms' ),
		'unsent' => __( 'Email not sent', 'openplug-forms' ),
		'spam'   => __( 'Spam', 'openplug-forms' ),
		'trash'  => __( 'Trash', 'openplug-forms' ),
	);
}

/**
 * What the address of the page asks to see.
 *
 * @return array status and form.
 */
function asked_messages() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
	$form   = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
	// phpcs:enable
	return array(
		'status' => isset( message_lists()[ $status ] ) ? $status : '',
		'form'   => $form,
	);
}

/**
 * Address of the list being seen.
 *
 * @param array $ask What asked_messages() returns.
 * @return string
 */
function messages_url( array $ask ) {
	return settings()->url( 'messages', array_filter( $ask ) );
}

/**
 * Does something to some entries.
 *
 * @param string $what read, waiting, answered, closed, star, unstar, spam, ham, send, trash, untrash or delete.
 * @param int[]  $ids  Entry IDs.
 * @return int How many changed.
 */
function change_entries( $what, array $ids ) {
	$done = 0;
	foreach ( $ids as $id ) {
		if ( ENTRY !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			continue;
		}
		if ( 'read' === $what ) {
			$done += (int) delete_post_meta( $id, '_openplug_new' );
		} elseif ( isset( state_names()[ $what ] ) && 'publish' === get_post_status( $id ) ) {
			$done += (int) set_message_state( $id, $what );
		} elseif ( 'star' === $what || 'unstar' === $what ) {
			$done += (int) ( 'star' === $what ? update_post_meta( $id, STAR, 1 ) : delete_post_meta( $id, STAR ) );
		} elseif ( 'spam' === $what && 'publish' === get_post_status( $id ) ) {
			delete_post_meta( $id, '_openplug_new' );
			update_post_meta( $id, '_openplug_spam_since', time() );
			$done += wp_update_post( array( 'ID' => $id, 'post_status' => SPAM ) ) ? 1 : 0;
		} elseif ( 'ham' === $what ) {
			$done += (int) not_spam( $id );
		} elseif ( 'send' === $what && 'publish' === get_post_status( $id ) ) {
			$done += '' === notify_again( $id ) ? 1 : 0;
		} elseif ( ! current_user_can( 'delete_post', $id ) ) {
			continue;
		} elseif ( 'trash' === $what && 'trash' !== get_post_status( $id ) ) {
			// Without days in the Trash, WordPress would delete at once. Nobody is told that here.
			$done += EMPTY_TRASH_DAYS && wp_trash_post( $id ) ? 1 : 0;
		} elseif ( 'untrash' === $what && 'trash' === get_post_status( $id ) ) {
			$done += wp_untrash_post( $id ) ? 1 : 0;
		} elseif ( 'delete' === $what && ( in_array( get_post_status( $id ), array( 'trash', SPAM ), true ) || ! EMPTY_TRASH_DAYS ) ) {
			$done += wp_delete_post( $id, true ) ? 1 : 0;
		}
	}
	return $done;
}

/**
 * Messages just taken out of Spam whose email did not leave.
 *
 * @param string $what Action.
 * @param int[]  $ids  Entry IDs.
 * @return int
 */
function count_unsent( $what, array $ids ) {
	$lost = 0;
	foreach ( 'ham' === $what ? $ids : array() as $id ) {
		$lost += 'publish' === get_post_status( $id ) && get_post_meta( $id, '_openplug_mail_problem', true ) ? 1 : 0;
	}
	return $lost;
}

/**
 * Handles what is asked in the lists of the messages and of the forms.
 */
function handle_lists() {
	require_once __DIR__ . '/list.php';
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified by bulk_request().
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';
	$view = isset( $_GET['from'] ) && 'view' === $_GET['from'];
	// phpcs:enable
	$forms = 'forms' === $tab;
	$asked = Listing::asked( $forms ? MAKERS : READERS );
	if ( ! $asked ) {
		return;
	}
	list( $what, $ids ) = $asked;
	if ( $forms ) {
		change_forms( $what, $ids );
	}
	if ( ! in_array( $what, array( 'read', 'waiting', 'answered', 'closed', 'star', 'unstar', 'spam', 'ham', 'send', 'trash', 'untrash', 'delete' ), true ) ) {
		return;
	}
	$done = change_entries( $what, $ids );
	$back = array(
		'trash'   => 'back',
		'untrash' => 'trash',
		'spam'    => 'not_spam',
		'star'    => 'unstar',
		'unstar'  => 'star',
	);
	if ( $done && 'read' !== $what && 'send' !== $what ) {
		// Out of Spam an email leaves: that one does not go back by itself.
		isset( $back[ $what ] ) && 'spam' !== $what ? History::way( 'openplug-forms/sort-messages', array( 'ids' => array_map( 'intval', array_values( $ids ) ), 'as' => $back[ $what ] ) ) : History::way();
	}
	$lost = count_unsent( $what, $ids );
	$args = array_filter( asked_messages() );
	if ( $view && 'send' === $what ) {
		$args = array( 'view' => reset( $ids ) );
	}
	settings()->finish( 'messages', esc_html( what_happened( $what, $done, count( $ids ), $lost ) ), $lost || $done < count( $ids ) ? 'warning' : 'success', $args );
}

/**
 * Says what happened to the messages.
 *
 * @param string $what  Action.
 * @param int    $done  How many changed.
 * @param int    $asked How many were chosen.
 * @param int    $lost  How many left Spam without an email.
 * @return string
 */
function what_happened( $what, $done, $asked, $lost ) {
	$texts = array(
		/* translators: %s: number of messages. */
		'read'    => _n( '%s message marked as read.', '%s messages marked as read.', $done, 'openplug-forms' ),
		/* translators: %s: number of messages. */
		'waiting' => _n( '%s message is to answer again.', '%s messages are to answer again.', $done, 'openplug-forms' ),
		/* translators: %s: number of messages. */
		'answered' => _n( '%s message marked as answered.', '%s messages marked as answered.', $done, 'openplug-forms' ),
		/* translators: %s: number of messages. */
		'closed'  => _n( '%s message closed.', '%s messages closed.', $done, 'openplug-forms' ),
		/* translators: %s: number of messages. */
		'star'    => _n( '%s message has a star now.', '%s messages have a star now.', $done, 'openplug-forms' ),
		/* translators: %s: number of messages. */
		'unstar'  => _n( '%s message has no star any more.', '%s messages have no star any more.', $done, 'openplug-forms' ),
		/* translators: %s: number of messages. */
		'spam'    => _n( '%s message moved to Spam.', '%s messages moved to Spam.', $done, 'openplug-forms' ),
		/* translators: %s: number of messages. */
		'ham'     => $lost ? _n( '%s message taken out of Spam, but its email could not be sent. Open the message to read why.', '%s messages taken out of Spam, but not every email could be sent. Open the messages to read why.', $done, 'openplug-forms' ) : _n( '%s message taken out of Spam and sent to you by email.', '%s messages taken out of Spam and sent to you by email.', $done, 'openplug-forms' ),
		/* translators: %s: number of messages. */
		'send'    => _n( '%s message sent again by email.', '%s messages sent again by email.', $done, 'openplug-forms' ),
		/* translators: %s: number of messages. */
		'trash'   => _n( '%s message moved to the Trash. You can take it back from there.', '%s messages moved to the Trash. You can take them back from there.', $done, 'openplug-forms' ),
		/* translators: %s: number of messages. */
		'untrash' => _n( '%s message taken back from the Trash.', '%s messages taken back from the Trash.', $done, 'openplug-forms' ),
		/* translators: %s: number of messages. */
		'delete'  => _n( '%s message deleted for good.', '%s messages deleted for good.', $done, 'openplug-forms' ),
	);
	if ( 'send' === $what && ! $done ) {
		return 1 === $asked ? __( 'The email could not be sent. The reason is on this page, under Email.', 'openplug-forms' ) : __( 'The emails could not be sent. Open a message to read why.', 'openplug-forms' );
	}
	$text = sprintf( $texts[ $what ], number_format_i18n( $done ) );
	if ( $done < $asked && in_array( $what, array( 'spam', 'ham', 'send', 'trash', 'untrash', 'delete' ), true ) ) {
		/* translators: %s: number of messages. */
		$text .= ' ' . sprintf( _n( 'Nothing changed for %s message.', 'Nothing changed for %s messages.', $asked - $done, 'openplug-forms' ), number_format_i18n( $asked - $done ) );
	}
	return $text;
}

/**
 * Moves forms to the Trash, back, or away for good.
 *
 * @param string $what trash, restore or delete.
 * @param int[]  $ids  Form IDs.
 */
function change_forms( $what, array $ids ) {
	$done = 0;
	foreach ( $ids as $id ) {
		if ( FORM === get_post_type( $id ) && current_user_can( 'delete_post', $id ) ) {
			if ( 'trash' === $what ) {
				$done += wp_trash_post( $id ) ? 1 : 0;
			} elseif ( 'restore' === $what && 'trash' === get_post_status( $id ) ) {
				// As it was before: a form on a page must work again at once.
				$before = (string) get_post_meta( $id, '_wp_trash_meta_status', true );
				$done  += wp_untrash_post( $id ) ? 1 : 0;
				if ( 'publish' === $before && current_user_can( 'publish_pages' ) ) {
					wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
				}
			} elseif ( 'delete' === $what && 'trash' === get_post_status( $id ) ) {
				$done += wp_delete_post( $id, true ) ? 1 : 0;
			}
		}
	}
	if ( $done ) {
		$names = array();
		foreach ( $ids as $id ) {
			$names[ 'form-' . $id ] = (string) get_the_title( $id );
			'delete' === $what ? History::way() : History::way(
				'openplug-forms/move-form',
				array(
					'id' => (int) $id,
					'to' => 'trash' === $what ? 'back' : 'trash',
				),
				array(),
				$names
			);
		}
	}
	$texts = array(
		'trash'   => __( 'The form is in the Trash. You can take it back from there, and its messages stay.', 'openplug-forms' ),
		'restore' => __( 'The form is back, on the pages where it was too.', 'openplug-forms' ),
		'delete'  => __( 'The form is deleted for good. Its messages stay.', 'openplug-forms' ),
	);
	if ( isset( $texts[ $what ] ) ) {
		settings()->finish( 'forms', esc_html( $done ? $texts[ $what ] : __( 'Nothing changed: you may not be allowed to do this.', 'openplug-forms' ) ), $done ? 'success' : 'error', 'delete' === $what && wp_count_posts( FORM )->trash ? array( 'status' => 'trash' ) : array() );
	}
}

/**
 * Reads the messages of a list.
 *
 * @param array $ask   What asked_messages() returns.
 * @param array $query search, limit and offset.
 * @return array The messages, and how many there are.
 */
function read_messages( array $ask, array $query ) {
	global $wpdb;
	$where = messages_where( '' === $ask['status'] ? 'all' : $ask['status'], $ask['form'] );
	foreach ( array_slice( preg_split( '/\s+/', $query['search'], -1, PREG_SPLIT_NO_EMPTY ), 0, 10 ) as $term ) {
		// The text is kept as JSON, where some letters are written in another way.
		$where .= $wpdb->prepare( ' AND (p.post_title LIKE %s OR p.post_content LIKE %s)', '%' . $wpdb->esc_like( $term ) . '%', '%' . $wpdb->esc_like( substr( to_json( $term ), 1, -1 ) ) . '%' );
	}
	// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB -- Prepared above and by messages_where().
	$posts = $wpdb->get_results( "SELECT p.* FROM {$wpdb->posts} p WHERE $where ORDER BY p.post_date DESC, p.ID DESC " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $query['limit'], $query['offset'] ) );
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE $where" );
	// phpcs:enable
	$items = array();
	foreach ( $posts as $row ) {
		$items[] = new \WP_Post( $row );
	}
	update_postmeta_cache( wp_list_pluck( $items, 'ID' ) );
	return array( $items, $total );
}

/**
 * Prints the messages, or one of them.
 */
function render_messages() {
	require_once __DIR__ . '/list.php';
	$view = isset( $_GET['view'] ) ? absint( $_GET['view'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	if ( $view && ENTRY === get_post_type( $view ) && current_user_can( 'edit_post', $view ) ) {
		render_message( get_post( $view ) );
		return;
	}
	if ( $view ) {
		wp_admin_notice( esc_html__( 'This message is not there any more: somebody deleted it, or it was too old.', 'openplug-forms' ), array( 'type' => 'warning' ) );
	}
	$ask = asked_messages();
	if ( ! has_forms() && ! count_messages( 'all' ) && ! count_messages( 'spam' ) ) {
		render_start( '' ); // On a new site there is one thing to do.
		return;
	}
	if ( ! array_filter( $ask ) && ! isset( $_GET['s'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		render_status();
		render_month();
	}
	if ( ! settings()->get( 'store' ) ) {
		wp_admin_notice( esc_html__( 'New messages are not kept here: they only leave by email.', 'openplug-forms' ) . ( current_user_can( 'manage_options' ) ? ' <a href="' . esc_url( settings()->url( 'settings' ) ) . '#openplug-group-1">' . esc_html__( 'Keep them', 'openplug-forms' ) . '</a>' : '' ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
	}
	$pills = render_message_bar( $ask );
	if ( 'spam' === $ask['status'] ) {
		/* translators: %s: number of days. */
		echo '<p class="opforms-note">' . esc_html( sprintf( __( 'These messages looked like spam, so you got no email about them. They are deleted after %s days. Is one of them real? Choose “Not spam”: it is sent to you, too.', 'openplug-forms' ), number_format_i18n( SPAM_DAYS ) ) ) . '</p>';
	}
	$empty = array(
		''       => __( 'No messages yet. They arrive here when somebody fills in a form.', 'openplug-forms' ),
		'new'    => __( 'You have read them all.', 'openplug-forms' ),
		'waiting' => __( 'Nobody waits for an answer.', 'openplug-forms' ),
		'answered' => __( 'No answered messages.', 'openplug-forms' ),
		'closed' => __( 'No closed messages.', 'openplug-forms' ),
		'star'   => __( 'No message with a star. Open one to give it a star.', 'openplug-forms' ),
		'unsent' => __( 'Every email left.', 'openplug-forms' ),
		'spam'   => __( 'Nothing looked like spam.', 'openplug-forms' ),
		'trash'  => __( 'The Trash is empty.', 'openplug-forms' ),
	);
	$bulk  = array(
		''      => array( 'read' => __( 'Mark as read', 'openplug-forms' ), 'answered' => __( 'Mark as answered', 'openplug-forms' ), 'closed' => __( 'Close', 'openplug-forms' ), 'star' => __( 'Give a star', 'openplug-forms' ), 'unstar' => __( 'Take the star away', 'openplug-forms' ), 'send' => __( 'Send again by email', 'openplug-forms' ), 'spam' => __( 'It is spam', 'openplug-forms' ), 'trash' => __( 'Move to Trash', 'openplug-forms' ) ),
		'spam'  => array( 'ham' => __( 'Not spam', 'openplug-forms' ), 'delete' => __( 'Delete for good', 'openplug-forms' ) ),
		'trash' => array( 'untrash' => __( 'Take back', 'openplug-forms' ), 'delete' => __( 'Delete for good', 'openplug-forms' ) ),
	);
	$url   = messages_url( $ask );
	$table = new Listing(
		array(
			'url'     => $url,
			'columns' => array(
				'from' => __( 'From', 'openplug-forms' ),
				'text' => __( 'Message', 'openplug-forms' ),
				'form' => __( 'Form', 'openplug-forms' ),
				'date' => __( 'Received', 'openplug-forms' ),
			),
			'search'  => true,
			'views'   => $pills,
			'bulk'    => isset( $bulk[ $ask['status'] ] ) ? $bulk[ $ask['status'] ] : $bulk[''],
			'empty'   => empty( $_GET['s'] ) ? $empty[ $ask['status'] ] : __( 'No message with these words.', 'openplug-forms' ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'read'    => function ( $query ) use ( $ask ) {
				return read_messages( $ask, $query );
			},
			'cell'    => function ( $post, $column ) use ( $url ) {
				return message_cell( $post, $column, $url );
			},
		)
	);
	$table->show();
}

/**
 * Prints what is above the list: the lists, the form, the export.
 *
 * @param array $ask What asked_messages() returns.
 */
function render_message_bar( array $ask ) {
	$forms = get_posts( array( 'post_type' => FORM, 'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future', 'trash' ), 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC' ) );
	echo '<div class="openplug-bar"><h2>' . esc_html__( 'Your messages', 'openplug-forms' ) . '</h2><div class="openplug-buttons">';
	if ( count( $forms ) > 1 || $ask['form'] ) {
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="openplug-forms"><input type="hidden" name="tab" value="messages">' . ( '' === $ask['status'] ? '' : '<input type="hidden" name="status" value="' . esc_attr( $ask['status'] ) . '">' ) . '<label class="screen-reader-text" for="opforms-form">' . esc_html__( 'Messages of', 'openplug-forms' ) . '</label><select name="form" id="opforms-form" data-opforms-go><option value="0">' . esc_html__( 'All forms', 'openplug-forms' ) . '</option>';
		foreach ( $forms as $form ) {
			echo '<option value="' . (int) $form->ID . '"' . selected( $ask['form'], $form->ID, false ) . '>' . esc_html( '' !== $form->post_title ? $form->post_title : __( '(no name)', 'openplug-forms' ) ) . '</option>';
		}
		echo '</select> <button type="submit" class="button hide-if-js">' . esc_html__( 'Show', 'openplug-forms' ) . '</button></form>';
	}
	if ( count_messages( 'all', $ask['form'] ) ) {
		echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=openplug_forms_export&form=' . $ask['form'] ), 'openplug_forms_export' ) ) . '">' . esc_html__( 'Download as a spreadsheet', 'openplug-forms' ) . '</a>';
	}
	echo '</div></div>';
	$pills = '';
	foreach ( message_lists() as $list => $title ) {
		$count = count_messages( '' === $list ? 'all' : $list, $ask['form'] );
		// A list that is empty is only in the way.
		if ( $count || '' === $list || $list === $ask['status'] ) {
			$pills .= '<li><a href="' . esc_url( messages_url( array( 'status' => $list ) + $ask ) ) . '"' . ( $list === $ask['status'] ? ' aria-current="page"' : '' ) . '>' . esc_html( $title ) . ' <span>' . esc_html( number_format_i18n( $count ) ) . '</span></a></li>';
		}
	}
	return '<ul class="openplug-pills">' . $pills . '</ul>';
}

/**
 * What can be done with a message, as links.
 *
 * @param \WP_Post $post Message.
 * @param string   $url  Address of the list.
 * @return string[]
 */
function message_actions( $post, $url ) {
	$words = array(
		'read'    => __( 'Mark as read', 'openplug-forms' ),
		'ham'     => __( 'Not spam', 'openplug-forms' ),
		'untrash' => __( 'Take back', 'openplug-forms' ),
		'spam'    => __( 'It is spam', 'openplug-forms' ),
		'trash'   => __( 'Trash', 'openplug-forms' ),
		'delete'  => __( 'Delete for good', 'openplug-forms' ),
	);
	if ( 'trash' === $post->post_status ) {
		$can = array( 'untrash', 'delete' );
	} elseif ( SPAM === $post->post_status ) {
		$can = array( 'ham', 'delete' );
	} else {
		$can = array_merge( get_post_meta( $post->ID, '_openplug_new', true ) ? array( 'read' ) : array(), array( 'spam', EMPTY_TRASH_DAYS ? 'trash' : 'delete' ) );
	}
	$links = array();
	foreach ( $can as $what ) {
		$ask            = 'delete' === $what ? ' class="submitdelete" data-openplug-confirm="' . esc_attr__( 'Delete this message for good? It cannot be brought back, nor can its files.', 'openplug-forms' ) . '" data-openplug-yes="' . esc_attr__( 'Delete', 'openplug-forms' ) . '"' : ( 'trash' === $what ? ' class="submitdelete"' : '' );
		$links[ $what ] = '<a' . $ask . ' href="' . esc_url( Listing::action( $url, $what, $post->ID ) ) . '">' . esc_html( $words[ $what ] ) . '</a>';
	}
	return $links;
}

/**
 * Prints a cell of the list of the messages.
 *
 * @param \WP_Post $post   Message.
 * @param string   $column Column.
 * @param string   $url    Address of the list.
 * @return string|array HTML, with the actions for the first column.
 */
function message_cell( $post, $column, $url ) {
	$open = message_url( $post->ID );
	if ( 'from' === $column ) {
		$tags  = get_post_meta( $post->ID, STAR, true ) ? ' <span class="opforms-starred" role="img" aria-label="' . esc_attr__( 'With a star', 'openplug-forms' ) . '">★</span>' : '';
		$state = message_state( $post->ID );
		if ( get_post_meta( $post->ID, '_openplug_new', true ) ) {
			$tags .= ' <span class="openplug-tag openplug-good">' . esc_html__( 'New', 'openplug-forms' ) . '</span>';
		} elseif ( 'waiting' !== $state ) {
			$tags .= ' <span class="openplug-tag">' . esc_html( state_names()[ $state ] ) . '</span>';
		}
		if ( 'publish' === $post->post_status && get_post_meta( $post->ID, '_openplug_mail_problem', true ) ) {
			$tags .= ' <span class="openplug-tag openplug-bad">' . esc_html__( 'Email not sent', 'openplug-forms' ) . '</span>';
		}
		return array( '<strong><a class="row-title" href="' . esc_url( $open ) . '">' . esc_html( $post->post_title ) . '</a></strong>' . $tags, message_actions( $post, $url ) );
	}
	if ( 'text' === $column ) {
		$words = '';
		foreach ( entry_rows( $post->ID ) as $row ) {
			$text = row_text( $row );
			// The first long answer says more than the others.
			if ( 'textarea' === $row['type'] && '' !== $text ) {
				$words = $text;
				break;
			}
			$words .= '' === $text || $text === $post->post_title || 'checkbox' === $row['type'] ? '' : ( '' === $words ? '' : ' · ' ) . $text;
		}
		return '' === $words ? '&mdash;' : '<a class="opforms-words" href="' . esc_url( $open ) . '" tabindex="-1">' . esc_html( wp_html_excerpt( $words, 140, '…' ) ) . '</a>';
	}
	if ( 'form' === $column ) {
		return esc_html( form_title( $post->post_parent ) );
	}
	$time = (int) get_post_timestamp( $post );
	/* translators: %s: how long ago, such as 5 minutes. */
	$when = time() - $time < DAY_IN_SECONDS ? sprintf( __( '%s ago', 'openplug-forms' ), human_time_diff( $time ) ) : wp_date( get_option( 'date_format' ), $time );
	return '<time datetime="' . esc_attr( wp_date( 'c', $time ) ) . '" title="' . esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ) . '">' . esc_html( $when ) . '</time>';
}

/**
 * Prints one message.
 *
 * @param \WP_Post $post Message.
 */
function render_message( $post ) {
	$rows    = entry_rows( $post->ID );
	$visitor = visitor_email( $rows );
	$list    = SPAM === $post->post_status ? 'spam' : ( 'trash' === $post->post_status ? 'trash' : '' );
	$url     = messages_url( array( 'status' => $list ) );
	$form    = form_title( $post->post_parent );
	$time    = (int) get_post_timestamp( $post );
	echo '<p class="opforms-back"><a href="' . esc_url( $url ) . '">' . ( is_rtl() ? '&rarr;' : '&larr;' ) . ' ' . esc_html__( 'All messages', 'openplug-forms' ) . '</a></p>';
	echo '<div class="opforms-two is-wide-first"><div class="opforms-side"><section class="card openplug-panel"><div class="openplug-head opforms-bar"><div><h2>' . esc_html( $post->post_title ) . '</h2><p>' . esc_html( $form . ' · ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ) . '</p></div>';
	$live = 'publish' === $post->post_status;
	if ( $live ) {
		render_state( $post );
	}
	echo '</div><dl class="opforms-rows">';
	foreach ( $rows as $name => $row ) {
		$text = row_text( $row );
		$html = row_html( $row, SPAM !== $post->post_status );
		$files = '';
		foreach ( row_files( $row ) as $place => $file ) {
			$there   = is_file( $file['path'] );
			$address = wp_nonce_url( admin_url( 'admin-post.php?action=openplug_forms_file&entry=' . $post->ID . '&field=' . rawurlencode( $name ) . '&place=' . $place ), 'openplug_forms_file' );
			$look    = SPAM !== $post->post_status && '' !== picture_kind( $file['path'] ) ? '<img src="' . esc_url( $address . '&show=1' ) . '" alt="" loading="lazy">' : '';
			$files  .= $there ? '<a class="opforms-file' . ( '' === $look ? '' : ' is-picture' ) . '" href="' . esc_url( $address ) . '">' . $look . '<span>' . esc_html( $file['title'] ) . '</span></a>' : '<span class="opforms-file">' . esc_html( $file['title'] ) . '</span>';
		}
		if ( '' !== $files ) {
			$html = ( 'signature' === $row['type'] ? $html : '' ) . '<div class="opforms-files">' . $files . '</div>';
		}
		echo '<div><dt>' . esc_html( $row['label'] ) . '</dt><dd>' . ( '' === $text ? '&mdash;' : $html ) . '</dd></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by row_html() and above.
	}
	echo '</dl></section>';
	if ( $live ) {
		render_answers( $post, $visitor );
	}
	echo '</div><div class="opforms-side">';
	if ( $live ) {
		render_notes( $post );
	}
	echo '<section class="card openplug-panel"><div class="openplug-body">';
	$page = (string) get_post_meta( $post->ID, '_openplug_page', true );
	if ( '' !== $page ) {
		echo '<p><strong>' . esc_html__( 'Written on', 'openplug-forms' ) . '</strong><br><a href="' . esc_url( $page ) . '">' . esc_html( urldecode( (string) wp_make_link_relative( $page ) ) ) . '</a></p>';
	}
	if ( SPAM === $post->post_status ) {
		echo '<p>' . esc_html__( 'This message looked like spam: you got no email about it.', 'openplug-forms' ) . '</p>';
	} elseif ( 'publish' === $post->post_status ) {
		$problem = (string) get_post_meta( $post->ID, '_openplug_mail_problem', true );
		$to      = (string) get_post_meta( $post->ID, '_openplug_to', true );
		echo '<p><strong>' . esc_html__( 'Email', 'openplug-forms' ) . '</strong><br>';
		if ( '' !== $problem ) {
			echo '<span class="openplug-mood openplug-bad">' . esc_html__( 'Not sent', 'openplug-forms' ) . '</span><br>' . esc_html( $problem ) . '</p><p>' . esc_html( mail_advice() );
		} else {
			/* translators: %s: email addresses. */
			echo '<span class="openplug-mood openplug-good">' . esc_html( '' === $to ? __( 'Sent', 'openplug-forms' ) : sprintf( __( 'Sent to %s', 'openplug-forms' ), $to ) ) . '</span>';
		}
		echo '</p><p><a class="button" href="' . esc_url( Listing::action( add_query_arg( 'from', 'view', $url ), 'send', $post->ID ) ) . '">' . esc_html__( 'Send again', 'openplug-forms' ) . '</a></p>';
	}
	if ( $live ) {
		render_deliveries( $post );
	}
	$links = message_actions( $post, $url );
	unset( $links['read'] );
	echo '<p class="opforms-actions">' . wp_kses_post( implode( ' ', $links ) ) . '</p></div></section></div></div>';
}
