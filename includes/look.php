<?php
/**
 * Style of a form: what the controls of the block become on the page.
 *
 * Colors, font and border of the whole form are handled by WordPress, like for any other block. Here are
 * the parts it cannot reach: fields, labels and button. What is left alone keeps the style of the theme.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Attributes of the block that hold the style.
 *
 * @return array
 */
function look_attributes() {
	$text   = array( 'type' => 'string', 'default' => '' );
	$number = array( 'type' => 'number' );
	return array(
		'gap'              => $text,
		'fieldText'        => $text,
		'fieldBackground'  => $text,
		'fieldBorderColor' => $text,
		'fieldBorder'      => $number,
		'fieldRadius'      => $number,
		'fieldPadding'     => $number,
		'labelColor'       => $text,
		'labelSize'        => $text,
		'labelWeight'      => $text,
		'buttonText'       => $text,
		'buttonBackground' => $text,
		'buttonRadius'     => $number,
		'buttonAlign'      => $text,
	);
}

/**
 * A preset of the theme, or a color written by hand, as CSS.
 *
 * @param mixed $value Value, such as var:preset|color|accent or #ffffff.
 * @return string Empty if it is not one of the two.
 */
function css_value( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';
	if ( preg_match( '/^var:preset\|(color|spacing|font-size)\|([\w-]+)$/', $value, $part ) ) {
		return 'var(--wp--preset--' . $part[1] . '--' . _wp_to_kebab_case( $part[2] ) . ')';
	}
	return preg_match( '/^(?:#[0-9a-f]{3,8}|(?:rgb|hsl)a?\([\d.,%\s\/deg]+\))$/i', $value ) ? $value : '';
}

/**
 * CSS declarations as text, without the empty ones.
 *
 * @param array $rules Property => value.
 * @return string
 */
function css_rules( array $rules ) {
	$css = '';
	foreach ( $rules as $property => $value ) {
		$css .= '' === $value ? '' : $property . ':' . $value . ';';
	}
	return $css;
}

/**
 * Inline styles of the parts of a form.
 *
 * @param array $attributes Attributes of the block.
 * @return array{form:string,row:string,button:string}
 */
function form_look( array $attributes ) {
	$value  = function ( $key ) use ( $attributes ) {
		return css_value( isset( $attributes[ $key ] ) ? $attributes[ $key ] : '' );
	};
	$pixels = function ( $key ) use ( $attributes ) {
		return isset( $attributes[ $key ] ) && is_numeric( $attributes[ $key ] ) ? min( 100, max( 0, (int) $attributes[ $key ] ) ) . 'px' : '';
	};
	$weight = isset( $attributes['labelWeight'] ) ? $attributes['labelWeight'] : '';
	$align  = isset( $attributes['buttonAlign'] ) ? $attributes['buttonAlign'] : '';
	return array(
		'form'   => css_rules(
			array(
				'--opforms-gap'          => $value( 'gap' ),
				'--opforms-text'         => $value( 'fieldText' ),
				'--opforms-background'   => $value( 'fieldBackground' ),
				'--opforms-border-color' => $value( 'fieldBorderColor' ),
				'--opforms-border'       => $pixels( 'fieldBorder' ),
				'--opforms-radius'       => $pixels( 'fieldRadius' ),
				'--opforms-padding'      => $pixels( 'fieldPadding' ),
				'--opforms-label'        => $value( 'labelColor' ),
				'--opforms-label-size'   => $value( 'labelSize' ),
				'--opforms-label-weight' => in_array( $weight, array( '400', '500', '600', '700' ), true ) ? $weight : '',
				// Ticks in the color of the button.
				'accent-color'           => $value( 'buttonBackground' ),
			)
		),
		'row'    => in_array( $align, array( 'center', 'right' ), true ) ? 'text-align:' . $align . ';' : '',
		'button' => css_rules(
			array(
				'color'            => $value( 'buttonText' ),
				'background-color' => $value( 'buttonBackground' ),
				'border-color'     => $value( 'buttonBackground' ),
				'border-radius'    => $pixels( 'buttonRadius' ),
				'width'            => 'full' === $align ? '100%' : '',
			)
		),
	);
}
