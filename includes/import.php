<?php
/**
 * Takes over the forms made with another plugin. The old ones are only read, and the new ones start as drafts.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/** Where a form was taken from, such as cf7:12. */
const SOURCE = '_openplug_from';

/**
 * Plugins whose forms can be read.
 *
 * @return string[]
 */
function import_sources() {
	return array(
		'cf7'        => 'Contact Form 7',
		'wpforms'    => 'WPForms',
		'gravity'    => 'Gravity Forms',
		'fluent'     => 'Fluent Forms',
		'forminator' => 'Forminator',
	);
}

/**
 * Whether a table is in the database.
 *
 * @param string $table Name without the prefix.
 * @return bool
 */
function has_table( $table ) {
	global $wpdb;
	return $wpdb->prefix . $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $table ) ) ); // phpcs:ignore WordPress.DB
}

/**
 * Forms that can be taken over, also when their plugin is not active any more.
 *
 * @return array[] By their source, such as cf7:12: title, plugin and taken (ID of our copy, or 0).
 */
function forms_to_import() {
	global $wpdb;
	$found = array();
	// phpcs:disable WordPress.DB
	foreach ( array( 'cf7' => 'wpcf7_contact_form', 'wpforms' => 'wpforms', 'forminator' => 'forminator_forms' ) as $source => $type ) {
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('trash','auto-draft') ORDER BY ID LIMIT 200", $type ) ) as $form ) {
			// The post of Forminator has only a short name, such as my-form: the title is among its settings.
			$found[ $source . ':' . $form->ID ] = 'forminator' === $source ? (string) dig( get_post_meta( $form->ID, 'forminator_form_meta', true ), 'settings.formName', $form->post_title ) : (string) $form->post_title;
		}
	}
	if ( has_table( 'gf_form' ) ) {
		foreach ( $wpdb->get_results( "SELECT id, title FROM {$wpdb->prefix}gf_form WHERE is_trash = 0 ORDER BY id LIMIT 200" ) as $form ) {
			$found[ 'gravity:' . $form->id ] = (string) $form->title;
		}
	}
	if ( has_table( 'fluentform_forms' ) ) {
		foreach ( $wpdb->get_results( "SELECT id, title FROM {$wpdb->prefix}fluentform_forms ORDER BY id LIMIT 200" ) as $form ) {
			$found[ 'fluent:' . $form->id ] = (string) $form->title;
		}
	}
	$taken = array();
	if ( $found ) {
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status <> 'trash'", SOURCE, FORM ) ) as $copy ) {
			$taken[ $copy->meta_value ] = (int) $copy->post_id;
		}
	}
	// phpcs:enable
	foreach ( $found as $key => $title ) {
		$found[ $key ] = array(
			'title'  => '' === $title ? __( '(no name)', 'openplug-forms' ) : $title,
			'plugin' => import_sources()[ strtok( $key, ':' ) ],
			'taken'  => isset( $taken[ $key ] ) ? $taken[ $key ] : 0,
		);
	}
	return $found;
}

/**
 * Reads a form of another plugin.
 *
 * @param string $key Source, such as cf7:12.
 * @return array|null fields, button, thanks, to, subject, rules and lost (what could not be taken).
 */
function read_foreign( $key ) {
	list( $source, $id ) = explode( ':', $key . ':' );
	$id                  = (int) $id;
	$read                = array(
		'cf7'        => __NAMESPACE__ . '\\read_cf7',
		'wpforms'    => __NAMESPACE__ . '\\read_wpforms',
		'gravity'    => __NAMESPACE__ . '\\read_gravity',
		'fluent'     => __NAMESPACE__ . '\\read_fluent',
		'forminator' => __NAMESPACE__ . '\\read_forminator',
	);
	$form = isset( $read[ $source ] ) && $id ? $read[ $source ]( $id ) : null;
	if ( ! $form || ! $form['fields'] ) {
		return null;
	}
	$form          += array( 'button' => '', 'thanks' => '', 'to' => '', 'subject' => '', 'rules' => array(), 'lost' => array() );
	$form['thanks'] = plain_words( $form['thanks'] );
	$form['button'] = trim( (string) preg_replace( '/\s*\{[^{}]+\}/', '', $form['button'] ) );
	foreach ( $form['fields'] as $place => $field ) {
		// Words such as {page_url} were filled in by the other plugin: here visitors would read them as they are.
		if ( isset( $field['value'] ) && preg_match( '/\{[^{}]+\}/', $field['value'] ) ) {
			unset( $form['fields'][ $place ]['value'], $field['value'] );
		}
		if ( 'hidden' === $field['type'] && ! isset( $field['value'] ) ) {
			$form['lost'][] = $field['label'];
			unset( $form['fields'][ $place ] );
		}
	}
	if ( '' !== $form['to'] && '' === clean_addresses( $form['to'] ) && ! $form['rules'] ) {
		$form['lost'][] = __( 'who gets the messages', 'openplug-forms' );
	}
	$form['fields'] = array_values( $form['fields'] );
	return $form;
}

/**
 * Words without their HTML, line by line.
 *
 * @param mixed $html As the other plugin has them.
 * @return string
 */
function plain_words( $html ) {
	$html = (string) preg_replace( '~<br\s*/?>\s*|</(?:p|div|li|h[1-6])>\s*~i', "\n", is_scalar( $html ) ? (string) $html : '' );
	return trim( as_read( wp_strip_all_tags( $html ) ) );
}

/**
 * The words of a consent with their links: without them nobody could read what they agree to. Links to nowhere go.
 *
 * @param string $html As the other plugin has them.
 * @return string
 */
function consent_words( $html ) {
	$html = (string) preg_replace( array( '~<a\b[^>]*\bhref=(["\'])#?\1[^>]*>(.*?)</a>~is', '~\s+~' ), array( '$2', ' ' ), $html );
	return trim( wp_kses( $html, array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ) ) ) );
}

/**
 * A day, an hour, or both: here they are two fields.
 *
 * @param mixed $label Label.
 * @param array $more  Other attributes.
 * @param bool  $day   Whether it asks for the day.
 * @param bool  $hour  Whether it asks for the hour.
 * @return array[]
 */
function taken_dates( $label, array $more, $day, $hour ) {
	unset( $more['placeholder'], $more['value'] ); // Browsers show a day in their own way.
	if ( ! $day || ! $hour ) {
		return array( taken_field( $hour ? 'time' : 'date', $label, $more ) );
	}
	$more['half'] = true;
	return array( taken_field( 'date', $label, $more ), taken_field( 'time', $label . ' (' . __( 'Time', 'openplug-forms' ) . ')', array_diff_key( $more, array( 'name' => 1, 'help' => 1 ) ) ) );
}

/**
 * Makes one of our fields.
 *
 * @param string $type  Type.
 * @param mixed  $label Label.
 * @param array  $more  Other attributes. Empty ones are left out.
 * @return array
 */
function taken_field( $type, $label, array $more = array() ) {
	$label = is_scalar( $label ) ? (string) $label : '';
	$label = 'checkbox' === $type ? consent_words( $label ) : trim( as_read( wp_strip_all_tags( $label ) ) );
	$field = array( 'type' => $type, 'label' => '' !== $label ? $label : field_types()[ $type ][0] );
	foreach ( $more as $key => $value ) {
		if ( 'options' === $key || 'prices' === $key ) {
			$value = implode( "\n", array_map( function ( $line ) { return sanitize_text_field( (string) $line ); }, $value ) );
		}
		if ( true === $value ) {
			$field[ $key ] = true;
		} elseif ( is_scalar( $value ) && '' !== trim( (string) $value ) && false !== $value ) {
			$field[ $key ] = 'options' === $key || 'prices' === $key ? $value : sanitize_text_field( (string) $value );
		}
	}
	return $field;
}

/**
 * A value of a list, or nothing.
 *
 * @param mixed  $from List.
 * @param string $path Keys, divided by dots.
 * @param mixed  $else What to return if it is not there.
 * @return mixed
 */
function dig( $from, $path, $else = '' ) {
	foreach ( explode( '.', $path ) as $key ) {
		if ( ! is_array( $from ) || ! isset( $from[ $key ] ) ) {
			return $else;
		}
		$from = $from[ $key ];
	}
	return $from;
}

/**
 * Reads a form of Contact Form 7: a text with the fields in square brackets.
 *
 * @param int $id Form ID.
 * @return array
 */
function read_cf7( $id ) {
	$text   = (string) get_post_meta( $id, '_form', true );
	$mail   = (array) get_post_meta( $id, '_mail', true );
	$types  = array( 'text' => 'text', 'email' => 'email', 'url' => 'url', 'tel' => 'tel', 'number' => 'number', 'range' => 'number', 'date' => 'date', 'textarea' => 'textarea', 'select' => 'select', 'checkbox' => 'checkboxes', 'radio' => 'radio', 'acceptance' => 'checkbox', 'file' => 'file', 'hidden' => 'hidden' );
	$form   = array( 'fields' => array(), 'lost' => array(), 'rules' => array() );
	$people = array();
	// The words of a consent are between its two marks.
	$text   = (string) preg_replace_callback(
		'~(\[acceptance\*?\s[^\]]*)\](.*?)\[/acceptance\]~s',
		function ( $found ) {
			return $found[1] . ' "opforms:' . base64_encode( $found[2] ) . '"]'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Keeps quotes and brackets apart.
		},
		$text
	);
	// So is what a long text starts with.
	$text   = (string) preg_replace_callback(
		'~(\[textarea\*?\s[^\]]*)\]([^\[]*)\[/textarea\]~s',
		function ( $found ) {
			return $found[1] . ( '' === trim( $found[2] ) ? '' : ' "' . str_replace( '"', "'", $found[2] ) . '"' ) . ']';
		},
		$text
	);
	$before = 0;
	preg_match_all( '/\[([a-z]+)(\*?)(?:\s+([^\]]*))?\]/i', $text, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
	foreach ( $tags as $tag ) {
		$type   = strtolower( $tag[1][0] );
		$inside = isset( $tag[3] ) ? $tag[3][0] : '';
		$above  = array_filter( array_map( 'trim', explode( "\n", wp_strip_all_tags( substr( $text, $before, $tag[0][1] - $before ) ) ) ), 'strlen' );
		$before = $tag[0][1] + strlen( $tag[0][0] );
		preg_match_all( '/"([^"]*)"|\'([^\']*)\'/', $inside, $quoted, PREG_SET_ORDER );
		$words = array();
		foreach ( $quoted as $one ) {
			$words[] = '' !== $one[1] ? $one[1] : ( isset( $one[2] ) ? $one[2] : '' );
		}
		$options = preg_split( '/\s+/', trim( (string) preg_replace( '/"[^"]*"|\'[^\']*\'/', '', $inside ) ), -1, PREG_SPLIT_NO_EMPTY );
		if ( 'submit' === $type ) {
			$form['button'] = $words ? $words[0] : '';
			continue;
		}
		if ( ! isset( $types[ $type ] ) ) {
			if ( ! in_array( $type, array( 'response', 'recaptcha', 'turnstile', 'group' ), true ) ) {
				$form['lost'][] = $type;
			}
			continue;
		}
		$name  = $options && false === strpos( $options[0], ':' ) ? array_shift( $options ) : '';
		$label = $above ? rtrim( end( $above ), " :*\t" ) : ucfirst( str_replace( array( '-', '_' ), ' ', (string) preg_replace( '/^your-/', '', $name ) ) );
		$more  = array( 'name' => str_replace( '-', '_', $name ), 'required' => '*' === $tag[2][0] );
		foreach ( $options as $option ) {
			if ( preg_match( '/^(min|max):(.+)$/', $option, $found ) && in_array( $types[ $type ], array( 'number', 'date' ), true ) ) {
				// A day that is counted from today, such as today+30days, cannot be written here.
				if ( 'date' === $type && ! preg_match( '/^\d{4}-\d\d-\d\d$/', $found[2] ) ) {
					$form['lost'][] = $label . ' (' . $option . ')';
				} else {
					$more[ $found[1] ] = $found[2];
				}
			}
		}
		if ( 'acceptance' === $type ) {
			$label            = $words && 0 === strpos( $words[0], 'opforms:' ) ? (string) base64_decode( substr( $words[0], 8 ) ) : $label; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			$more['required'] = ! in_array( 'optional', $options, true );
		} elseif ( in_array( $types[ $type ], CHOICES, true ) ) {
			if ( 'select' === $type && in_array( 'include_blank', $options, true ) ) {
				$words = array_filter( $words, 'strlen' );
			} elseif ( 'select' === $type && in_array( 'first_as_label', $options, true ) ) {
				$more['placeholder'] = (string) array_shift( $words );
			}
			$more['options'] = array();
			foreach ( $words as $word ) {
				$pair              = array_map( 'trim', explode( '|', $word, 2 ) );
				$more['options'][] = $pair[0];
				if ( isset( $pair[1] ) && is_email( $pair[1] ) ) {
					$people[ $name ][ $pair[0] ] = $pair[1];
				}
			}
			$types_now = 'checkbox' === $type && in_array( 'exclusive', $options, true ) ? 'radio' : ( 'select' === $type && in_array( 'multiple', $options, true ) ? 'checkboxes' : $types[ $type ] );
			if ( 'checkboxes' !== $types_now && preg_match( '/(?:^|\s)default:(\d+)(?:\s|$)/', implode( ' ', $options ), $found ) && isset( $more['options'][ $found[1] - 1 ] ) ) {
				$more['value'] = $more['options'][ $found[1] - 1 ];
			}
			if ( ! $more['options'] ) {
				$form['lost'][] = $label; // Its choices come from another place, such as data:countries.
				continue;
			}
			$form['fields'][] = taken_field( $types_now, $label, $more );
			continue;
		} elseif ( $words ) {
			$more[ in_array( 'placeholder', $options, true ) || in_array( 'watermark', $options, true ) ? 'placeholder' : 'value' ] = $words[0];
		}
		$form['fields'][] = taken_field( $types[ $type ], $label, $more );
	}
	$form['to']      = str_replace( '[_site_admin_email]', (string) get_option( 'admin_email' ), (string) dig( $mail, 'recipient' ) );
	// The answer chosen can be the address: for us it is a rule.
	foreach ( $people as $name => $list ) {
		foreach ( false !== strpos( $form['to'], '[' . $name . ']' ) ? $list : array() as $answer => $address ) {
			$form['rules'][] = array( 'field' => clean_name( str_replace( '-', '_', $name ) ), 'is' => (string) $answer, 'to' => $address );
		}
	}
	if ( dig( (array) get_post_meta( $id, '_mail_2', true ), 'active', false ) ) {
		$form['lost'][] = __( 'the automatic answer', 'openplug-forms' );
	}
	$form['thanks']  = (string) dig( (array) get_post_meta( $id, '_messages', true ), 'mail_sent_ok' );
	$subject         = strtr( (string) dig( $mail, 'subject' ), array( '[_site_title]' => '{site}' ) );
	$form['subject'] = (string) preg_replace_callback(
		'/\[([a-z][\w-]*)\]/i',
		function ( $found ) {
			return '{' . clean_name( str_replace( '-', '_', $found[1] ) ) . '}';
		},
		$subject
	);
	return $form;
}

/**
 * Reads a form of WPForms.
 *
 * @param int $id Form ID.
 * @return array
 */
function read_wpforms( $id ) {
	$data  = json_decode( (string) get_post_field( 'post_content', $id, 'raw' ), true );
	$form  = array( 'fields' => array(), 'lost' => array() );
	$types = array( 'text' => 'text', 'name' => 'text', 'email' => 'email', 'textarea' => 'textarea', 'select' => 'select', 'radio' => 'radio', 'checkbox' => 'checkboxes', 'number' => 'number', 'number-slider' => 'number', 'phone' => 'tel', 'url' => 'url', 'date-time' => 'date', 'address' => 'address', 'file-upload' => 'file', 'hidden' => 'hidden', 'gdpr-checkbox' => 'checkbox', 'rating' => 'stars', 'signature' => 'signature', 'pagebreak' => 'step', 'payment-single' => 'checkbox', 'payment-multiple' => 'radio', 'payment-select' => 'select', 'payment-checkbox' => 'checkboxes', 'payment-total' => 'total' );
	foreach ( (array) dig( $data, 'fields', array() ) as $field ) {
		$type = (string) dig( $field, 'type' );
		if ( ! isset( $types[ $type ] ) ) {
			if ( ! in_array( $type, array( 'html', 'divider', 'content', 'layout', 'captcha', 'internal-information', 'entry-preview' ), true ) ) {
				$form['lost'][] = (string) dig( $field, 'label', $type );
			}
			continue;
		}
		if ( 'pagebreak' === $type ) {
			if ( 'bottom' !== dig( $field, 'position' ) ) {
				$form['fields'][] = taken_field( 'step', dig( $field, 'title' ) );
			}
			continue;
		}
		$as   = 'select' === $type && dig( $field, 'multiple', false ) ? 'checkboxes' : $types[ $type ];
		$more = array(
			'required'    => (bool) dig( $field, 'required', false ),
			'placeholder' => dig( $field, 'placeholder' ),
			'help'        => wp_strip_all_tags( (string) dig( $field, 'description' ) ),
			'value'       => dig( $field, 'default_value' ),
		);
		if ( dig( $field, 'conditional_logic', false ) ) {
			$form['lost']['when'] = __( 'the conditions that show or hide fields', 'openplug-forms' );
		}
		if ( 'name' === $type ) {
			$more['autocomplete'] = 'name';
		} elseif ( 'number' === $as ) {
			$more['min'] = dig( $field, 'min' );
			$more['max'] = dig( $field, 'max' );
		} elseif ( 'rating' === $type || 'file-upload' === $type ) {
			$more['max'] = dig( $field, 'rating' === $type ? 'scale' : 'max_file_number' );
		} elseif ( 'address' === $type ) {
			$more['parts'] = 'street,city,province' . ( dig( $field, 'postal_hide', false ) ? '' : ',postcode' ) . ( 'us' === dig( $field, 'scheme' ) || dig( $field, 'country_hide', false ) ? '' : ',country' );
		} elseif ( 'date-time' === $type ) {
			$asks           = dig( $field, 'format', 'date-time' );
			$form['fields'] = array_merge( $form['fields'], taken_dates( dig( $field, 'label' ), $more, 'time' !== $asks, 'date' !== $asks ) );
			continue;
		}
		$list = (array) dig( $field, 'choices', array() );
		if ( 'gdpr-checkbox' === $type ) {
			$first             = reset( $list );
			$field['label']    = dig( $first ? $first : array(), 'label', dig( $field, 'label' ) );
			$more['required']  = true;
			$more['help']      = '';
		} elseif ( in_array( $as, CHOICES, true ) ) {
			$more['options'] = array_column( $list, 'label' );
			$chosen          = array_column( array_filter( $list, function ( $one ) { return dig( $one, 'default', false ); } ), 'label' );
			$more['value']   = 'checkboxes' !== $as && $chosen ? $chosen[0] : '';
			if ( 0 === strpos( $type, 'payment-' ) ) {
				$more['prices'] = array_map( __NAMESPACE__ . '\\plain_price', array_column( $list, 'value' ) );
			}
		} elseif ( 'payment-single' === $type && 'user' === dig( $field, 'format' ) ) {
			// The visitor writes how much.
			$as    = 'number';
			$more  = array( 'price' => '1', 'min' => plain_price( dig( $field, 'min_price' ) ) ) + $more;
		} elseif ( 'payment-single' === $type ) {
			// There it is always charged, so nobody can leave it out.
			$more = array( 'price' => plain_price( dig( $field, 'price' ) ), 'required' => true ) + $more;
		}
		$form['fields'][] = taken_field( $as, dig( $field, 'label' ), $more );
	}
	$mails           = (array) dig( $data, 'settings.notifications', array() );
	$ends            = (array) dig( $data, 'settings.confirmations', array() );
	$form['to']      = str_replace( '{admin_email}', (string) get_option( 'admin_email' ), (string) dig( reset( $mails ), 'email' ) );
	$form['thanks']  = (string) dig( reset( $ends ), 'message' );
	$form['button']  = (string) dig( $data, 'settings.submit_text' );
	return $form;
}

/**
 * A price without its currency, however it was written.
 *
 * @param mixed $text Price.
 * @return string
 */
function plain_price( $text ) {
	$text = (string) preg_replace( '/[^\d.,\-]/', '', is_scalar( $text ) ? html_entity_decode( (string) $text ) : '' );
	// Of dots and commas, the last one divides the cents.
	if ( preg_match( '/^(.*)[.,](\d{1,2})$/', $text, $found ) ) {
		return str_replace( array( '.', ',' ), '', $found[1] ) . '.' . $found[2];
	}
	return str_replace( array( '.', ',' ), '', $text );
}

/**
 * Reads a form of Gravity Forms.
 *
 * @param int $id Form ID.
 * @return array|null
 */
function read_gravity( $id ) {
	global $wpdb;
	$row = has_table( 'gf_form_meta' ) ? $wpdb->get_row( $wpdb->prepare( "SELECT display_meta, notifications, confirmations FROM {$wpdb->prefix}gf_form_meta WHERE form_id = %d", $id ) ) : null; // phpcs:ignore WordPress.DB
	if ( ! $row ) {
		return null;
	}
	$data  = json_decode( $row->display_meta, true );
	$form  = array( 'fields' => array(), 'lost' => array(), 'button' => (string) dig( $data, 'button.text' ) );
	$types = array( 'text' => 'text', 'name' => 'text', 'email' => 'email', 'textarea' => 'textarea', 'select' => 'select', 'multiselect' => 'checkboxes', 'radio' => 'radio', 'checkbox' => 'checkboxes', 'multi_choice' => 'checkboxes', 'number' => 'number', 'phone' => 'tel', 'website' => 'url', 'date' => 'date', 'time' => 'time', 'address' => 'address', 'fileupload' => 'file', 'hidden' => 'hidden', 'consent' => 'checkbox', 'rating' => 'stars', 'signature' => 'signature', 'page' => 'step', 'total' => 'total' );
	$steps = dig( $data, 'pagination.pages', array() );
	$step  = 0;
	foreach ( (array) dig( $data, 'fields', array() ) as $field ) {
		$type = (string) dig( $field, 'type' );
		$as   = 'product' === $type || 'option' === $type ? (string) dig( $field, 'inputType' ) : $type;
		if ( ! isset( $types[ $as ] ) ) {
			if ( ! in_array( $type, array( 'html', 'section', 'captcha' ), true ) ) {
				$form['lost'][] = (string) dig( $field, 'label', $type );
			}
			continue;
		}
		if ( 'page' === $type ) {
			++$step;
			$form['fields'][] = taken_field( 'step', dig( $steps, (string) $step ) );
			continue;
		}
		$list = (array) dig( $field, 'choices', array() );
		$more = array(
			'required'    => (bool) dig( $field, 'isRequired', false ),
			'placeholder' => dig( $field, 'placeholder' ),
			'help'        => wp_strip_all_tags( (string) dig( $field, 'description' ) ),
			'value'       => 'hidden' === $type ? dig( $field, 'defaultValue' ) : '',
			'min'         => 'number' === $as ? dig( $field, 'rangeMin' ) : '',
			'max'         => 'number' === $as ? dig( $field, 'rangeMax' ) : ( 'fileupload' === $as && dig( $field, 'multipleFiles', false ) ? dig( $field, 'maxFiles', 5 ) : '' ),
		);
		if ( 'name' === $type ) {
			$more['autocomplete'] = 'name';
		}
		if ( 'consent' === $type ) {
			$field['label'] = dig( $field, 'checkboxLabel', dig( $field, 'label' ) );
			$more['help']   = '';
		}
		if ( in_array( $types[ $as ], CHOICES, true ) ) {
			$more['options'] = array_column( $list, 'text' );
			if ( $as !== $type ) {
				$more['prices'] = array_map(
					function ( $choice ) {
						return plain_price( dig( $choice, 'price' ) );
					},
					$list
				);
			}
		}
		$form['fields'][] = taken_field( $types[ $as ], dig( $field, 'label' ), $more );
	}
	$mails          = (array) json_decode( (string) $row->notifications, true );
	$ends           = (array) json_decode( (string) $row->confirmations, true );
	$form['to']     = str_replace( '{admin_email}', (string) get_option( 'admin_email' ), (string) dig( reset( $mails ), 'to' ) );
	$form['thanks'] = (string) dig( reset( $ends ), 'message' );
	return $form;
}

/**
 * Reads a form of Fluent Forms.
 *
 * @param int $id Form ID.
 * @return array
 */
function read_fluent( $id ) {
	global $wpdb;
	$json  = has_table( 'fluentform_forms' ) ? $wpdb->get_var( $wpdb->prepare( "SELECT form_fields FROM {$wpdb->prefix}fluentform_forms WHERE id = %d", $id ) ) : ''; // phpcs:ignore WordPress.DB
	$data  = json_decode( (string) $json, true );
	$form  = array( 'fields' => array(), 'lost' => array(), 'button' => (string) dig( $data, 'submitButton.settings.button_ui.text' ) );
	$types = array( 'input_text' => 'text', 'input_email' => 'email', 'textarea' => 'textarea', 'select' => 'select', 'input_radio' => 'radio', 'input_checkbox' => 'checkboxes', 'input_number' => 'number', 'phone' => 'tel', 'input_url' => 'url', 'input_date' => 'date', 'address' => 'address', 'input_file' => 'file', 'input_image' => 'file', 'input_hidden' => 'hidden', 'terms_and_condition' => 'checkbox', 'gdpr_agreement' => 'checkbox', 'ratings' => 'stars', 'signature' => 'signature', 'form_step' => 'step' );
	$walk  = function ( $fields ) use ( &$walk, &$form, $types ) {
		foreach ( (array) $fields as $field ) {
			$kind  = (string) dig( $field, 'element' );
			$label = dig( $field, 'settings.label' );
			if ( 'container' === $kind ) {
				foreach ( (array) dig( $field, 'columns', array() ) as $column ) {
					$walk( dig( $column, 'fields', array() ) );
				}
				continue;
			}
			if ( 'custom_submit_button' === $kind ) {
				$form['button'] = (string) dig( $field, 'settings.button_ui.text' );
				continue;
			}
			if ( dig( $field, 'settings.conditional_logics.status', false ) ) {
				$form['lost']['when'] = __( 'the conditions that show or hide fields', 'openplug-forms' );
			}
			if ( 'input_name' === $kind ) {
				foreach ( (array) dig( $field, 'fields', array() ) as $which => $part ) {
					if ( dig( $part, 'settings.visible', true ) ) {
						$known            = array( 'first_name' => 'given-name', 'last_name' => 'family-name' );
						$form['fields'][] = taken_field( 'text', dig( $part, 'settings.label' ), array( 'required' => (bool) dig( $part, 'settings.validation_rules.required.value', false ), 'placeholder' => dig( $part, 'attributes.placeholder' ), 'autocomplete' => isset( $known[ $which ] ) ? $known[ $which ] : '', 'half' => true ) );
					}
				}
				continue;
			}
			if ( ! isset( $types[ $kind ] ) ) {
				if ( ! in_array( $kind, array( 'section_break', 'custom_html', 'recaptcha', 'hcaptcha', 'turnstile', 'shortcode' ), true ) ) {
					$form['lost'][] = '' !== $label ? (string) $label : $kind;
				}
				continue;
			}
			$agree = in_array( $kind, array( 'terms_and_condition', 'gdpr_agreement' ), true );
			$type  = 'select' === $kind && dig( $field, 'attributes.multiple', false ) ? 'checkboxes' : $types[ $kind ];
			$more  = array(
				'required'    => (bool) dig( $field, 'settings.validation_rules.required.value', false ),
				'placeholder' => 'select' === $type ? dig( $field, 'settings.placeholder' ) : dig( $field, 'attributes.placeholder' ),
				'help'        => wp_strip_all_tags( (string) dig( $field, 'settings.help_message' ) ),
				'value'       => 'stars' === $type || $agree ? '' : dig( $field, 'attributes.value' ),
				'name'        => 'step' === $type ? '' : dig( $field, 'attributes.name' ),
				'max'         => 'file' === $type ? dig( $field, 'settings.validation_rules.max_file_count.value' ) : '',
			);
			if ( in_array( $type, CHOICES, true ) ) {
				$list = (array) dig( $field, 'settings.advanced_options', array() );
				if ( ! $list ) {
					// Forms of some years ago, and those made from a template: the words by their value.
					foreach ( (array) dig( $field, 'options', array() ) as $value => $words ) {
						$list[] = array( 'label' => $words, 'value' => $value );
					}
				}
				$more['options'] = array_column( $list, 'label' );
				$chosen          = is_scalar( $more['value'] ) && 'checkboxes' !== $type ? array_search( (string) $more['value'], array_map( 'strval', array_column( $list, 'value' ) ), true ) : false;
				$more['value']   = false === $chosen || '' === (string) $more['value'] ? '' : $more['options'][ $chosen ];
			} elseif ( 'number' === $type ) {
				$more['min'] = dig( $field, 'settings.validation_rules.min.value' );
				$more['max'] = dig( $field, 'settings.validation_rules.max.value' );
			} elseif ( 'stars' === $type ) {
				$more['max'] = count( (array) dig( $field, 'options', array() ) );
			} elseif ( 'address' === $type ) {
				$parts         = array( 'address_line_1' => 'street', 'city' => 'city', 'state' => 'province', 'zip' => 'postcode', 'country' => 'country' );
				$asked         = array_filter( (array) dig( $field, 'fields', array() ), function ( $part ) { return dig( $part, 'settings.visible', true ); } );
				$more['parts'] = implode( ',', array_intersect_key( $parts, $asked ) );
				foreach ( $asked as $part ) {
					$more['required'] = $more['required'] || dig( $part, 'settings.validation_rules.required.value', false );
				}
			} elseif ( 'date' === $type ) {
				$format         = (string) dig( $field, 'settings.date_format', 'd/m/Y' );
				$form['fields'] = array_merge( $form['fields'], taken_dates( $label, $more, (bool) preg_match( '/[dDjmMnFyY]/', $format ), (bool) preg_match( '/[gGhH]/', $format ) ) );
				continue;
			}
			$form['fields'][] = taken_field( $type, $agree ? dig( $field, 'settings.tnc_html' ) : $label, $more );
		}
	};
	$walk( dig( $data, 'fields', array() ) );
	// Who gets the messages and the words of thanks are in a table of their own.
	$rows = has_table( 'fluentform_form_meta' ) ? $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, value FROM {$wpdb->prefix}fluentform_form_meta WHERE form_id = %d AND meta_key IN ('formSettings','notifications') ORDER BY id", $id ) ) : array(); // phpcs:ignore WordPress.DB
	$form['to'] = '';
	foreach ( $rows as $row ) {
		$says = json_decode( (string) $row->value, true );
		if ( 'formSettings' === $row->meta_key ) {
			$form['thanks'] = (string) dig( $says, 'confirmation.messageToShow' );
		} elseif ( '' === $form['to'] || '-' === $form['to'] ) {
			// One that goes to the visitor, or to a different person for each answer, has no address of its own.
			$form['to'] = 'email' === dig( $says, 'sendTo.type' ) ? str_replace( '{wp.admin_email}', (string) get_option( 'admin_email' ), (string) dig( $says, 'sendTo.email' ) ) : '-';
		}
	}
	return $form;
}

/**
 * Reads a form of Forminator.
 *
 * @param int $id Form ID.
 * @return array
 */
function read_forminator( $id ) {
	$data  = (array) get_post_meta( $id, 'forminator_form_meta', true );
	$ends  = (array) dig( $data, 'behaviors', array() );
	$form  = array( 'fields' => array(), 'lost' => array(), 'button' => (string) dig( $data, 'settings.submitData.custom-submit-text' ), 'thanks' => (string) dig( reset( $ends ), 'thankyou-message', dig( $data, 'settings.thankyou-message' ) ) );
	$types = array( 'text' => 'text', 'name' => 'text', 'email' => 'email', 'textarea' => 'textarea', 'select' => 'select', 'radio' => 'radio', 'checkbox' => 'checkboxes', 'number' => 'number', 'slider' => 'number', 'phone' => 'tel', 'url' => 'url', 'date' => 'date', 'time' => 'time', 'address' => 'address', 'upload' => 'file', 'hidden' => 'hidden', 'gdprcheckbox' => 'checkbox', 'consent' => 'checkbox', 'rating' => 'stars', 'signature' => 'signature', 'page-break' => 'step' );
	foreach ( (array) dig( $data, 'fields', array() ) as $field ) {
		$field = is_array( $field ) ? $field : array();
		$type  = (string) dig( $field, 'type' );
		if ( ! isset( $types[ $type ] ) ) {
			if ( ! in_array( $type, array( 'html', 'section', 'captcha' ), true ) ) {
				$form['lost'][] = '' !== (string) dig( $field, 'field_label' ) ? (string) dig( $field, 'field_label' ) : $type;
			}
			continue;
		}
		if ( dig( $field, 'conditions', array() ) ) {
			$form['lost']['when'] = __( 'the conditions that show or hide fields', 'openplug-forms' );
		}
		$label = dig( $field, 'field_label' );
		$yes   = function ( $key ) use ( $field ) {
			return in_array( dig( $field, $key, false ), array( true, 1, '1', 'true' ), true );
		};
		$as    = 'select' === $type && 'multiselect' === dig( $field, 'value_type' ) ? 'checkboxes' : $types[ $type ];
		$more  = array(
			'required'    => $yes( 'required' ),
			'placeholder' => dig( $field, 'placeholder' ),
			'help'        => wp_strip_all_tags( (string) dig( $field, 'description' ) ),
			'value'       => 'hidden' === $type ? dig( $field, 'custom_value' ) : dig( $field, 'number' === $type ? 'default_value' : 'default' ),
		);
		if ( 'name' === $type && $yes( 'multiple_name' ) ) {
			foreach ( array( 'prefix' => '', 'fname' => 'given-name', 'mname' => 'additional-name', 'lname' => 'family-name' ) as $part => $known ) {
				if ( $yes( $part ) ) {
					$form['fields'][] = taken_field( 'text', dig( $field, $part . '_label' ), array( 'required' => $yes( $part . '_required' ), 'placeholder' => dig( $field, $part . '_placeholder' ), 'autocomplete' => $known, 'half' => true ) );
				}
			}
			continue;
		}
		if ( 'number' === $type || 'slider' === $type ) {
			$more['min'] = dig( $field, 'number' === $type ? 'limit_min' : 'slider_min' );
			$more['max'] = dig( $field, 'number' === $type ? 'limit_max' : 'slider_max' );
		} elseif ( 'rating' === $type ) {
			$more['max'] = dig( $field, 'max_rating' );
		} elseif ( 'upload' === $type && 'multiple' === dig( $field, 'file-type' ) ) {
			$more['max'] = 'custom' === dig( $field, 'file-limit' ) ? dig( $field, 'file-limit-input', 5 ) : MOST_FILES;
		} elseif ( 'address' === $type ) {
			$parts         = array_filter( array( 'street_address' => 'street', 'address_city' => 'city', 'address_state' => 'province', 'address_zip' => 'postcode', 'address_country' => 'country' ), $yes, ARRAY_FILTER_USE_KEY );
			$more['parts'] = implode( ',', $parts );
			foreach ( array_keys( $parts ) as $part ) {
				$more['required'] = $more['required'] || $yes( $part . '_required' );
			}
		}
		if ( 'checkbox' === $as ) {
			$label        = dig( $field, 'gdpr_description', dig( $field, 'consent_description', $label ) );
			$more['help'] = '';
		} elseif ( in_array( $as, CHOICES, true ) ) {
			$list            = (array) dig( $field, 'options', array() );
			$chosen          = array_column( array_filter( $list, function ( $one ) { return in_array( dig( $one, 'default', false ), array( true, 1, '1', 'true' ), true ); } ), 'label' );
			$more['options'] = array_column( $list, 'label' );
			$more['value']   = 'checkboxes' !== $as && $chosen ? $chosen[0] : '';
		}
		$form['fields'][] = taken_field( $as, $label, $more );
	}
	$mails      = (array) dig( $data, 'notifications', array() );
	$form['to'] = 'routing' === dig( reset( $mails ), 'email-recipients' ) ? '-' : (string) dig( reset( $mails ), 'recipients' );
	return $form;
}

/**
 * Takes over a form, as a draft.
 *
 * @param string $key Source, such as cf7:12.
 * @return array|\WP_Error id, title and lost.
 */
function import_form( $key ) {
	$all = forms_to_import();
	if ( ! isset( $all[ $key ] ) ) {
		return new \WP_Error( 'openplug_no_form', __( 'This form is not there any more.', 'openplug-forms' ), array( 'status' => 404 ) );
	}
	$read = read_foreign( $key );
	if ( ! $read ) {
		/* translators: %s: name of a form. */
		return new \WP_Error( 'openplug_unreadable', sprintf( __( 'Nothing could be read in “%s”.', 'openplug-forms' ), $all[ $key ]['title'] ), array( 'status' => 409 ) );
	}
	// Two fields must not have the same name, and none may be empty.
	foreach ( $read['fields'] as $place => $field ) {
		$read['fields'][ $place ] += array( 'name' => '' );
	}
	$to = clean_addresses( $read['to'] );
	$id = make_form(
		array(
			'title'  => $all[ $key ]['title'],
			'fields' => $read['fields'],
			'button' => '' !== trim( $read['button'] ) ? sanitize_text_field( $read['button'] ) : __( 'Send', 'openplug-forms' ),
			'thanks' => sanitize_textarea_field( $read['thanks'] ),
		),
		'' !== $to ? $to : clean_addresses( get_option( 'admin_email' ) ),
		clean_rules( $read['rules'] ),
		'draft'
	);
	if ( ! $id ) {
		return new \WP_Error( 'openplug_not_saved', __( 'The form could not be saved. Nothing has changed: try again.', 'openplug-forms' ), array( 'status' => 500 ) );
	}
	if ( '' !== $read['subject'] ) {
		update_post_meta( $id, META, wp_slash( clean_form_settings( array( 'subject' => $read['subject'] ) + form_settings( $id ) ) ) );
	}
	update_post_meta( $id, SOURCE, $key );
	History::way( 'openplug-forms/move-form', array( 'id' => $id, 'to' => 'trash' ), array(), array( 'post-' . $id => get_post_field( 'post_title', $id, 'raw' ) ) );
	return array( 'id' => $id, 'title' => get_post_field( 'post_title', $id, 'raw' ), 'lost' => array_values( array_unique( array_map( 'sanitize_text_field', $read['lost'] ) ) ) );
}

/**
 * Whether there is a form of another plugin that was not taken yet.
 *
 * @return bool
 */
function can_import() {
	return (bool) wp_list_filter( forms_to_import(), array( 'taken' => 0 ) );
}

/**
 * Prints the forms of the other plugins, to choose.
 */
function render_import() {
	$all = forms_to_import();
	echo '<p class="opforms-back"><a href="' . esc_url( settings()->url( 'forms' ) ) . '">' . ( is_rtl() ? '&rarr;' : '&larr;' ) . ' ' . esc_html__( 'All forms', 'openplug-forms' ) . '</a></p>';
	if ( ! $all ) {
		settings()->nothing( __( 'No forms of other plugins here', 'openplug-forms' ), implode( ', ', import_sources() ) );
		return;
	}
	echo '<section class="card openplug-panel"><div class="openplug-head"><h2>' . esc_html__( 'Take over your forms', 'openplug-forms' ) . '</h2><p>' . esc_html__( 'Fields, choices, who gets the messages and the words of thanks are copied. The copies are not published: look at them first. The old forms stay as they are, with their messages.', 'openplug-forms' ) . '</p></div><div class="openplug-body">';
	open_action( 'import' );
	echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Forms', 'openplug-forms' ) . '</legend>';
	foreach ( $all as $key => $form ) {
		echo '<p><label><input type="checkbox" name="sources[]" value="' . esc_attr( $key ) . '"' . checked( ! $form['taken'], true, false ) . '> <strong>' . esc_html( $form['title'] ) . '</strong> <span class="description">' . esc_html( $form['plugin'] ) . '</span></label>' . ( $form['taken'] ? ' · <a href="' . esc_url( settings()->url( 'forms', array( 'preview' => $form['taken'] ) ) ) . '">' . esc_html__( 'Already copied: see it', 'openplug-forms' ) . '</a>' : '' ) . '</p>';
	}
	echo '</fieldset><p><button type="submit" class="button button-primary">' . esc_html__( 'Copy the chosen ones', 'openplug-forms' ) . '</button></p></form></div></section>';
	render_swap();
}

/**
 * Copies the chosen forms.
 */
function handle_import() {
	check_admin_referer( 'openplug_forms_import' );
	if ( ! current_user_can( MAKERS ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-forms' ), '', array( 'response' => 403 ) );
	}
	$keys  = isset( $_POST['sources'] ) && is_array( $_POST['sources'] ) ? array_map( 'sanitize_text_field', array_filter( wp_unslash( $_POST['sources'] ), 'is_string' ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Cleaned here.
	$done  = 0;
	$notes = array();
	foreach ( $keys as $key ) {
		$form = import_form( $key );
		if ( is_wp_error( $form ) ) {
			$notes[] = $form->get_error_message();
			continue;
		}
		++$done;
		if ( $form['lost'] ) {
			/* translators: 1: name of a form, 2: names of fields. */
			$notes[] = sprintf( __( 'In “%1$s” these could not be copied: %2$s.', 'openplug-forms' ), $form['title'], implode( ', ', $form['lost'] ) );
		}
	}
	if ( ! $keys ) {
		settings()->finish( 'forms', esc_html__( 'Choose at least one form.', 'openplug-forms' ), 'error', array( 'import' => 1 ) );
	}
	/* translators: %s: number of forms. */
	$text = $done ? sprintf( _n( '%s form copied. Look at it, then put it on its pages in place of the old one, here below.', '%s forms copied. Look at them, then put them on their pages in place of the old ones, here below.', $done, 'openplug-forms' ), number_format_i18n( $done ) ) : __( 'No form was copied.', 'openplug-forms' );
	settings()->finish( 'forms', esc_html( trim( $text . ' ' . implode( ' ', $notes ) ) ), $done && ! $notes ? 'success' : 'warning', array( 'import' => 1 ) );
}
