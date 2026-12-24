<?php
/**
 * Sends the answers elsewhere too, when who makes a form asks for it: another program (webhook), a team chat, a
 * newsletter. Always in the background, so visitors never wait, and tried again when it does not work.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

add_action( 'openplug_forms_received', __NAMESPACE__ . '\\plan_deliveries', 5, 3 );
add_action( 'openplug_forms_deliver', __NAMESPACE__ . '\\run_deliveries' );
add_action( 'openplug_forms_daily', __NAMESPACE__ . '\\forget_deliveries' );
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'openplug-forms/v1',
			'/lists',
			array(
				'methods'             => 'GET',
				'callback'            => function ( $request ) {
					$lists = newsletter_lists( $request['service'] );
					return is_wp_error( $lists ) ? $lists : rest_ensure_response( $lists );
				},
				'permission_callback' => function () {
					return current_user_can( 'edit_pages' );
				},
				'args'                => array( 'service' => array( 'type' => 'string', 'enum' => array( 'mailchimp', 'brevo' ), 'required' => true ) ),
			)
		);
	}
);

/** Start of the name of the options that hold what is still to deliver. */
const DELIVERY = 'openplug_forms_job_';

/** Minutes to wait before each new attempt. After the last one, somebody has to look. */
const WAITS = array( 5, 30, 120, 480 );

/** Days a delivery that did not work is kept. */
const DELIVERY_DAYS = 30;

/**
 * Names of the places answers can go to.
 *
 * @return string[]
 */
function connection_names() {
	return array(
		'webhook'   => __( 'Another program (webhook)', 'openplug-forms' ),
		'chat'      => __( 'Team chat', 'openplug-forms' ),
		'mailchimp' => 'Mailchimp',
		'brevo'     => 'Brevo',
	);
}

/**
 * Where a form sends its answers, besides email.
 *
 * @param array $settings Settings of the form.
 * @return string[] Names of connection_names().
 */
function connections_of( array $settings ) {
	$found = array();
	foreach ( array( 'webhook', 'chat' ) as $kind ) {
		if ( '' !== $settings[ $kind ] ) {
			$found[] = $kind;
		}
	}
	if ( '' !== $settings['news'] && '' !== $settings['news_list'] && '' !== $settings['news_consent'] ) {
		$found[] = $settings['news'];
	}
	return $found;
}

/**
 * What in the connections of a form cannot work, in plain words.
 *
 * @param array   $settings Settings of the form.
 * @param array[] $fields   Fields.
 * @return string[]
 */
function connection_problems( array $settings, array $fields ) {
	$problems = array();
	if ( '' === $settings['news'] ) {
		return $problems;
	}
	$name    = connection_names()[ $settings['news'] ];
	$consent = '' === $settings['news_consent'] ? '' : clean_name( $settings['news_consent'] );
	if ( '' === newsletter_key( $settings['news'] ) ) {
		/* translators: %s: name of a service. */
		$problems[] = sprintf( __( 'Nobody is added to %s: its key is missing in Settings, Newsletters.', 'openplug-forms' ), $name );
	} elseif ( '' === $settings['news_list'] ) {
		/* translators: %s: name of a service. */
		$problems[] = sprintf( __( 'Nobody is added to %s: choose the list.', 'openplug-forms' ), $name );
	} elseif ( ! isset( $fields[ $consent ] ) || 'checkbox' !== $fields[ $consent ]['type'] ) {
		/* translators: %s: name of a service. */
		$problems[] = sprintf( __( 'Nobody is added to %s: choose the consent that visitors tick for the newsletter.', 'openplug-forms' ), $name );
	} elseif ( ! wp_list_filter( $fields, array( 'type' => 'email' ) ) ) {
		/* translators: %s: name of a service. */
		$problems[] = sprintf( __( 'Nobody is added to %s: the form does not ask for an email address.', 'openplug-forms' ), $name );
	}
	return $problems;
}

/**
 * An address the answers can be sent to: secure, and on the internet, not inside the network of the server.
 *
 * @param mixed $url Address.
 * @return string Empty if it is not one.
 */
function clean_target( $url ) {
	$url   = esc_url_raw( trim( is_scalar( $url ) ? (string) $url : '' ), array( 'https' ) );
	$parts = wp_parse_url( $url );
	if ( ! $parts || empty( $parts['host'] ) || isset( $parts['user'] ) || ( isset( $parts['port'] ) && ! in_array( $parts['port'], array( 443, 8443 ), true ) ) ) {
		return '';
	}
	return $url;
}

/**
 * Whether the name in an address leads outside. Asked again every time something leaves.
 *
 * @param string $url Address.
 * @return bool
 */
function leads_outside( $url ) {
	$host = trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' );
	$ips  = filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : (array) gethostbynamel( $host );
	if ( ! filter_var( $host, FILTER_VALIDATE_IP ) && function_exists( 'dns_get_record' ) ) {
		$ips = array_merge( $ips, array_column( (array) @dns_get_record( $host, DNS_AAAA ), 'ipv6' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- It warns when there are none.
	}
	$ips = array_filter( $ips );
	return $ips && count( $ips ) === count( array_filter( $ips, __NAMESPACE__ . '\\is_outside' ) );
}

/**
 * Whether a number belongs to the internet: not to a private network, nor to those kept for special uses.
 *
 * @param string $ip Number, of IPv4 or IPv6.
 * @return bool
 */
function is_outside( $ip ) {
	$bytes = (string) @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- It warns when it is not one.
	if ( 16 === strlen( $bytes ) && 0 !== strpos( $bytes, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
		// Of IPv6 only 2000::/3 is out there, and some of it leads to an address of IPv4: 2002:: and 2001:0::.
		return 0x20 === ( ord( $bytes[0] ) & 0xe0 ) && 0 !== strpos( $bytes, "\x20\x02" ) && 0 !== strpos( $bytes, "\x20\x01\0\0" );
	}
	$ip = 16 === strlen( $bytes ) ? (string) inet_ntop( substr( $bytes, 12 ) ) : $ip; // Written in IPv6, an address of IPv4 would go unseen.
	return filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) && ! preg_match( '/^(100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])|192\.0\.[02]|198\.1[89]|198\.51\.100|203\.0\.113|22[4-9]|23\d)\./', $ip );
}

/**
 * Fields that may leave: those that were chosen or, when none was, all but files and signatures.
 *
 * @param array   $settings Settings of the form.
 * @param array[] $rows     Fields of the message.
 * @return array[]
 */
function shared_rows( array $settings, array $rows ) {
	$chosen = array_filter( array_map( 'trim', explode( ',', $settings['shared'] ) ), 'strlen' );
	return array_filter(
		$rows,
		function ( $row, $name ) use ( $chosen ) {
			return $chosen ? in_array( (string) $name, $chosen, true ) : ! in_array( $row['type'], array( 'file', 'signature' ), true );
		},
		ARRAY_FILTER_USE_BOTH
	);
}

/**
 * What leaves for a place, ready to go.
 *
 * @param string   $kind     Name of the place.
 * @param \WP_Post $form     Form.
 * @param array    $settings Settings of the form.
 * @param array[]  $rows     Fields of the message.
 * @param int      $entry    Entry ID, 0 if it is not kept.
 * @param bool     $test     Whether it is a test.
 * @return array|null Null if there is nothing to send, as when the consent was not ticked.
 */
function delivery_body( $kind, $form, array $settings, array $rows, $entry, $test = false ) {
	if ( 'webhook' === $kind ) {
		$fields = array();
		$labels = array();
		foreach ( shared_rows( $settings, $rows ) as $name => $row ) {
			$fields[ $name ] = $row['value'];
			$labels[ $name ] = $row['label'];
		}
		return array(
			'form'    => $form->post_title,
			'form_id' => $form->ID,
			'id'      => $entry ? $entry : null,
			'date'    => gmdate( 'c' ),
			'page'    => $entry ? (string) get_post_meta( $entry, '_openplug_page', true ) : '',
			'test'    => $test,
			'fields'  => $fields,
			'labels'  => $labels,
		);
	}
	if ( 'chat' === $kind ) {
		$text = ( $test ? test_line() . "\n" : '' ) . $form->post_title;
		foreach ( shared_rows( $settings, $rows ) as $row ) {
			if ( '' !== row_text( $row ) && 'hidden' !== $row['type'] ) {
				$text .= "\n" . $row['label'] . ': ' . wp_html_excerpt( row_text( $row ), 500, '…' );
			}
		}
		$text .= $entry ? "\n" . message_url( $entry ) : '';
		// In a chat these signs can call everybody, or hide where a link goes.
		$text = (string) preg_replace( '/@(?=(everyone|here|channel|all)\b)/i', '@ ', strtr( $text, array( '<' => '‹', '>' => '›' ) ) );
		$text = mb_substr( $text, 0, 1900 );
		return false !== strpos( (string) wp_parse_url( $settings['chat'], PHP_URL_HOST ), 'discord' ) ? array( 'content' => $text, 'allowed_mentions' => array( 'parse' => array() ) ) : array( 'text' => $text );
	}
	$consent = clean_name( $settings['news_consent'] );
	$email   = visitor_email( $rows );
	$agreed  = isset( $rows[ $consent ] ) && 'checkbox' === $rows[ $consent ]['type'] && ! empty( $rows[ $consent ]['ticked'] );
	if ( ! $agreed || '' === $email ) {
		return null;
	}
	$first = '';
	$known = form_fields( $form->ID );
	foreach ( array( 'given-name', 'name' ) as $wanted ) {
		foreach ( $rows as $name => $row ) {
			if ( '' === $first && isset( $known[ $name ] ) && $known[ $name ]['autocomplete'] === $wanted ) {
				$first = row_text( $row );
			}
		}
	}
	return array( 'email' => $email, 'name' => $first, 'list' => $settings['news_list'] );
}

/**
 * Plans what a new message sends elsewhere.
 *
 * @param int     $id    Form ID.
 * @param array[] $rows  Fields.
 * @param int     $entry Entry ID, 0 if it is not kept.
 */
function plan_deliveries( $id, $rows, $entry ) {
	$settings = form_settings( $id );
	$form     = get_post( $id );
	$planned  = false;
	foreach ( $form ? connections_of( $settings ) : array() as $kind ) {
		$body = in_site_language(
			function () use ( $kind, $form, $settings, $rows, $entry ) {
				return delivery_body( $kind, $form, $settings, $rows, $entry );
			}
		);
		if ( null === $body ) {
			continue;
		}
		$planned = add_option(
			DELIVERY . bin2hex( random_bytes( 8 ) ),
			array(
				'kind'    => $kind,
				'form'    => $id,
				'entry'   => $entry,
				'url'     => in_array( $kind, array( 'webhook', 'chat' ), true ) ? $settings[ $kind ] : '',
				'body'    => $body,
				'email'   => strtolower( visitor_email( $rows ) ),
				'tries'   => 0,
				'due'     => time(),
				'at'      => time(),
				'problem' => '',
			),
			'',
			false
		) || $planned;
		remember_delivery( $entry, $kind, null );
	}
	if ( $planned ) {
		wp_schedule_single_event( time(), 'openplug_forms_deliver' );
		// Once the visitor has the answer: otherwise it would wait for the next visit.
		add_action( 'shutdown', 'spawn_cron' );
	}
}

/**
 * What is still to deliver, the oldest first.
 *
 * @param int $limit How many.
 * @return array[] By the name of their option.
 */
function deliveries( $limit = 5000 ) {
	global $wpdb;
	$found = array();
	// Those nobody tries any more stay here for a month: they must not hide the new ones.
	// phpcs:ignore WordPress.DB
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id LIMIT %d", $wpdb->esc_like( DELIVERY ) . '%', $limit ) ) as $row ) {
		$job = maybe_unserialize( $row->option_value );
		if ( is_array( $job ) && isset( $job['kind'], $job['due'] ) ) {
			$found[ $row->option_name ] = $job;
		}
	}
	return $found;
}

/**
 * Deliveries nobody tries any more.
 *
 * @param int $form Form ID, 0 for all.
 * @return array[]
 */
function lost_deliveries( $form = 0 ) {
	return array_filter(
		deliveries(),
		function ( $job ) use ( $form ) {
			return ! $job['due'] && ( ! $form || (int) $job['form'] === (int) $form );
		}
	);
}

/**
 * Notes on a message how a delivery went.
 *
 * @param int         $entry   Entry ID, 0 if it is not kept.
 * @param string      $kind    Name of the place.
 * @param string|null $problem Problem, empty if it arrived, null while it waits.
 */
function remember_delivery( $entry, $kind, $problem ) {
	if ( $entry && ENTRY === get_post_type( $entry ) ) {
		$sent          = (array) get_post_meta( $entry, '_openplug_sent', true );
		$sent[ $kind ] = array( 'at' => time(), 'problem' => $problem );
		update_post_meta( $entry, '_openplug_sent', wp_slash( array_filter( $sent, 'is_array' ) ) );
	}
}

/**
 * Tries one delivery.
 *
 * @param string $name Name of its option.
 * @return string|null Problem, empty if it arrived, null if somebody else is on it or it is gone.
 */
function deliver( $name ) {
	return in_turn(
		'openplug_' . md5( DB_NAME . $name ),
		function () use ( $name ) {
			wp_cache_delete( $name, 'options' );
			$job = get_option( $name );
			if ( ! is_array( $job ) ) {
				return null;
			}
			// The address may have been corrected, or taken away, while this was waiting.
			$settings = form_settings( (int) $job['form'] );
			if ( ! in_array( $job['kind'], connections_of( $settings ), true ) ) {
				delete_option( $name );
				remember_delivery( $job['entry'], $job['kind'], __( 'The form does not send there any more: this did not leave.', 'openplug-forms' ) );
				return null;
			}
			if ( isset( $job['body']['list'] ) ) {
				$job['body']['list'] = $settings['news_list'];
			} else {
				$job['url'] = $settings[ $job['kind'] ];
			}
			$problem = send_out( $job['kind'], $job['url'], $job['body'] );
			if ( '' === $problem ) {
				delete_option( $name );
			} else {
				$job['due']     = isset( WAITS[ $job['tries'] ] ) ? time() + WAITS[ $job['tries'] ] * MINUTE_IN_SECONDS : 0;
				$job['problem'] = sanitize_text_field( $problem );
				++$job['tries'];
				update_option( $name, $job, false );
			}
			remember_delivery( $job['entry'], $job['kind'], $problem );
			return $problem;
		},
		null
	);
}

/**
 * Delivers what is due, and plans the next time.
 */
function run_deliveries() {
	$end  = microtime( true ) + 25;
	$next = 0;
	foreach ( deliveries() as $name => $job ) {
		if ( $job['due'] && $job['due'] <= time() && microtime( true ) < $end ) {
			deliver( $name );
			$job = get_option( $name );
		}
		if ( is_array( $job ) && $job['due'] ) {
			$next = $next ? min( $next, $job['due'] ) : $job['due'];
		}
	}
	if ( $next && ! wp_next_scheduled( 'openplug_forms_deliver' ) ) {
		wp_schedule_single_event( max( time() + MINUTE_IN_SECONDS, $next ), 'openplug_forms_deliver' );
	}
}

/**
 * Tries again, now, the deliveries of a message or of a form that did not work.
 *
 * @param int $form  Form ID, 0 for any.
 * @param int $entry Entry ID, 0 for any.
 * @return array{int,string} How many arrived, and the last problem.
 */
function retry_deliveries( $form, $entry = 0 ) {
	$done = 0;
	$last = '';
	$end  = microtime( true ) + 40;
	foreach ( deliveries() as $name => $job ) {
		if ( ( $form && (int) $job['form'] !== (int) $form ) || ( $entry && (int) $job['entry'] !== (int) $entry ) || '' === $job['problem'] || microtime( true ) > $end ) {
			continue;
		}
		$job['tries'] = 0;
		update_option( $name, $job, false );
		$problem = deliver( $name );
		$done   += '' === $problem ? 1 : 0;
		$last    = $problem ? $problem : $last;
	}
	run_deliveries();
	return array( $done, $last );
}

/**
 * Forgets the deliveries that did not work and are old.
 */
function forget_deliveries() {
	foreach ( deliveries() as $name => $job ) {
		if ( $job['at'] < time() - DELIVERY_DAYS * DAY_IN_SECONDS ) {
			delete_option( $name );
		}
	}
	// If a planned time was lost, as after moving the site.
	run_deliveries();
}

/**
 * Forgets what is still to deliver about a message, or about a person.
 *
 * @param int    $entry Entry ID, or 0.
 * @param string $email Address, or empty.
 */
function drop_deliveries( $entry, $email = '' ) {
	foreach ( deliveries() as $name => $job ) {
		if ( ( $entry && (int) $job['entry'] === (int) $entry ) || ( '' !== $email && $job['email'] === strtolower( $email ) ) ) {
			delete_option( $name );
		}
	}
}

/**
 * Sends something out.
 *
 * @param string $kind Name of the place.
 * @param string $url  Address, for webhook and chat.
 * @param array  $body What to send.
 * @return string Problem, empty if it arrived.
 */
function send_out( $kind, $url, array $body ) {
	if ( 'mailchimp' === $kind || 'brevo' === $kind ) {
		return add_to_newsletter( $kind, $body );
	}
	if ( '' === clean_target( $url ) ) {
		return __( 'The address is not complete: it starts with https:// and is on the internet.', 'openplug-forms' );
	}
	if ( ! leads_outside( $url ) ) {
		return __( 'The address leads nowhere, or inside the network of the server: check it.', 'openplug-forms' );
	}
	$json    = (string) wp_json_encode( $body );
	$headers = array( 'Content-Type' => 'application/json; charset=utf-8' );
	if ( 'webhook' === $kind ) {
		$headers['X-OPForms-Signature'] = 'sha256=' . hash_hmac( 'sha256', $json, webhook_secret() );
	}
	return answer_problem(
		wp_safe_remote_post(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => $json,
				'user-agent'  => 'OPForms',
			)
		)
	);
}

/**
 * What was wrong with an answer from outside.
 *
 * @param array|\WP_Error $response Response.
 * @return string Empty if all is right.
 */
function answer_problem( $response ) {
	if ( is_wp_error( $response ) ) {
		return $response->get_error_message();
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( $code >= 200 && $code < 300 ) {
		return '';
	}
	$said = json_decode( wp_remote_retrieve_body( $response ), true );
	$said = is_array( $said ) ? array_filter( array( isset( $said['detail'] ) ? $said['detail'] : '', isset( $said['message'] ) ? $said['message'] : '' ), 'is_string' ) : array();
	$said = $said ? wp_html_excerpt( sanitize_text_field( implode( ' ', array_filter( $said ) ) ), 200, '…' ) : '';
	if ( 401 === $code || 403 === $code ) {
		return trim( __( 'It refused the key or the address: make a new one there, and write it here.', 'openplug-forms' ) . ' ' . $said );
	}
	if ( $code >= 300 && $code < 400 ) {
		return __( 'The address sends to another one: write the final address.', 'openplug-forms' );
	}
	if ( 404 === $code || 410 === $code ) {
		return trim( __( 'There is nothing at that address any more: make a new one there, and write it here.', 'openplug-forms' ) . ' ' . $said );
	}
	/* translators: %s: number of the error. */
	return trim( sprintf( __( 'It answered with the error %s.', 'openplug-forms' ), $code ) . ' ' . $said );
}

/**
 * What a program can check to know that something comes from this site. Made the first time it is needed.
 *
 * @return string
 */
function webhook_secret() {
	$secret = get_option( 'openplug_forms_secret' );
	if ( ! is_string( $secret ) || '' === $secret ) {
		$secret = bin2hex( random_bytes( 24 ) );
		update_option( 'openplug_forms_secret', $secret, false );
	}
	return $secret;
}

/**
 * Key that protects the keys of the newsletters in the database, derived from wp-config.php.
 *
 * @return string
 */
function vault_key() {
	return sodium_crypto_generichash( wp_salt( 'secure_auth' ) . 'openplug-forms|keys', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
}

/**
 * Cleans a key written in the settings, and encrypts it.
 *
 * @param mixed $value What was written. Empty: the one of before stays. A dash: it is deleted.
 * @param mixed $old   The one of before.
 * @return string
 */
function lock_key( $value, $old ) {
	$value = trim( is_scalar( $value ) ? (string) $value : '' );
	if ( '' === $value ) {
		return (string) $old;
	}
	if ( '-' === $value || ! preg_match( '/^[\x21-\x7e]{10,300}$/', $value ) ) {
		return '';
	}
	$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	return 'v1:' . base64_encode( $nonce . sodium_crypto_secretbox( $value, $nonce, vault_key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
}

/**
 * Key of a newsletter service.
 *
 * @param string $service mailchimp or brevo.
 * @return string Empty if there is none, or if the keys in wp-config.php have changed.
 */
function newsletter_key( $service ) {
	$stored = in_array( $service, array( 'mailchimp', 'brevo' ), true ) ? (string) settings()->get( $service . '_key' ) : '';
	$raw    = 0 === strpos( $stored, 'v1:' ) ? base64_decode( substr( $stored, 3 ), true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
		return '';
	}
	$text = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), vault_key() );
	return false === $text ? '' : $text;
}

/**
 * Asks something to a newsletter service.
 *
 * @param string     $service mailchimp or brevo.
 * @param string     $path    What to ask.
 * @param string     $method  GET, POST or PUT.
 * @param array|null $body    What to send.
 * @return array|\WP_Error Response.
 */
function ask_newsletter( $service, $path, $method = 'GET', $body = null ) {
	$key = newsletter_key( $service );
	if ( '' === $key ) {
		/* translators: %s: name of a service. */
		return new \WP_Error( 'openplug_no_key', sprintf( __( 'Write the key of %s in Settings, Newsletters.', 'openplug-forms' ), connection_names()[ $service ] ), array( 'status' => 409 ) );
	}
	if ( 'mailchimp' === $service ) {
		// The end of the key says on which of its servers the account is.
		if ( ! preg_match( '/-([a-z]{2,4}\d{1,3})$/', $key, $place ) ) {
			return new \WP_Error( 'openplug_wrong_key', __( 'This key of Mailchimp is not complete: it ends with something like -us21.', 'openplug-forms' ), array( 'status' => 409 ) );
		}
		$url     = 'https://' . $place[1] . '.api.mailchimp.com/3.0/' . $path;
		$headers = array( 'Authorization' => 'Basic ' . base64_encode( 'openplug:' . $key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- The way HTTP asks for.
	} else {
		$url     = 'https://api.brevo.com/v3/' . $path;
		$headers = array( 'api-key' => $key );
	}
	return wp_safe_remote_request(
		$url,
		array(
			'method'      => $method,
			'timeout'     => 15,
			'redirection' => 0,
			'headers'     => $headers + array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
			'body'        => null === $body ? null : (string) wp_json_encode( $body ),
			'user-agent'  => 'OPForms',
		)
	);
}

/**
 * Lists of a newsletter service.
 *
 * @param string $service mailchimp or brevo.
 * @return array[]|\WP_Error Each with id and name.
 */
function newsletter_lists( $service ) {
	$response = ask_newsletter( $service, 'mailchimp' === $service ? 'lists?count=100&fields=lists.id,lists.name' : 'contacts/lists?limit=50' );
	$problem  = answer_problem( $response );
	if ( '' !== $problem ) {
		return new \WP_Error( 'openplug_newsletter', $problem, array( 'status' => 502 ) );
	}
	$found = json_decode( wp_remote_retrieve_body( $response ), true );
	$lists = array();
	foreach ( isset( $found['lists'] ) && is_array( $found['lists'] ) ? $found['lists'] : array() as $list ) {
		if ( isset( $list['id'], $list['name'] ) ) {
			$lists[] = array( 'id' => (string) $list['id'], 'name' => sanitize_text_field( $list['name'] ) );
		}
	}
	return $lists;
}

/**
 * Adds a person to a newsletter. Who has left it is not put back.
 *
 * @param string $service mailchimp or brevo.
 * @param array  $person  email, name and list.
 * @return string Problem, empty if it worked.
 */
function add_to_newsletter( $service, array $person ) {
	if ( 'mailchimp' === $service ) {
		$body = array(
			'email_address' => $person['email'],
			// "pending": Mailchimp writes to them, and they are in only after they confirm.
			'status_if_new' => settings()->get( 'news_confirm' ) ? 'pending' : 'subscribed',
		);
		if ( '' !== $person['name'] ) {
			$body['merge_fields'] = array( 'FNAME' => $person['name'] );
		}
		return answer_problem( ask_newsletter( $service, 'lists/' . rawurlencode( $person['list'] ) . '/members/' . md5( strtolower( $person['email'] ) ) . '?skip_merge_validation=true', 'PUT', $body ) );
	}
	$body    = array( 'email' => $person['email'], 'listIds' => array( (int) $person['list'] ), 'updateEnabled' => true );
	$named   = '' === $person['name'] ? array() : array( 'attributes' => array( 'FIRSTNAME' => $person['name'] ) );
	$problem = answer_problem( ask_newsletter( $service, 'contacts', 'POST', $body + $named ) );
	// An account may call the name in another way: the address is what matters.
	return '' !== $problem && $named ? answer_problem( ask_newsletter( $service, 'contacts', 'POST', $body ) ) : $problem;
}

/**
 * Tries a connection of a form. To a webhook and a chat an example goes; of a newsletter only key and list are
 * checked, and nobody is added.
 *
 * @param int    $id   Form ID.
 * @param string $kind Name of the place.
 * @return string Problem, empty if it works.
 */
function try_connection( $id, $kind ) {
	$settings = form_settings( $id );
	$form     = get_post( $id );
	if ( ! $form || ! in_array( $kind, connections_of( $settings ), true ) ) {
		return __( 'This connection is not complete yet: open the form and look at “Send elsewhere too”.', 'openplug-forms' );
	}
	if ( 'mailchimp' === $kind || 'brevo' === $kind ) {
		$lists = newsletter_lists( $kind );
		if ( is_wp_error( $lists ) ) {
			return $lists->get_error_message();
		}
		return in_array( $settings['news_list'], array_column( $lists, 'id' ), true ) ? '' : __( 'The key works, but the list is not there any more: choose another one.', 'openplug-forms' );
	}
	return in_site_language(
		function () use ( $id, $kind, $form, $settings ) {
			$user   = wp_get_current_user();
			$fields = form_fields( $id );
			$values = array();
			foreach ( $fields as $name => $field ) {
				$value           = in_array( $field['type'], array( 'file', 'total' ), true ) ? '' : clean_value( $field, sample_value( $field, $user ) );
				$values[ $name ] = is_wp_error( $value ) ? '' : $value;
			}
			return send_out( $kind, $settings[ $kind ], delivery_body( $kind, $form, $settings, make_rows( $fields, $values ), 0, true ) );
		}
	);
}

/**
 * Prints where a form sends its answers, on the page of the form.
 *
 * @param int    $id       Form ID.
 * @param array  $settings Settings of the form.
 * @param string $edit     Address of the editor.
 */
function render_connections( $id, array $settings, $edit ) {
	$kinds = connections_of( $settings );
	$lost  = lost_deliveries( $id );
	echo '<section class="card openplug-panel" id="opforms-elsewhere"><div class="openplug-head"><h2>' . esc_html__( 'Sent elsewhere too', 'openplug-forms' ) . '</h2></div><div class="openplug-body">';
	if ( ! $kinds ) {
		echo '<p>' . esc_html__( 'The answers can also reach another program, a team chat or your newsletter.', 'openplug-forms' ) . '</p>';
	}
	foreach ( $kinds as $kind ) {
		$host = 'webhook' === $kind || 'chat' === $kind ? (string) wp_parse_url( $settings[ $kind ], PHP_URL_HOST ) : '';
		open_action( 'connect', 'opforms-connection' );
		echo '<input type="hidden" name="form" value="' . (int) $id . '"><p><strong>' . esc_html( connection_names()[ $kind ] ) . '</strong>' . ( '' === $host ? '' : '<br><span class="description">' . esc_html( $host ) . '</span>' ) . '</p><button type="submit" class="button" name="kind" value="' . esc_attr( $kind ) . '">' . esc_html__( 'Try it', 'openplug-forms' ) . '</button></form>';
	}
	if ( in_array( 'webhook', $kinds, true ) && current_user_can( 'manage_options' ) ) {
		echo '<details class="opforms-subject"><summary>' . esc_html__( 'For who writes the other program', 'openplug-forms' ) . '</summary><p>' . esc_html__( 'With this secret it can check that a message comes from this site: the header X-OPForms-Signature is "sha256=" and the HMAC of the body.', 'openplug-forms' ) . '</p><p>';
		settings()->copy( webhook_secret(), __( 'Copy the secret', 'openplug-forms' ) );
		echo '</p></details>';
	}
	if ( $lost ) {
		$last = end( $lost );
		/* translators: %s: number of messages. */
		echo '<p><span class="openplug-mood openplug-bad">' . esc_html( sprintf( _n( '%s message did not arrive there', '%s messages did not arrive there', count( $lost ), 'openplug-forms' ), number_format_i18n( count( $lost ) ) ) ) . '</span><br>' . esc_html( $last['problem'] ) . '</p>';
		open_action( 'connect' );
		echo '<input type="hidden" name="form" value="' . (int) $id . '"><p><button type="submit" class="button" name="kind" value="again">' . esc_html__( 'Send them again', 'openplug-forms' ) . '</button></p></form>';
	}
	echo '<p><a class="button" href="' . esc_url( add_query_arg( 'opforms_open', 'elsewhere', $edit ) ) . '">' . esc_html( $kinds ? __( 'Change', 'openplug-forms' ) : __( 'Choose where', 'openplug-forms' ) ) . '</a></p></div></section>';
}

/**
 * Tries a connection, or sends again what did not arrive.
 */
function handle_connect() {
	check_admin_referer( 'openplug_forms_connect' );
	$id   = asked_form();
	$kind = isset( $_POST['kind'] ) ? sanitize_key( $_POST['kind'] ) : '';
	$back = array( 'preview' => $id );
	if ( 'again' === $kind ) {
		list( $done, $problem ) = retry_deliveries( $id );
		/* translators: %s: number of messages. */
		$text = $done ? sprintf( _n( '%s message has arrived.', '%s messages have arrived.', $done, 'openplug-forms' ), number_format_i18n( $done ) ) : '';
		settings()->finish( 'forms', esc_html( trim( $text . ' ' . $problem ) ), '' === $problem ? 'success' : 'error', $back );
	}
	$problem = try_connection( $id, $kind );
	$name    = isset( connection_names()[ $kind ] ) ? connection_names()[ $kind ] : '';
	$good    = in_array( $kind, array( 'webhook', 'chat' ), true ) ? __( 'An example has arrived there: go and see it.', 'openplug-forms' ) : __( 'The key works and the list is there. Nobody was added.', 'openplug-forms' );
	settings()->finish( 'forms', esc_html( $name . ': ' . ( '' === $problem ? $good : $problem ) ), '' === $problem ? 'success' : 'error', $back );
}

/**
 * Prints on the page of a message where else it went.
 *
 * @param \WP_Post $post Message.
 */
function render_deliveries( $post ) {
	$sent = array_filter( (array) get_post_meta( $post->ID, '_openplug_sent', true ), 'is_array' );
	$bad  = false;
	foreach ( $sent as $kind => $how ) {
		$name = isset( connection_names()[ $kind ] ) ? connection_names()[ $kind ] : $kind;
		echo '<p><strong>' . esc_html( $name ) . '</strong><br>';
		if ( null === $how['problem'] ) {
			echo '<span class="openplug-mood openplug-off">' . esc_html__( 'About to leave', 'openplug-forms' ) . '</span>';
		} elseif ( '' === $how['problem'] ) {
			echo '<span class="openplug-mood openplug-good">' . esc_html__( 'Arrived', 'openplug-forms' ) . '</span>';
		} else {
			$bad = true;
			echo '<span class="openplug-mood openplug-bad">' . esc_html__( 'Did not arrive', 'openplug-forms' ) . '</span><br>' . esc_html( $how['problem'] );
		}
		echo '</p>';
	}
	if ( $bad ) {
		open_talk( $post->ID );
		echo '<p><button type="submit" class="button" name="what" value="retry">' . esc_html__( 'Try again', 'openplug-forms' ) . '</button></p></form>';
	}
}
