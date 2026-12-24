<?php
/**
 * Keeps the messages, and deletes them when it is time.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

add_action( 'init', __NAMESPACE__ . '\\register_spam_status' );
add_filter( 'wp_untrash_post_status', __NAMESPACE__ . '\\untrash_status', 10, 3 );
add_action( 'before_delete_post', __NAMESPACE__ . '\\delete_files' );
add_action( 'init', __NAMESPACE__ . '\\schedule_cleaning' );
add_action( 'openplug_forms_daily', __NAMESPACE__ . '\\delete_old_entries' );
add_filter( 'wp_privacy_personal_data_exporters', __NAMESPACE__ . '\\register_exporter' );
add_filter( 'wp_privacy_personal_data_erasers', __NAMESPACE__ . '\\register_eraser' );

/** Days a message stays in Spam. */
const SPAM_DAYS = 30;

/**
 * Registers the status of the messages that look like spam.
 */
function register_spam_status() {
	register_post_status(
		SPAM,
		array(
			'label'                     => __( 'Spam', 'openplug-forms' ),
			'public'                    => false,
			'internal'                  => false,
			'protected'                 => true,
			'exclude_from_search'       => true,
			'show_in_admin_all_list'    => false,
			'show_in_admin_status_list' => true,
			/* translators: %s: number of messages. */
			'label_count'               => _n_noop( 'Spam <span class="count">(%s)</span>', 'Spam <span class="count">(%s)</span>', 'openplug-forms' ),
		)
	);
}

/**
 * An entry back from the Trash is an entry again, not a draft.
 *
 * @param string $status   Status WordPress would give.
 * @param int    $id       Post ID.
 * @param string $previous Status before the Trash.
 * @return string
 */
function untrash_status( $status, $id, $previous ) {
	return ENTRY === get_post_type( $id ) ? $previous : $status;
}

/**
 * Marks an entry with the outcome of its notification.
 *
 * @param int    $id      Entry ID.
 * @param string $problem Problem, empty if the message left.
 */
function remember_mail( $id, $problem ) {
	if ( '' === $problem ) {
		delete_post_meta( $id, '_openplug_mail_problem' );
	} else {
		update_post_meta( $id, '_openplug_mail_problem', wp_slash( sanitize_text_field( $problem ) ) );
	}
}

/**
 * Condition of a list of messages, for the database.
 *
 * @param string $which all, new, waiting, answered, closed, star, unsent, spam or trash.
 * @param int    $form  Form ID, 0 for all.
 * @param int    $days  Only of the last days, 0 for all.
 * @return string SQL, with the posts called p.
 */
function messages_where( $which, $form = 0, $days = 0 ) {
	global $wpdb;
	$has = function ( $key ) use ( $wpdb ) {
		return $wpdb->prepare( " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = %s)", $key ); // phpcs:ignore WordPress.DB
	};
	$sql = $wpdb->prepare( 'p.post_type = %s', ENTRY );
	if ( 'spam' === $which || 'trash' === $which ) {
		$sql .= $wpdb->prepare( ' AND p.post_status = %s', 'spam' === $which ? SPAM : 'trash' );
	} else {
		$sql .= $wpdb->prepare( " AND p.post_status NOT IN (%s, 'trash', 'auto-draft')", SPAM );
		$sql .= 'new' === $which || 'unsent' === $which ? $has( '_openplug_new' ) : '';
		// Who has read it on the site knows about it.
		$sql .= 'unsent' === $which ? $has( '_openplug_mail_problem' ) : '';
		$sql .= 'star' === $which ? $has( STAR ) : '';
		$sql .= 'waiting' === $which ? str_replace( ' AND EXISTS', ' AND NOT EXISTS', $has( STATE ) ) : '';
		// phpcs:ignore WordPress.DB
		$sql .= 'answered' === $which || 'closed' === $which ? $wpdb->prepare( " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = %s)", STATE, $which ) : '';
	}
	$sql .= $form ? $wpdb->prepare( ' AND p.post_parent = %d', $form ) : '';
	return $sql . ( $days ? $wpdb->prepare( ' AND p.post_date_gmt >= %s', gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) : '' );
}

/**
 * How many messages there are.
 *
 * @param string $which all, new, unsent, spam or trash.
 * @param int    $form  Form ID, 0 for all.
 * @param int    $days  Only of the last days, 0 for all.
 * @return int
 */
function count_messages( $which, $form = 0, $days = 0 ) {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE " . messages_where( $which, $form, $days ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB -- Prepared by messages_where().
}

/**
 * Address of a message in the dashboard.
 *
 * @param int $id Entry ID.
 * @return string
 */
function message_url( $id ) {
	return admin_url( 'admin.php?page=openplug-forms&tab=messages&view=' . (int) $id );
}

/**
 * Takes a message out of Spam and sends the notification it never had.
 *
 * @param int $id Entry ID.
 * @return bool
 */
function not_spam( $id ) {
	if ( SPAM !== get_post_status( $id ) || ! wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ) ) {
		return false;
	}
	delete_post_meta( $id, '_openplug_spam_since' );
	update_post_meta( $id, '_openplug_new', 1 );
	notify_again( $id );
	return true;
}

/**
 * Text of an entry, written so that WordPress filters for HTML find nothing to change.
 *
 * @param mixed $data Fields.
 * @return string
 */
function to_json( $data ) {
	return (string) wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE );
}

/**
 * Saves an entry.
 *
 * @param int     $form Form ID.
 * @param array[] $rows Fields.
 * @param string  $page   Page with the form.
 * @param string  $status publish, or SPAM.
 * @return int Entry ID, or 0.
 */
function store_entry( $form, array $rows, $page, $status = 'publish' ) {
	$title  = '';
	$emails = array();
	$noname = in_site_language(
		function () {
			return __( '(no name)', 'openplug-forms' );
		}
	);
	foreach ( $rows as $row ) {
		$text = row_text( $row );
		if ( '' === $title && '' !== $text && in_array( $row['type'], array( 'text', 'email', 'tel' ), true ) ) {
			$title = $text;
		}
		if ( 'email' === $row['type'] && '' !== $text ) {
			$emails[] = strtolower( $text );
		}
	}
	$json = to_json( $rows );
	$id   = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => ENTRY,
				'post_status'  => $status,
				'post_title'   => mb_substr( '' !== $title ? $title : $noname, 0, 200 ),
				// From the title, WordPress would try "name-2", "name-3" and so on, one by one, among all the entries.
				'post_name'    => bin2hex( random_bytes( 10 ) ),
				'post_content' => $json,
				'post_parent'  => $form,
				'post_author'  => 0,
			)
		)
	);
	if ( ! $id ) {
		return 0;
	}
	if ( $page ) {
		add_post_meta( $id, '_openplug_page', esc_url_raw( $page ) );
	}
	if ( SPAM !== $status ) {
		add_post_meta( $id, '_openplug_new', 1 );
	}
	foreach ( array_unique( $emails ) as $email ) {
		add_post_meta( $id, '_openplug_email', $email );
	}
	return $id;
}

/**
 * Fields of an entry.
 *
 * @param int $id Entry ID.
 * @return array[]
 */
function entry_rows( $id ) {
	$rows = json_decode( (string) get_post_field( 'post_content', $id, 'raw' ), true );
	return is_array( $rows ) ? $rows : array();
}

/**
 * Deletes the files of an entry together with it.
 *
 * @param int $id Post ID.
 */
function delete_files( $id ) {
	if ( ENTRY !== get_post_type( $id ) ) {
		return;
	}
	if ( get_post_meta( $id, '_openplug_sent', true ) ) {
		drop_deliveries( $id );
	}
	foreach ( entry_rows( $id ) as $row ) {
		foreach ( row_files( $row ) as $file ) {
			wp_delete_file( $file['path'] );
		}
	}
}

/**
 * Plans the daily cleaning where it is missing: in a network, activation reaches only one site.
 */
function schedule_cleaning() {
	if ( ! wp_next_scheduled( 'openplug_forms_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'openplug_forms_daily' );
	}
}

/**
 * Deletes old spam, and the entries older than the limit in the settings.
 */
function delete_old_entries() {
	// A message marked by hand counts from that day, however old it is.
	$marked = array(
		'relation' => 'OR',
		array( 'key' => '_openplug_spam_since', 'compare' => 'NOT EXISTS' ),
		array( 'key' => '_openplug_spam_since', 'value' => time() - SPAM_DAYS * DAY_IN_SECONDS, 'compare' => '<', 'type' => 'NUMERIC' ),
	);
	$done   = delete_older_than( SPAM_DAYS, array( SPAM ), $marked );
	$days   = (int) settings()->get( 'days' );
	if ( $days > 0 ) {
		$done = delete_older_than( $days, array( 'publish', 'draft', 'trash', SPAM ) ) && $done;
	}
	if ( ! $done ) {
		wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, 'openplug_forms_daily' );
	}
}

/**
 * Deletes entries by age, for at most 20 seconds.
 *
 * @param int      $days     Age.
 * @param string[] $statuses Statuses.
 * @param array    $meta     Other conditions.
 * @return bool False if some are left for another time.
 */
function delete_older_than( $days, array $statuses, array $meta = array() ) {
	$end = microtime( true ) + 20;
	do {
		$ids  = get_posts(
			array(
				'post_type'   => ENTRY,
				'post_status' => $statuses,
				'numberposts' => 200,
				'fields'      => 'ids',
				'date_query'  => array( array( 'column' => 'post_date_gmt', 'before' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ),
				'meta_query'  => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$gone = 0;
		foreach ( $ids as $id ) {
			$gone += wp_delete_post( $id, true ) ? 1 : 0;
		}
	} while ( 200 === count( $ids ) && $gone && microtime( true ) < $end );
	return 200 > count( $ids ) || ! $gone;
}

/**
 * Entries with an email address.
 *
 * @param string $email Address.
 * @param int    $page  Page of the results.
 * @return int[]
 */
function entries_of( $email, $page = 1 ) {
	return get_posts(
		array(
			'post_type'   => ENTRY,
			'post_status' => array( 'publish', 'draft', 'trash', SPAM ),
			'numberposts' => 100,
			'paged'       => max( 1, (int) $page ),
			'fields'      => 'ids',
			'meta_key'    => '_openplug_email', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'  => strtolower( $email ), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
}

/**
 * Adds the entries to Tools, Export Personal Data.
 *
 * @param array $exporters Exporters.
 * @return array
 */
function register_exporter( $exporters ) {
	$exporters['openplug-forms'] = array(
		'exporter_friendly_name' => __( 'Form entries', 'openplug-forms' ),
		'callback'               => function ( $email, $page = 1 ) {
			$data = array();
			$ids  = entries_of( $email, $page );
			foreach ( $ids as $id ) {
				$items = array( array( 'name' => __( 'Date', 'openplug-forms' ), 'value' => get_the_date( '', $id ) ) );
				foreach ( entry_rows( $id ) as $row ) {
					$items[] = array( 'name' => $row['label'], 'value' => esc_html( row_text( $row ) ) );
				}
				$items  = array_merge( $items, talk_items( $id ) );
				$data[] = array(
					'group_id'    => 'openplug-forms',
					'group_label' => __( 'Form entries', 'openplug-forms' ),
					'item_id'     => 'entry-' . $id,
					'data'        => $items,
				);
			}
			return array( 'data' => $data, 'done' => count( $ids ) < 100 );
		},
	);
	return $exporters;
}

/**
 * Adds the entries to Tools, Erase Personal Data.
 *
 * @param array $erasers Erasers.
 * @return array
 */
function register_eraser( $erasers ) {
	$erasers['openplug-forms'] = array(
		'eraser_friendly_name' => __( 'Form entries', 'openplug-forms' ),
		'callback'             => function ( $email ) {
			$ids = entries_of( $email );
			drop_deliveries( 0, $email ); // What was still to leave, also when messages are not kept.
			foreach ( $ids as $id ) {
				wp_delete_post( $id, true );
			}
			return array(
				'items_removed'  => count( $ids ),
				'items_retained' => 0,
				'messages'       => array(),
				'done'           => count( $ids ) < 100,
			);
		},
	);
	return $erasers;
}
