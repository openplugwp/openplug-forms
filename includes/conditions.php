<?php
/**
 * Fields shown only after a certain answer.
 *
 * The browser hides them and leaves them out of the request (assets/form.js). The rules are applied
 * here again, so that a field nobody saw is never reported as missing.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Answers that show a field. None: any answer does.
 *
 * @param array $field Field.
 * @return string[]
 */
function wanted_answers( array $field ) {
	return field_options( array( 'options' => $field['showIs'] ) );
}

/**
 * Whether a field is on screen, given the other answers.
 *
 * @param string   $name   Field name.
 * @param array[]  $fields Fields of the form.
 * @param array    $sent   Values as they arrived.
 * @param string[] $seen   Fields already followed, against rules that go round in circles.
 * @return bool
 */
function is_shown( $name, array $fields, array $sent, array $seen = array() ) {
	$source = $fields[ $name ]['showIf'];
	if ( '' === $source || ! isset( $fields[ $source ] ) || in_array( $source, $seen, true ) ) {
		return true;
	}
	if ( ! is_shown( $source, $fields, $sent, array_merge( $seen, array( $name ) ) ) ) {
		return false;
	}
	$answers = array();
	foreach ( isset( $sent[ $source ] ) ? (array) $sent[ $source ] : array() as $value ) {
		if ( is_string( $value ) && '' !== trim( $value ) ) {
			$answers[] = trim( $value );
		}
	}
	$wanted = wanted_answers( $fields[ $name ] );
	return $wanted ? (bool) array_intersect( $wanted, $answers ) : (bool) $answers;
}
