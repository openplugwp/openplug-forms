<?php
/**
 * Receives the forms.
 *
 * There is no nonce on purpose: pages may come from a cache, where a nonce expires, and an anonymous
 * form has no session to protect. Such a page may also show the form as it was before a change: what
 * people write there is received all the same.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'openplug-forms/v1',
			'/submit',
			array(
				'methods'             => 'POST',
				'callback'            => __NAMESPACE__ . '\\receive',
				'permission_callback' => '__return_true',
				'args'                => array( 'form' => array( 'type' => 'integer', 'required' => true ) ),
			)
		);
	}
);

add_filter( 'rest_authentication_errors', __NAMESPACE__ . '\\stay_open', 1000 );
add_action( 'template_redirect', __NAMESPACE__ . '\\skip_caches', 0 );

/**
 * Sites may close the REST API to visitors. The address that receives the forms stays open: it gives nothing away.
 *
 * @param \WP_Error|mixed $result Result so far.
 * @return \WP_Error|mixed
 */
function stay_open( $result ) {
	$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? $GLOBALS['wp']->query_vars['rest_route'] : '';
	if ( is_wp_error( $result ) && is_string( $route ) && '/openplug-forms/v1/submit' === untrailingslashit( $route ) ) {
		wp_set_current_user( 0 );
		return true;
	}
	return $result;
}

/**
 * The page that says how it went is only for who sent the form.
 */
function skip_caches() {
	if ( isset( $_GET['opform_sent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- The name page caches look for.
		nocache_headers();
	}
}

/**
 * File types people can send.
 *
 * @return array Extensions => MIME type.
 */
function file_types() {
	$types = array_intersect_key(
		wp_get_mime_types(),
		array_flip( array( 'jpg|jpeg|jpe', 'png', 'gif', 'webp', 'heic', 'pdf', 'doc', 'docx', 'xla|xls|xlt|xlw', 'xlsx', 'odt', 'ods', 'txt|asc|c|cc|h|srt', 'csv', 'zip' ) )
	);
	if ( isset( $types['txt|asc|c|cc|h|srt'] ) ) {
		unset( $types['txt|asc|c|cc|h|srt'] );
		$types['txt'] = 'text/plain';
	}

	/**
	 * Filters the file types people can send.
	 *
	 * @param array $types Extensions => MIME type.
	 */
	return apply_filters( 'openplug_forms_file_types', $types );
}

/**
 * Largest file, in bytes.
 *
 * @return int
 */
function file_limit() {
	return (int) min( max( 1, (int) settings()->get( 'file_size' ) ) * MB_IN_BYTES, wp_max_upload_size() );
}

/**
 * What is said when a file is over the limit.
 *
 * @return string
 */
function too_large() {
	/* translators: %s: size, such as 5 MB. */
	return sprintf( __( 'The file is too large. The limit is %s.', 'openplug-forms' ), size_format( file_limit() ) );
}

/**
 * What is said when there are more files than a field takes.
 *
 * @param int $most How many it takes.
 * @return string
 */
function too_many( $most ) {
	/* translators: %s: number of files. */
	return sprintf( _n( 'Choose %s file.', 'Choose no more than %s files.', $most, 'openplug-forms' ), number_format_i18n( $most ) );
}

/**
 * Why a form was refused as a whole, by HTTP status.
 *
 * @param int $status Status.
 * @return string Empty if it is not one of these.
 */
function refusal( $status ) {
	$texts = array(
		404 => __( 'This form is not available any more.', 'openplug-forms' ),
		409 => __( 'This message is already on its way. Wait a moment before you try again.', 'openplug-forms' ),
		413 => __( 'Nothing arrived: the files may be too large all together. Try with smaller ones.', 'openplug-forms' ),
		429 => __( 'Too many messages from your connection. Try again in a few minutes.', 'openplug-forms' ),
		500 => __( 'Your message could not be sent. Try again later.', 'openplug-forms' ),
	);
	return isset( $texts[ $status ] ) ? $texts[ $status ] : '';
}

/**
 * Handles a form, in the language of the page it comes from.
 *
 * @param \WP_REST_Request $request Request.
 * @return \WP_REST_Response
 */
function receive( $request ) {
	$locale  = $request->get_body_params()['opform_locale'] ?? '';
	$changed = is_string( $locale ) && '' !== $locale && determine_locale() !== $locale && in_array( $locale, array_merge( array( 'en_US' ), get_available_languages() ), true ) && switch_to_locale( $locale );
	visitor_language( $request->get_body_params()['opform_language'] ?? '' );
	$answer  = handle( $request );
	if ( $changed ) {
		restore_current_locale();
	}
	return $answer;
}

/**
 * Does something in the language of the site, for what its people read: not in the one of the visitor, nor in the one
 * a person has chosen for the dashboard.
 *
 * @param callable $task What to do.
 * @return mixed What it returns.
 */
function in_site_language( callable $task ) {
	$visitor = is_locale_switched() ? get_locale() : '';
	if ( '' !== $visitor ) {
		restore_current_locale();
	}
	$changed = determine_locale() !== get_locale() && switch_to_locale( get_locale() );
	$result  = $task();
	if ( $changed ) {
		restore_current_locale();
	}
	if ( '' !== $visitor ) {
		switch_to_locale( $visitor );
	}
	return $result;
}

/**
 * Fields sent from a copy of the page made before the form was changed, and not in the form any more.
 *
 * @param array   $sent   Values. Those found become text.
 * @param array   $files  Files.
 * @param array[] $fields Fields of the form now.
 * @return array[]
 */
function older_fields( array &$sent, array $files, array $fields ) {
	$older = array();
	$size  = 0;
	// Only a form that asks for files gets them: otherwise anybody could leave files on any site with a form.
	$room  = count( wp_list_filter( $fields, array( 'type' => 'file' ) ) );
	$names = isset( $files['fields']['error'] ) && is_array( $files['fields']['error'] ) ? array_keys( $files['fields']['error'] ) : array();
	foreach ( array_merge( array_keys( $sent ), $names ) as $name ) {
		$name = (string) $name;
		$file = in_array( $name, array_map( 'strval', $names ), true );
		if ( isset( $fields[ $name ] ) || isset( $older[ $name ] ) || count( $older ) >= 20 || clean_name( $name ) !== $name ) {
			continue;
		}
		$text  = $file ? '' : implode( "\n", array_filter( (array) $sent[ $name ], 'is_string' ) );
		$size += strlen( $text );
		if ( $file && ! $room && uploaded_file( $files, $name ) ) {
			$text = in_site_language(
				function () {
					return __( 'A file was sent here, but the form does not ask for files any more: it was not kept.', 'openplug-forms' );
				}
			);
			$file = false;
		}
		$room -= $file ? 1 : 0;
		if ( $file ? uploaded_file( $files, $name ) : ( '' !== trim( $text ) && $size <= 20000 ) ) {
			$sent[ $name ]  = $text;
			$older[ $name ] = field_attributes( array( 'type' => $file ? 'file' : 'textarea', 'label' => $name ) );
		}
	}
	return $older;
}

/**
 * Checks a form, keeps it and sends it.
 *
 * @param \WP_REST_Request $request Request.
 * @return \WP_REST_Response
 */
function handle( $request ) {
	$id   = (int) $request['form'];
	$form = get_post( $id );
	if ( ! $form || FORM !== $form->post_type || 'publish' !== $form->post_status ) {
		return answer( $request, $id, false, refusal( 404 ), array(), 404 );
	}
	$input = $request->get_body_params();
	$sent  = isset( $input['fields'] ) && is_array( $input['fields'] ) ? $input['fields'] : array();
	$files = $request->get_file_params();

	if ( ! $input && ! $files ) {
		// PHP throws away the whole request when it is over its limit. The form is known from the address.
		return answer( $request, $id, false, refusal( 413 ), array(), 413 );
	}

	// PHP takes only so many files at a time, and leaves out the others without a word.
	$left = isset( $input['opform_files'] ) && is_string( $input['opform_files'] ) ? (int) $input['opform_files'] : 0;
	foreach ( $left && isset( $files['fields']['error'] ) ? array_keys( (array) $files['fields']['error'] ) : array() as $name ) {
		$left -= count( uploaded_files( $files, $name ) );
	}
	if ( $left > 0 ) {
		/* translators: %s: number of files. */
		return answer( $request, $id, false, sprintf( __( 'Not all the files arrived: this site takes up to %s at a time. Remove some, then send them with a second message.', 'openplug-forms' ), number_format_i18n( (int) ini_get( 'max_file_uploads' ) ) ), array(), 413 );
	}

	// Attempts with mistakes have their own, wider limit: correcting them is not sending many messages.
	$who   = connection( visitor_ip() );
	$limit = (int) settings()->get( 'limit' );
	if ( over_limit( 'tries', $who, $limit * 5, 10 * MINUTE_IN_SECONDS ) ) {
		return answer( $request, $id, false, refusal( 429 ), array(), 429 );
	}

	$all     = form_fields( $id );
	$version = isset( $input['opform_version'] ) && is_string( $input['opform_version'] ) ? $input['opform_version'] : '';
	$old     = '' !== $version && form_version( $all ) !== $version;
	if ( $old ) {
		$all += older_fields( $sent, $files, $all );
	}
	$fields = $all;
	$values = array();
	$errors = array();
	$drawn  = array();
	foreach ( $all as $name => $field ) {
		if ( ! is_shown( $name, $all, $sent ) ) {
			if ( ( empty( $sent[ $name ] ) || is_empty_group( $sent[ $name ] ) ) && ! uploaded_file( $files, $name ) ) {
				unset( $fields[ $name ] );
				continue;
			}
			// Without JavaScript every field is on screen: what was written is worth keeping.
			$field['required'] = false;
			$fields[ $name ]   = $field;
		}
		if ( $old && 'checkbox' !== $field['type'] && ! isset( $sent[ $name ] ) ) {
			// It was not on the page, so nobody could fill it in. Consent is the exception: without it nothing is kept.
			$field['required'] = false;
			$fields[ $name ]   = $field;
		}
		if ( 'file' === $field['type'] || 'total' === $field['type'] ) {
			continue;
		}
		$value = isset( $sent[ $name ] ) ? $sent[ $name ] : '';
		if ( 'signature' === $field['type'] ) {
			$drawn[ $name ] = drawn_signature( $value );
		}
		if ( $old && in_array( $field['type'], array( 'select', 'radio', 'checkboxes' ), true ) ) {
			$picked = array_filter( array_map( 'trim', array_filter( (array) $value, 'is_string' ) ), 'strlen' );
			if ( array_diff( $picked, field_options( $field ) ) ) {
				// A choice that is not offered any more: what the person saw is kept, as plain text.
				$value           = implode( "\n", $picked );
				$field['type']   = 'textarea';
				$fields[ $name ] = $field;
			}
		}
		$value = clean_value( $field, $value );
		if ( is_wp_error( $value ) ) {
			$errors[ $name ] = $value->get_error_message();
			continue;
		}

		/**
		 * Filters the value of a field. Return a WP_Error to refuse it.
		 *
		 * @param string|string[] $value Value.
		 * @param array           $field Field.
		 * @param int             $id    Form ID.
		 */
		$value = apply_filters( 'openplug_forms_value', $value, $field, $id );
		if ( is_wp_error( $value ) ) {
			$errors[ $name ] = $value->get_error_message();
		} else {
			$values[ $name ] = $value;
		}
	}
	foreach ( $fields as $name => $field ) {
		if ( 'file' === $field['type'] ) {
			$problem = check_files( uploaded_files( $files, $name ), $field );
			if ( $problem ) {
				$errors[ $name ] = $problem;
			}
		} elseif ( 'total' === $field['type'] ) {
			$total           = total_of( $field, array_intersect_key( $fields, $values ), $sent );
			$values[ $name ] = money( $total, $field['currency'] );
			// The page can be an old copy, with the prices of before: who reads the message has to know.
			$seen = isset( $input['opform_seen'][ $name ] ) && is_array( $input['opform_seen'] ) ? $input['opform_seen'][ $name ] : '';
			if ( is_string( $seen ) && preg_match( '/^-?\d{1,12}$/', $seen ) && (float) $seen !== cents( $total ) ) {
				$values[ $name ] = in_site_language(
					function () use ( $total, $seen, $field ) {
						/* translators: 1: total, 2: total on the page of the visitor. */
						return sprintf( __( '%1$s (the page of the visitor said %2$s: it had the prices of before)', 'openplug-forms' ), money( $total, $field['currency'] ), money( $seen / 100, $field['currency'] ) );
					}
				);
			}
		}
	}
	$trapped = ! empty( $input['contact_me_by_fax'] );
	if ( $errors && ! $trapped ) {
		$message = _n( 'Check the marked field.', 'Check the marked fields.', count( $errors ), 'openplug-forms' );
		if ( $old ) {
			$message .= "\n" . __( 'The form has changed since this page was made. If you see no marked field, load the page again.', 'openplug-forms' );
		}
		return answer( $request, $id, false, $message, $errors, 422 );
	}
	if ( over_limit( 'ip', $who, $limit, 10 * MINUTE_IN_SECONDS ) ) {
		return answer( $request, $id, false, refusal( 429 ), array(), 429 );
	}
	// After the mistakes, so that a person who presses the button by accident is told what is missing.
	$hurried  = isset( $input['seconds'] ) && is_string( $input['seconds'] ) && '' !== $input['seconds'] && (float) $input['seconds'] < 2;
	$settings = form_settings( $id );
	$store    = settings()->get( 'store' ) && $settings['store'];
	// What this person reads at the end, by their own answers. It takes the place of the page to open next.
	$rule     = answering_rule( $settings, make_rows( $fields, $values ) );
	$thanks   = success_message( $id, $rule );
	$next     = null === $rule ? page_in_language( $settings['redirect'] ) : '';
	$page     = came_from( $input );

	// Two clicks, or a browser that tries again: the same message is received once.
	list( $claim, $time ) = message_key( $id, $input, $files, $who . $page );
	$before               = claim( $claim );
	// Being handled right now: it takes a moment to know how it goes.
	for ( $i = 0; 'sending' === $before && $i < 10; $i++ ) {
		usleep( 300000 );
		$before = progress( $claim );
	}
	if ( '' !== $before || $i ) {
		if ( 'sent' === $before ) {
			return answer( $request, $id, true, $thanks, array(), 200, $next, $rule );
		}
		$status = '' === $before ? 500 : 409;
		return answer( $request, $id, false, refusal( $status ), array(), $status );
	}
	if ( $trapped || $hurried || is_spam( $values, $fields, $id ) ) {
		if ( $store && ! $errors ) {
			// Kept apart and without files: a person can look there for a message judged wrongly.
			foreach ( $fields as $name => $field ) {
				$names = array();
				foreach ( 'file' === $field['type'] ? uploaded_files( $files, $name ) : array() as $file ) {
					$names[] = sanitize_file_name( $file['name'] );
				}
				if ( $names ) {
					/* translators: %s: file name. */
					$values[ $name ] = sprintf( __( '%s (not kept)', 'openplug-forms' ), implode( ', ', $names ) );
				}
			}
			store_entry( $id, make_rows( $fields, $values ), $page, SPAM );
		}
		set_transient( $claim, 'sent', $time );
		// Programs get the usual thanks, so they learn nothing.
		return answer( $request, $id, true, $thanks, array(), 200, '', $rule );
	}

	// Files are kept only now that everything else is right.
	$attachments = array();
	foreach ( $fields as $name => $field ) {
		$found = 'file' === $field['type'] ? uploaded_files( $files, $name ) : ( empty( $drawn[ $name ] ) ? array() : array( $drawn[ $name ] ) );
		$names = array();
		foreach ( $found as $file ) {
			$kept = is_array( $file ) ? keep_file( $file ) : keep_signature( $file );
			if ( is_wp_error( $kept ) ) {
				array_map( 'wp_delete_file', array_merge( array(), ...array_values( $attachments ) ) );
				delete_transient( $claim );
				return answer( $request, $id, false, __( 'The file could not be sent.', 'openplug-forms' ), array( $name => $kept->get_error_message() ), 422 );
			}
			$attachments[ $name ][] = $kept;
			if ( is_array( $file ) ) {
				$names[] = sanitize_file_name( $file['name'] );
			}
		}
		if ( $names ) {
			$values[ $name ] = count( $names ) > 1 ? $names : $names[0];
		}
	}

	$rows    = make_rows( $fields, $values, $attachments );
	$stored  = $store ? store_entry( $id, $rows, $page ) : 0;
	if ( $stored ) {
		set_transient( $claim, 'sent', $time );
		// True until the email has left: what sends it may stop everything.
		remember_mail( $stored, in_site_language( __NAMESPACE__ . '\\halfway' ) );
	}
	$problem = send_notification( $form, $settings, $rows, $page, $stored );
	if ( $stored ) {
		remember_mail( $stored, $problem );
	} else {
		array_map( 'wp_delete_file', array_merge( array(), ...array_values( $attachments ) ) );
	}
	if ( ! $stored && '' !== $problem ) {
		// Neither kept nor delivered: saying "sent" would be a lie.
		delete_transient( $claim );
		return answer( $request, $id, false, refusal( 500 ), array(), 500 );
	}
	set_transient( $claim, 'sent', $time );
	send_answer( $form, $settings, $rows );

	/**
	 * Fires after a form is received, for example to add the person to a newsletter or a CRM.
	 *
	 * @param int     $id     Form ID.
	 * @param array[] $rows   Fields: label, type, value.
	 * @param int     $stored Entry ID, 0 if entries are not kept.
	 */
	do_action( 'openplug_forms_received', $id, $rows, $stored );
	return answer( $request, $id, true, $thanks, array(), 200, $next, $rule );
}

/**
 * What was received, ready to be kept and sent.
 *
 * @param array[]  $fields Fields of the form.
 * @param array    $values Values by field name.
 * @param array[]  $files  Files kept, by field name.
 * @return array[]
 */
function make_rows( array $fields, array $values, array $files = array() ) {
	$rows = array();
	foreach ( $fields as $name => $field ) {
		if ( isset( $values[ $name ] ) ) {
			$rows[ $name ] = array(
				'label' => plain_label( $field, $name ),
				'type'  => $field['type'],
				'value' => $values[ $name ],
				'file'  => isset( $files[ $name ] ) ? wp_basename( $files[ $name ][0] ) : '',
			);
			if ( 'checkbox' === $field['type'] ) {
				// The word is in the language of the site: programs need to know it without reading.
				$rows[ $name ]['ticked'] = in_site_language(
					function () {
						return __( 'Yes', 'openplug-forms' );
					}
				) === $values[ $name ];
			}
			if ( isset( $files[ $name ] ) && count( $files[ $name ] ) > 1 ) {
				$rows[ $name ]['files'] = array_map( 'wp_basename', $files[ $name ] );
			}
			if ( 'stars' === $field['type'] && '' !== $values[ $name ] ) {
				$rows[ $name ]['of'] = star_count( $field );
			}
		}
	}
	return $rows;
}

/**
 * Cleans and checks one value.
 *
 * @param array $field Field.
 * @param mixed $value What was sent.
 * @return string|string[]|\WP_Error
 */
function clean_value( array $field, $value ) {
	$type = $field['type'];
	if ( 'address' === $type ) {
		return clean_address( $field, $value );
	}
	if ( 'signature' === $type ) {
		return clean_signature( $field, $value );
	}
	if ( 'checkboxes' === $type ) {
		$value = array_values( array_intersect( field_options( $field ), array_filter( (array) $value, 'is_string' ) ) );
		return $field['required'] && ! $value ? new \WP_Error( 'required', __( 'Choose at least one.', 'openplug-forms' ) ) : $value;
	}
	$value = is_string( $value ) ? trim( str_replace( "\r\n", "\n", $value ) ) : '';
	// Before cleaning: on a text made on purpose, cleaning can keep the server busy for minutes.
	if ( mb_strlen( $value ) > ( 'textarea' === $type ? 20000 : 1000 ) ) {
		return new \WP_Error( 'long', __( 'This is too long.', 'openplug-forms' ) );
	}
	// Choices are compared with those of the form, so they stay as they were written: "< 50" too.
	$value = 'textarea' === $type ? sanitize_textarea_field( $value ) : ( in_array( $type, array( 'email', 'url', 'select', 'radio' ), true ) ? $value : sanitize_text_field( $value ) );
	if ( 'checkbox' === $type ) {
		if ( $field['required'] && '1' !== $value ) {
			return new \WP_Error( 'required', __( 'This is needed to send the form.', 'openplug-forms' ) );
		}
		return in_site_language(
			function () use ( $value ) {
				return '1' === $value ? __( 'Yes', 'openplug-forms' ) : __( 'No', 'openplug-forms' );
			}
		);
	}
	if ( '' === $value ) {
		return $field['required'] ? new \WP_Error( 'required', __( 'This field is required.', 'openplug-forms' ) ) : '';
	}
	switch ( $type ) {
		case 'email':
			return is_email( $value ) ? sanitize_email( $value ) : new \WP_Error( 'email', __( 'This does not look like an email address.', 'openplug-forms' ) );
		case 'url':
			$value = esc_url_raw( preg_match( '~^https?://~i', $value ) ? $value : 'https://' . $value );
			// Only its shape. wp_http_validate_url() would look the address up, and strangers choose it.
			return preg_match( '/^[^.\s:@]+(\.[^.\s:@]+)+$/', (string) wp_parse_url( $value, PHP_URL_HOST ) ) ? $value : new \WP_Error( 'url', __( 'This does not look like a web address.', 'openplug-forms' ) );
		case 'tel':
			return preg_match( '/^[0-9+().\/\-\s]{4,40}$/', $value ) ? $value : new \WP_Error( 'tel', __( 'This does not look like a phone number.', 'openplug-forms' ) );
		case 'number':
			if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) || ( '' !== $field['min'] && $value < (float) $field['min'] ) || ( '' !== $field['max'] && $value > (float) $field['max'] ) ) {
				return new \WP_Error( 'number', __( 'This number is not accepted.', 'openplug-forms' ) );
			}
			return $value;
		case 'date':
			$date = \DateTime::createFromFormat( '!Y-m-d', $value );
			if ( ! $date || $date->format( 'Y-m-d' ) !== $value || ( '' !== $field['min'] && $value < $field['min'] ) || ( '' !== $field['max'] && $value > $field['max'] ) ) {
				return new \WP_Error( 'date', __( 'This date is not accepted.', 'openplug-forms' ) );
			}
			return $value;
		case 'time':
			return preg_match( '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value ) ? $value : new \WP_Error( 'time', __( 'This time is not accepted.', 'openplug-forms' ) );
		case 'stars':
			return ctype_digit( $value ) && $value >= 1 && $value <= star_count( $field ) ? (string) (int) $value : new \WP_Error( 'choice', __( 'Choose one of the options.', 'openplug-forms' ) );
		case 'select':
		case 'radio':
			return in_array( $value, field_options( $field ), true ) ? $value : new \WP_Error( 'choice', __( 'Choose one of the options.', 'openplug-forms' ) );
	}
	return $value;
}

/**
 * Whether the parts of an answer, such as those of an address, are all empty.
 *
 * @param mixed $value Answer.
 * @return bool
 */
function is_empty_group( $value ) {
	return is_array( $value ) && ! array_filter(
		$value,
		function ( $part ) {
			return ! is_string( $part ) || '' !== trim( $part );
		}
	);
}

/**
 * One uploaded file, in the form WordPress expects.
 *
 * @param array  $files All files of the request.
 * @param string $name  Field name.
 * @return array|null
 */
function uploaded_file( $files, $name ) {
	$all = uploaded_files( $files, $name );
	return $all ? $all[0] : null;
}

/**
 * Uploaded files of a field, in the form WordPress expects.
 *
 * @param array  $files All files of the request.
 * @param string $name  Field name.
 * @return array[]
 */
function uploaded_files( $files, $name ) {
	$found = array();
	foreach ( isset( $files['fields']['error'][ $name ] ) ? (array) $files['fields']['error'][ $name ] : array() as $place => $error ) {
		if ( UPLOAD_ERR_NO_FILE === $error || is_array( $error ) ) {
			continue;
		}
		$file = array();
		foreach ( array( 'name', 'type', 'tmp_name', 'error', 'size' ) as $key ) {
			$values       = (array) $files['fields'][ $key ][ $name ];
			$file[ $key ] = isset( $values[ $place ] ) && is_scalar( $values[ $place ] ) ? $values[ $place ] : '';
		}
		$found[] = $file;
	}
	return $found;
}

/**
 * Checks the files of a field.
 *
 * @param array[] $files Files.
 * @param array   $field Field.
 * @return string Problem, or empty.
 */
function check_files( array $files, array $field ) {
	$most = file_count( $field );
	if ( count( $files ) > $most ) {
		return too_many( $most );
	}
	foreach ( $files ? $files : array( null ) as $file ) {
		$problem = check_file( $file, $field );
		if ( $problem ) {
			return count( $files ) > 1 ? sanitize_file_name( $file['name'] ) . ': ' . $problem : $problem;
		}
	}
	return '';
}

/**
 * Checks an uploaded file.
 *
 * @param array|null $file  File.
 * @param array      $field Field.
 * @return string Problem, or empty.
 */
function check_file( $file, array $field ) {
	if ( ! $file ) {
		return $field['required'] ? __( 'Choose a file.', 'openplug-forms' ) : '';
	}
	if ( in_array( $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) || $file['size'] > file_limit() ) {
		return too_large();
	}
	if ( UPLOAD_ERR_OK !== $file['error'] ) {
		return __( 'The file did not arrive. Try again.', 'openplug-forms' );
	}
	$type = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], file_types() );
	return $type['ext'] ? '' : __( 'This kind of file is not accepted.', 'openplug-forms' );
}

/**
 * Folder of the files, closed to visitors.
 *
 * @return string
 */
function files_folder() {
	return wp_upload_dir()['basedir'] . '/openplug-forms';
}

/**
 * Makes the folder of the files, closed to visitors.
 */
function prepare_folder() {
	wp_mkdir_p( files_folder() );
	if ( ! is_file( files_folder() . '/.htaccess' ) ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions
		file_put_contents( files_folder() . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
		file_put_contents( files_folder() . '/index.html', '' );
		// phpcs:enable
	}
}

/**
 * Keeps a file under a name nobody can guess.
 *
 * @param array $file Uploaded file.
 * @return string|\WP_Error Path.
 */
function keep_file( array $file ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$folder = function ( $dirs ) {
		$dirs['subdir'] = '/openplug-forms';
		$dirs['path']   = $dirs['basedir'] . $dirs['subdir'];
		$dirs['url']    = $dirs['baseurl'] . $dirs['subdir'];
		return $dirs;
	};
	prepare_folder();
	add_filter( 'upload_dir', $folder );
	$kept = wp_handle_upload(
		$file,
		array(
			'test_form'                => false,
			'mimes'                    => file_types(),
			'unique_filename_callback' => function ( $dir, $name, $extension ) {
				return bin2hex( random_bytes( 16 ) ) . strtolower( $extension );
			},
		)
	);
	remove_filter( 'upload_dir', $folder );
	return isset( $kept['error'] ) ? new \WP_Error( 'file', $kept['error'] ) : $kept['file'];
}

/**
 * Address of the visitor, only to count messages and for the blocked words of WordPress.
 *
 * @return string
 */
function visitor_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

	/**
	 * Filters the address of the visitor, for sites behind a proxy that does not pass it on.
	 * Read it only from a header your proxy always writes: visitors can invent the others.
	 *
	 * @param string $ip Address.
	 */
	return (string) apply_filters( 'openplug_forms_ip', $ip );
}

/**
 * What stands for one connection. With IPv6 each one has billions of addresses: their first half is the same.
 *
 * @param string $ip Address.
 * @return string
 */
function connection( $ip ) {
	$ip = preg_replace( '/^::ffff:(?=\d+\.)/i', '', $ip );
	return false === strpos( $ip, ':' ) ? $ip : wp_privacy_anonymize_ip( $ip );
}

/**
 * Does something that must not happen twice at the same moment.
 *
 * @param string   $key  Name of the turn, up to 64 characters.
 * @param callable $task What to do.
 * @param mixed    $busy What to answer if the turn does not come.
 * @return mixed What the task returns.
 */
function in_turn( $key, callable $task, $busy ) {
	global $wpdb;
	$quiet = $wpdb->suppress_errors();
	$turn  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $key ) ); // phpcs:ignore WordPress.DB
	$wpdb->suppress_errors( $quiet );
	if ( '0' === $turn ) {
		return $busy;
	}
	$result = $task();
	if ( '1' === $turn ) {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); // phpcs:ignore WordPress.DB
	}
	return $result;
}

/**
 * What tells a message from another, and for how long it is remembered. Keeps only a hash.
 *
 * @param int    $id    Form ID.
 * @param array  $input Everything that was sent.
 * @param array  $files Files.
 * @param string $from  Connection and page.
 * @return array{string,int}
 */
function message_key( $id, array $input, array $files, $from ) {
	if ( isset( $input['once'] ) && is_string( $input['once'] ) && preg_match( '/^[\w\-]{16,64}$/', $input['once'] ) ) {
		return array( 'openplug_forms_' . md5( 'once' . wp_salt() . $id . $input['once'] ), 10 * MINUTE_IN_SECONDS );
	}
	// Without JavaScript there is no mark: the same words, from the same place, in the same minute.
	$paths = isset( $files['fields']['tmp_name'] ) ? array_filter( (array) $files['fields']['tmp_name'], 'is_string' ) : array();
	foreach ( array_filter( $paths, 'is_file' ) as $path ) { // Of a field with several files, only the words count here.
		$from .= md5_file( $path );
	}
	return array( 'openplug_forms_' . md5( 'same' . wp_salt() . $id . $from . wp_json_encode( $input ) ), MINUTE_IN_SECONDS );
}

/**
 * Takes charge of a message.
 *
 * @param string $key Key of the message.
 * @return string Empty, or how far the same message already is: sending or sent.
 */
function claim( $key ) {
	return in_turn(
		$key,
		function () use ( $key ) {
			$state = (string) get_transient( $key );
			if ( '' === $state ) {
				set_transient( $key, 'sending', 2 * MINUTE_IN_SECONDS );
			}
			return $state;
		},
		'sending'
	);
}

/**
 * How far a message is, also when another request has just changed it.
 *
 * @param string $key Key of the message.
 * @return string Empty, sending or sent.
 */
function progress( $key ) {
	global $wpdb;
	if ( wp_using_ext_object_cache() ) {
		return (string) wp_cache_get( $key, 'transient', true );
	}
	// phpcs:ignore WordPress.DB
	return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", '_transient_' . $key ) );
}

/**
 * Counts an event and says when there are too many. Keeps only a hash.
 *
 * @param string $kind    What is counted.
 * @param string $who     Who it is about.
 * @param int    $limit   How many are allowed. 0: no limit.
 * @param int    $seconds In how long.
 * @return bool
 */
function over_limit( $kind, $who, $limit, $seconds ) {
	if ( $limit < 1 || '' === $who ) {
		return false;
	}
	$key = 'openplug_forms_' . md5( $kind . wp_salt() . strtolower( $who ) );
	// One at a time, or messages that arrive together would all read the same count.
	return in_turn(
		$key,
		function () use ( $key, $limit, $seconds ) {
			$data = get_transient( $key );
			$data = is_array( $data ) && $data['until'] > time() ? $data : array( 'count' => 0, 'until' => time() + $seconds );
			++$data['count'];
			set_transient( $key, $data, max( 1, $data['until'] - time() ) );
			return $data['count'] > $limit;
		},
		true
	);
}

/**
 * Whether a message looks like spam.
 *
 * @param array $values Values.
 * @param array $fields Fields.
 * @param int   $id     Form ID.
 * @return bool
 */
function is_spam( array $values, array $fields, $id ) {
	$text  = '';
	$email = '';
	foreach ( $values as $name => $value ) {
		if ( 'email' === $fields[ $name ]['type'] ) {
			$email = $value;
		} elseif ( 'url' !== $fields[ $name ]['type'] ) {
			$text .= ' ' . implode( ' ', (array) $value );
		}
	}
	$links = (int) settings()->get( 'links' );
	$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	$spam  = ( $links > 0 && preg_match_all( '~https?://|\[url~i', $text ) > $links )
		|| ( settings()->get( 'blocked' ) && wp_check_comment_disallowed_list( '', $email, '', $text, visitor_ip(), $agent ) );

	/**
	 * Filters whether a message is spam. An anti-spam service or a CAPTCHA can answer here.
	 *
	 * @param bool  $spam   Result so far.
	 * @param array $values Values.
	 * @param int   $id     Form ID.
	 */
	return (bool) apply_filters( 'openplug_forms_spam', $spam, $values, $id );
}

/**
 * Page with the form. Browsers may keep it for themselves, or say only the site: then the form knows it.
 *
 * @param array $input Everything that was sent.
 * @return string Empty if it is not known.
 */
function came_from( array $input ) {
	$page  = wp_validate_redirect( isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '', '' );
	$known = isset( $input['opform_page'] ) && is_string( $input['opform_page'] ) && strlen( $input['opform_page'] ) < 2000 ? wp_validate_redirect( esc_url_raw( $input['opform_page'] ), '' ) : '';
	$page  = '' !== $known && ( '' === $page || trailingslashit( home_url() ) === trailingslashit( $page ) ) ? $known : $page;
	return '' === $page ? '' : remove_query_arg( array( 'opform', 'opform_sent', 'opform_why', 'opform_back', 'opform_rule' ), strtok( $page, '#' ) );
}

/**
 * Puts aside what was typed in a form with mistakes, for the page the browser is about to load.
 *
 * @param int    $id      Form ID.
 * @param array  $sent    Values.
 * @param array  $errors  Problem of each field.
 * @param string $message Message.
 * @return string Token to have it back.
 */
function put_aside( $id, array $sent, array $errors, $message ) {
	$values = array();
	foreach ( $sent as $name => $value ) {
		$values[ $name ] = is_array( $value ) ? array_diff_key( array_filter( $value, 'is_string' ), array( 'drawn' => 1 ) ) : (string) $value;
	}
	$values = strlen( (string) wp_json_encode( $values ) ) < 100000 ? $values : null;
	$token  = bin2hex( random_bytes( 16 ) );
	set_transient( 'openplug_forms_back_' . $token, compact( 'id', 'values', 'errors', 'message' ), 10 * MINUTE_IN_SECONDS );
	return $token;
}

/**
 * What was typed in a form with mistakes. It is given back once, and then forgotten.
 *
 * @param int $id Form ID.
 * @return array Values, errors and message, or nothing.
 */
function given_back( $id ) {
	static $given = null;
	if ( null === $given ) {
		$token = isset( $_GET['opform_back'] ) && is_string( $_GET['opform_back'] ) ? sanitize_key( $_GET['opform_back'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$given = 32 === strlen( $token ) ? get_transient( 'openplug_forms_back_' . $token ) : array();
		if ( $given ) {
			delete_transient( 'openplug_forms_back_' . $token );
		}
	}
	return is_array( $given ) && isset( $given['id'] ) && $given['id'] === $id ? $given : array();
}

/**
 * Answers the script with JSON, or takes the browser back to the page.
 *
 * @param \WP_REST_Request $request  Request.
 * @param int              $id       Form ID.
 * @param bool             $ok       Whether it worked.
 * @param string           $message  Message.
 * @param array            $errors   Problem of each field.
 * @param int              $status   HTTP status.
 * @param string           $redirect Page to open next.
 * @param int|null         $rule     Rule that decided the message, if there is one.
 * @return \WP_REST_Response
 */
function answer( $request, $id, $ok, $message, array $errors = array(), $status = 200, $redirect = '', $rule = null ) {
	if ( false === strpos( (string) $request->get_header( 'accept' ), 'text/html' ) ) {
		$response = new \WP_REST_Response( compact( 'ok', 'message', 'errors', 'redirect' ), $status );
	} else {
		$input = $request->get_body_params();
		$back  = came_from( $input );
		$copy  = isset( $input['opform_copy'] ) ? absint( $input['opform_copy'] ) : 0;
		$args  = array( 'opform' => $id, 'opform_sent' => (int) $ok ) + ( null === $rule ? array() : array( 'opform_rule' => $rule ) );
		if ( ! $ok && in_array( $status, array( 409, 422, 500 ), true ) ) {
			$args['opform_back'] = put_aside( $id, isset( $input['fields'] ) && is_array( $input['fields'] ) ? $input['fields'] : array(), $errors, $message );
		} elseif ( ! $ok ) {
			$args['opform_why'] = $status;
		}
		// The message is under the form, the mistakes are in it.
		$place = '#opform-' . $id . ( $copy > 1 ? '_' . $copy : '' ) . ( $errors ? '' : '_status' );
		$url   = $ok && $redirect ? $redirect : add_query_arg( $args, '' !== $back ? $back : home_url( '/' ) ) . $place;
		$response = new \WP_REST_Response( null, 303 );
		$response->header( 'Location', esc_url_raw( $url ) );
	}
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}
