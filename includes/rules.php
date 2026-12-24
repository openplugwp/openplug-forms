<?php
/**
 * The right person, the right answer: who receives a message, and what the visitor reads, by one of the answers.
 *
 * What a visitor sends only chooses among the rules of the form. An address never comes from there.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/** Kinds of field a rule can look at: those with choices written by who made the form. */
const CHOICES = array( 'select', 'radio', 'checkboxes' );

/**
 * Cleans the rules of a form.
 *
 * @param mixed $input Rules.
 * @return array[] Each with field, is, to and success.
 */
function clean_rules( $input ) {
	$rules = array();
	foreach ( array_slice( is_array( $input ) ? $input : array(), 0, 50 ) as $rule ) {
		$rule = array_merge( array( 'field' => '', 'is' => '', 'to' => '', 'success' => '' ), is_array( $rule ) ? array_filter( $rule, 'is_scalar' ) : array() );
		if ( '' !== trim( implode( '', array_intersect_key( $rule, array_flip( array( 'field', 'is', 'to', 'success' ) ) ) ) ) ) {
			$rules[] = array(
				'field'   => sanitize_text_field( (string) $rule['field'] ),
				// Compared with the choice as it is written in the form, so it stays as it is.
				'is'      => trim( as_read( wp_check_invalid_utf8( (string) $rule['is'] ) ) ),
				'to'      => clean_addresses( $rule['to'] ),
				'success' => sanitize_textarea_field( (string) $rule['success'] ),
			);
		}
	}
	return $rules;
}

/**
 * Whether a rule says which answer it waits for.
 *
 * @param array $rule Rule.
 * @return bool
 */
function can_apply( array $rule ) {
	return '' !== $rule['field'] && '' !== $rule['is'];
}

/**
 * Rules that fit the answers.
 *
 * @param array   $settings Settings of the form.
 * @param array[] $rows     What was received.
 * @return array[] By their place in the settings.
 */
function matching_rules( array $settings, array $rows ) {
	$found = array();
	foreach ( clean_rules( $settings['rules'] ) as $place => $rule ) {
		$name = '' === $rule['field'] ? '' : clean_name( $rule['field'] );
		if ( '' !== $name && '' !== $rule['is'] && isset( $rows[ $name ] ) && in_array( $rows[ $name ]['type'], CHOICES, true ) && in_array( $rule['is'], (array) $rows[ $name ]['value'], true ) ) {
			$found[ $place ] = $rule;
		}
	}
	return $found;
}

/**
 * Who receives a message: those of the rules that fit or, when none does, those of the form.
 *
 * @param array   $settings Settings of the form.
 * @param array[] $rows     What was received.
 * @return string[]
 */
function recipients( array $settings, array $rows ) {
	$to = clean_addresses( implode( ',', array_column( matching_rules( $settings, $rows ), 'to' ) ) );
	$to = '' !== $to ? $to : ( '' !== $settings['to'] ? $settings['to'] : (string) get_option( 'admin_email' ) );
	return array_values( array_filter( array_map( 'trim', explode( ',', $to ) ), 'strlen' ) );
}

/**
 * The rule that decides what the visitor reads: the first that has something to say.
 *
 * @param array   $settings Settings of the form.
 * @param array[] $rows     What was received.
 * @return int|null Its place, or null.
 */
function answering_rule( array $settings, array $rows ) {
	foreach ( matching_rules( $settings, $rows ) as $place => $rule ) {
		if ( '' !== $rule['success'] ) {
			return $place;
		}
	}
	return null;
}

/**
 * Message after sending.
 *
 * @param int      $id    Form ID.
 * @param int|null $place Rule that decides it, if there is one.
 * @return string
 */
function success_message( $id, $place = null ) {
	$settings = form_settings( $id );
	$rules    = null === $place ? array() : clean_rules( $settings['rules'] );
	$text     = isset( $rules[ $place ] ) && '' !== $rules[ $place ]['success'] ? $rules[ $place ]['success'] : $settings['success'];
	return '' !== $text ? in_language( $text, $id ) : __( 'Thank you. Your message has been sent.', 'openplug-forms' );
}

/**
 * What in a form cannot work, in plain words.
 *
 * @param int $id Form ID.
 * @return string[]
 */
function form_problems( $id ) {
	$problems = array();
	$fields   = form_fields( $id );
	if ( ! $fields ) {
		return array( __( 'It has no fields yet.', 'openplug-forms' ) );
	}
	foreach ( $fields as $name => $field ) {
		if ( in_array( $field['type'], CHOICES, true ) && ! field_options( $field ) ) {
			/* translators: %s: name of a field. */
			$problems[] = sprintf( $field['required'] ? __( '“%s” has no choices, and nobody can send the form without one.', 'openplug-forms' ) : __( '“%s” has no choices.', 'openplug-forms' ), plain_label( $field, $name ) );
		} elseif ( in_array( $field['type'], CHOICES, true ) && field_options( $field ) === example_choices() ) {
			/* translators: %s: name of a field. */
			$problems[] = sprintf( __( '“%s” still has the two choices of the example: write your own.', 'openplug-forms' ), plain_label( $field, $name ) );
		}
	}
	foreach ( clean_rules( form_settings( $id )['rules'] ) as $rule ) {
		$name = '' === $rule['field'] ? '' : clean_name( $rule['field'] );
		if ( '' === $name || '' === $rule['is'] || ( '' === $rule['to'] && '' === $rule['success'] ) ) {
			$problems[] = __( 'One of the rules about who receives the messages is not complete.', 'openplug-forms' );
		} elseif ( ! isset( $fields[ $name ] ) || ! in_array( $rule['is'], field_options( $fields[ $name ] ), true ) ) {
			/* translators: %s: one of the choices of a field. */
			$problems[] = sprintf( __( 'A rule waits for the answer “%s”, which is not in the form any more.', 'openplug-forms' ), $rule['is'] );
		}
	}
	$priced = array_filter(
		$fields,
		function ( $field ) {
			return in_array( $field['type'], CHOICES, true ) ? (bool) option_prices( $field ) : in_array( $field['type'], PRICED, true ) && null !== amount( $field['price'] );
		}
	);
	$totals = wp_list_filter( $fields, array( 'type' => 'total' ) );
	if ( $priced && ! $totals ) {
		$problems[] = __( 'It has prices but no total: add the field “Total of the prices”, or visitors do not see them.', 'openplug-forms' );
	} elseif ( $totals && ! $priced ) {
		$problems[] = __( 'It has a total, but no choice has a price: open a field with choices and write the prices.', 'openplug-forms' );
	}
	$problems = array_merge( $problems, connection_problems( form_settings( $id ), $fields ) );
	return array_values( array_unique( $problems ) );
}
