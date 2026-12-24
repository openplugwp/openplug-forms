<?php
/**
 * Fields that are more than a box: prices and their total, stars, an address, a signature, several files.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/** Kinds of field that can have a price: each choice its own, a number for each unit, a box when it is ticked. */
const PRICED = array( 'select', 'radio', 'checkboxes', 'number', 'checkbox' );

/** Most files of one field. */
const MOST_FILES = 10;

/** Largest drawn signature, in bytes. */
const SIGNATURE_SIZE = 300000;

/**
 * Parts an address can have: name, and what the browser fills them in with.
 *
 * @return array[]
 */
function address_parts() {
	return array(
		'street'   => array( __( 'Street and number', 'openplug-forms' ), 'street-address' ),
		'postcode' => array( __( 'Postcode', 'openplug-forms' ), 'postal-code' ),
		'city'     => array( __( 'City', 'openplug-forms' ), 'address-level2' ),
		'province' => array( __( 'Province or state', 'openplug-forms' ), 'address-level1' ),
		'country'  => array( __( 'Country', 'openplug-forms' ), 'country-name' ),
	);
}

/**
 * Parts an address field asks for. Street and city are always there.
 *
 * @param array $field Attributes.
 * @return string[]
 */
function asked_parts( array $field ) {
	$asked = array_merge( array( 'street', 'city' ), array_map( 'trim', explode( ',', $field['parts'] ) ) );
	return array_values( array_intersect( array_keys( address_parts() ), $asked ) );
}

/**
 * How many stars a field has.
 *
 * @param array $field Attributes.
 * @return int
 */
function star_count( array $field ) {
	return is_numeric( $field['max'] ) ? max( 3, min( 10, (int) $field['max'] ) ) : 5;
}

/**
 * How many files a field takes.
 *
 * @param array $field Attributes.
 * @return int
 */
function file_count( array $field ) {
	return is_numeric( $field['max'] ) ? max( 1, min( MOST_FILES, (int) $field['max'] ) ) : 1;
}

/**
 * An amount as a number. People write "12,50" as well as "12.50".
 *
 * @param mixed $text Amount.
 * @return float|null Null if there is none.
 */
function amount( $text ) {
	$text = str_replace( array( ' ', "\xc2\xa0", "'" ), '', trim( is_scalar( $text ) ? (string) $text : '' ) );
	// 1.000 and 1,250.50 are over a thousand: a price has no more than two decimals.
	if ( preg_match( '/^-?[1-9]\d{0,2}([.,])\d{3}(\1\d{3})*((?!\1)[.,]\d{1,2})?$/', $text, $found ) ) {
		$text = str_replace( $found[1], '', $text );
	}
	$text = str_replace( ',', '.', $text );
	return is_numeric( $text ) && abs( (float) $text ) < 1e9 ? round( (float) $text, 2 ) : null;
}

/**
 * Cents of a price, once or many times. form.js does the same sum: with another one, half a cent would go up here
 * and down there.
 *
 * @param float|null $price Price.
 * @param float      $times How many.
 * @return float
 */
function cents( $price, $times = 1 ) {
	return floor( round( (float) $price * 100 ) * $times + 0.5 );
}

/**
 * Prices of the choices of a field, by choice. The two lists are written line by line.
 *
 * @param array $field Attributes.
 * @return float[]
 */
function option_prices( array $field ) {
	$prices  = explode( "\n", $field['prices'] );
	$options = array();
	foreach ( explode( "\n", $field['options'] ) as $line => $option ) {
		$option = trim( as_read( trim( $option ) ) );
		$price  = amount( isset( $prices[ $line ] ) ? $prices[ $line ] : '' );
		if ( '' !== $option && null !== $price && ! isset( $options[ $option ] ) ) {
			$options[ $option ] = $price;
		}
	}
	return $options;
}

/**
 * What an answer costs.
 *
 * @param array $field Attributes.
 * @param mixed $sent  Answer as it arrived, already found right.
 * @return float Cents.
 */
function answer_price( array $field, $sent ) {
	if ( in_array( $field['type'], CHOICES, true ) ) {
		$prices = option_prices( $field );
		$sum    = 0;
		foreach ( array_unique( array_filter( (array) $sent, 'is_string' ) ) as $option ) {
			$option = trim( $option );
			$sum   += isset( $prices[ $option ] ) ? cents( $prices[ $option ] ) : 0;
		}
		return (float) $sum;
	}
	$price = amount( $field['price'] );
	if ( null === $price || ! is_string( $sent ) ) {
		return 0.0;
	}
	if ( 'checkbox' === $field['type'] ) {
		return '1' === trim( $sent ) ? cents( $price ) : 0.0;
	}
	return 'number' === $field['type'] && is_numeric( trim( $sent ) ) ? cents( $price, max( 0, (float) $sent ) ) : 0.0;
}

/**
 * The total of a form, worked out here: what the browser says is never used.
 *
 * @param array   $total  The field of the total.
 * @param array[] $fields Fields on screen, by name.
 * @param array   $sent   Values as they arrived.
 * @return float
 */
function total_of( array $total, array $fields, array $sent ) {
	$sum = cents( amount( $total['price'] ) );
	foreach ( $fields as $name => $field ) {
		if ( in_array( $field['type'], PRICED, true ) && isset( $sent[ $name ] ) ) {
			$sum += answer_price( $field, $sent[ $name ] );
		}
	}
	return $sum / 100;
}

/**
 * Currency of a total, as its three letters.
 *
 * @param string $code Currency.
 * @return string
 */
function currency( $code ) {
	$code = strtoupper( trim( $code ) );
	return preg_match( '/^[A-Z]{3}$/', $code ) ? $code : 'EUR';
}

/**
 * An amount as people read it, in the language of the moment.
 *
 * @param float  $amount   Amount.
 * @param string $currency Three letters.
 * @return string
 */
function money( $amount, $currency ) {
	$currency = currency( $currency );
	if ( class_exists( 'NumberFormatter' ) ) {
		$format = new \NumberFormatter( determine_locale(), \NumberFormatter::CURRENCY );
		$format->setAttribute( \NumberFormatter::ROUNDING_MODE, \NumberFormatter::ROUND_HALFUP ); // As browsers do.
		$text   = $format->formatCurrency( (float) $amount, $currency );
		if ( is_string( $text ) && '' !== $text ) {
			return $text;
		}
	}
	return number_format_i18n( $amount, 2 ) . ' ' . $currency;
}

/**
 * Currency of a form: the one of its total.
 *
 * @param array[] $fields Fields.
 * @return string Empty without a total.
 */
function form_currency( array $fields ) {
	$total = wp_list_filter( $fields, array( 'type' => 'total' ) );
	return $total ? currency( reset( $total )['currency'] ) : '';
}

/**
 * Reads an address.
 *
 * @param array $field Attributes.
 * @param mixed $value What was sent: its parts by name.
 * @return string|\WP_Error On one line.
 */
function clean_address( array $field, $value ) {
	$value = is_array( $value ) ? $value : array( 'street' => $value );
	$parts = array();
	foreach ( asked_parts( $field ) as $part ) {
		$text = isset( $value[ $part ] ) && is_string( $value[ $part ] ) ? trim( $value[ $part ] ) : '';
		if ( mb_strlen( $text ) > 200 ) {
			return new \WP_Error( 'long', __( 'This is too long.', 'openplug-forms' ) );
		}
		$parts[ $part ] = sanitize_text_field( $text );
	}
	$given = array_filter( $parts, 'strlen' );
	if ( ( $given || $field['required'] ) && ( '' === $parts['street'] || '' === $parts['city'] ) ) {
		return new \WP_Error( 'required', __( 'Write at least the street and the city.', 'openplug-forms' ) );
	}
	$place = trim( ( isset( $parts['postcode'] ) ? $parts['postcode'] : '' ) . ' ' . $parts['city'] );
	return implode( ', ', array_filter( array( $parts['street'], $place, isset( $parts['province'] ) ? $parts['province'] : '', isset( $parts['country'] ) ? $parts['country'] : '' ), 'strlen' ) );
}

/**
 * The drawing of a signature, checked and drawn again so that it is only a picture.
 *
 * @param mixed $value What was sent: typed and drawn.
 * @return string PNG, or empty.
 */
function drawn_signature( $value ) {
	$data = is_array( $value ) && isset( $value['drawn'] ) && is_string( $value['drawn'] ) ? $value['drawn'] : '';
	if ( 0 !== strpos( $data, 'data:image/png;base64,' ) || strlen( $data ) > SIGNATURE_SIZE * 1.4 ) {
		return '';
	}
	$raw  = base64_decode( substr( $data, 22 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- The picture a browser makes.
	$size = $raw ? @getimagesizefromstring( $raw ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- Strangers choose it.
	if ( ! $size || IMAGETYPE_PNG !== $size[2] || $size[0] > 2400 || $size[1] > 1200 || $size[0] < 10 || $size[1] < 10 ) {
		return '';
	}
	if ( ! function_exists( 'imagecreatefromstring' ) ) {
		return $raw;
	}
	$image = @imagecreatefromstring( $raw ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( ! $image ) {
		return '';
	}
	$paper = imagecreatetruecolor( $size[0], $size[1] );
	imagefill( $paper, 0, 0, imagecolorallocate( $paper, 255, 255, 255 ) );
	imagecopy( $paper, $image, 0, 0, 0, 0, $size[0], $size[1] );
	ob_start();
	imagepng( $paper );
	return (string) ob_get_clean();
}

/**
 * Reads a signature: the name that was typed, or a word for the one that was drawn.
 *
 * @param array $field Attributes.
 * @param mixed $value What was sent: typed and drawn.
 * @return string|\WP_Error
 */
function clean_signature( array $field, $value ) {
	$typed = is_array( $value ) ? ( isset( $value['typed'] ) ? $value['typed'] : '' ) : $value;
	$typed = is_string( $typed ) ? trim( $typed ) : '';
	if ( mb_strlen( $typed ) > 200 ) {
		return new \WP_Error( 'long', __( 'This is too long.', 'openplug-forms' ) );
	}
	$typed = sanitize_text_field( $typed );
	if ( '' !== drawn_signature( $value ) ) {
		$drawn = in_site_language(
			function () {
				return __( 'Signed by hand', 'openplug-forms' );
			}
		);
		return '' === $typed ? $drawn : $typed . ' (' . $drawn . ')';
	}
	return '' === $typed && $field['required'] ? new \WP_Error( 'required', __( 'Draw your signature, or type your name.', 'openplug-forms' ) ) : $typed;
}

/**
 * Keeps the drawing of a signature with the files.
 *
 * @param string $png Picture.
 * @return string|\WP_Error Path.
 */
function keep_signature( $png ) {
	prepare_folder();
	$path = files_folder() . '/' . bin2hex( random_bytes( 16 ) ) . '.png';
	return file_put_contents( $path, $png ) ? $path : new \WP_Error( 'file', __( 'The signature could not be kept. Try again.', 'openplug-forms' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/**
 * Files of an answer.
 *
 * @param array $row Field of an entry.
 * @return array[] Each with title (the name the visitor gave it) and path.
 */
function row_files( array $row ) {
	$kept   = ! empty( $row['files'] ) ? (array) $row['files'] : ( ! empty( $row['file'] ) ? array( $row['file'] ) : array() );
	$titles = 'signature' === $row['type'] ? array( 'signature.png' ) : (array) $row['value'];
	$files  = array();
	foreach ( array_values( $kept ) as $place => $file ) {
		$files[] = array(
			'title' => isset( $titles[ $place ] ) ? (string) $titles[ $place ] : wp_basename( $file ),
			'path'  => files_folder() . '/' . wp_basename( $file ),
		);
	}
	return $files;
}

/**
 * Kind of a picture that can be shown on the page of a message. Read from the file, not from its name.
 *
 * @param string $path File.
 * @return string Empty if it is not one.
 */
function picture_kind( $path ) {
	$kind = is_file( $path ) ? wp_get_image_mime( $path ) : '';
	return in_array( $kind, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true ) ? $kind : '';
}

/**
 * Prints the inside of the fields of this file, for render_field().
 *
 * @param array  $field  Attributes.
 * @param string $input  Name of the input.
 * @param string $id     ID of the input.
 * @param string $common Attributes every input has.
 * @param array  $given  What was typed before a mistake.
 * @param bool   $needed Whether it is required now.
 * @return string
 */
function render_special( array $field, $input, $id, $common, array $given, $needed ) {
	if ( 'signature' === $field['type'] ) {
		return '<div class="openplug-form__sign" hidden><canvas aria-hidden="true"></canvas><button type="button" class="openplug-form__clear">' . esc_html__( 'Clear', 'openplug-forms' ) . '</button><input type="hidden" name="' . esc_attr( $input ) . '[drawn]" value=""></div>'
			. '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '[typed]" value="' . esc_attr( isset( $given['typed'] ) ? $given['typed'] : '' ) . '" autocomplete="name" placeholder="' . esc_attr__( 'Type your name', 'openplug-forms' ) . '" data-or="' . esc_attr__( 'Or type your name', 'openplug-forms' ) . '"' . $common . '>';
	}
	$html = '<div class="openplug-form__parts">';
	foreach ( asked_parts( $field ) as $part ) {
		list( $label, $complete ) = address_parts()[ $part ];
		$must                     = $needed && in_array( $part, array( 'street', 'city' ), true );
		$html                    .= '<label class="is-' . $part . '"><span>' . esc_html( $label ) . '</span><input type="text" name="' . esc_attr( $input . '[' . $part . ']' ) . '" value="' . esc_attr( isset( $given[ $part ] ) ? $given[ $part ] : '' ) . '" autocomplete="' . esc_attr( $complete ) . '"' . ( $must ? ' required' : '' ) . ( in_array( $part, array( 'street', 'city' ), true ) ? ' data-must' : '' ) . $common . '></label>';
	}
	return $html . '</div>';
}
