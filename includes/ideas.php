<?php
/**
 * Two things the AI connected to WordPress does here: a form from a sentence, and the first version of an answer.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

const ANSWER_IDEA = 'openplug_forms_answer';

Ai::offer( ANSWER_IDEA, __NAMESPACE__ . '\\answer_idea' );

/**
 * Prints the box where a form is described.
 */
function render_describe() {
	if ( ! Ai::ready() ) {
		Ai::bar( __( 'Describe the form you need, and have it made', 'openplug-forms' ), '' );
		return;
	}
	$typed = typed();
	open_action( 'describe', 'opforms-describe' );
	echo '<label for="opforms-describe"><strong>' . esc_html__( 'Or say what you need, and your AI makes it', 'openplug-forms' ) . '</strong></label><div><input type="text" id="opforms-describe" name="wish" class="large-text" maxlength="600" required placeholder="' . esc_attr__( 'A form to book a table: day, time, how many people, allergies', 'openplug-forms' ) . '" value="' . esc_attr( isset( $typed['wish'] ) ? $typed['wish'] : '' ) . '"><button type="submit" class="button"><span class="dashicons dashicons-lightbulb" aria-hidden="true"></span> ' . esc_html__( 'Make it', 'openplug-forms' ) . '</button></div>';
	echo isset( $typed['wish'] ) && '' !== $typed['error'] ? '<p class="openplug-error" role="alert">' . esc_html( $typed['error'] ) . '</p>' : '';
	echo '</form>';
}

/**
 * Makes the form that was described, and shows it.
 */
function handle_describe() {
	check_admin_referer( 'openplug_forms_describe' );
	$wish = isset( $_POST['wish'] ) && is_string( $_POST['wish'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['wish'] ) ), 0, 600 ) : '';
	if ( ! current_user_can( MAKERS ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-forms' ), '', array( 'response' => 403 ) );
	}
	$form = '' === $wish ? new \WP_Error( 'openplug_empty', __( 'Write what the form is for.', 'openplug-forms' ) ) : described_form( $wish );
	$made = is_wp_error( $form ) ? $form : create_form( $form + array( 'to' => get_option( 'admin_email' ) ) );
	if ( is_wp_error( $made ) ) {
		typed(
			array(
				'wish'  => $wish,
				'error' => $made->get_error_message(),
			) + typed()
		);
		return;
	}
	/* translators: %s: email address. */
	settings()->finish( 'forms', esc_html( sprintf( __( 'Your AI made this form: look at every field, and change what is not right. It is on no page yet, and its messages go to %s.', 'openplug-forms' ), get_option( 'admin_email' ) ) ), 'success', array( 'preview' => $made['form']['id'], 'made' => 1 ) );
}

/**
 * Asks the AI for the fields of a form.
 *
 * @param string $wish What the form is for, in the words of a person.
 * @return array|\WP_Error Input of create_form(), without "to".
 */
function described_form( $wish ) {
	$input = actions()['create-form']['input']['fields'];
	$rules = 'Design a form for a website from what a person asks. Write labels, choices and button in the language of the request, or of the site if it is not clear.
Ask only what is needed to answer: few fields, short labels, the right type for each one. Put together with "half" the ones that go side by side. Never set the property "name": it is made from the label.
Do not write the consent to use the data: it is added after. No price that was not given.
"fields" is a JSON list, written as a text. Each field follows this schema: ' . wp_json_encode( $input['items'] );
	$answer = Ai::ask(
		$rules,
		array(
			'request'       => $wish,
			'site_language' => get_locale(),
		),
		array(
			'title'  => 'Name of the form, two or three words',
			'button' => 'Words of the button',
			'fields' => 'The JSON list of the fields',
		)
	);
	if ( is_wp_error( $answer ) ) {
		return $answer;
	}
	$fields = json_decode( preg_replace( '~^\s*```(?:json)?\s*|\s*```\s*$~', '', $answer['fields'] ), true );
	$fields = is_array( $fields ) ? array_slice( array_values( array_filter( $fields, 'is_array' ) ), 0, 40 ) : array();
	$right  = $fields ? rest_validate_value_from_schema( $fields, $input, 'fields' ) : false;
	if ( true !== $right ) {
		return new \WP_Error( 'openplug_ai', __( 'Your AI did not make a form that works. Say it in other words, or start from a ready one.', 'openplug-forms' ) );
	}
	$answer['fields'] = rest_sanitize_value_from_schema( $fields, $input, 'fields' );
	// The consent is the one of the ready forms, with the link to the privacy policy of the site.
	$consent = wp_list_filter( ready_forms()['contact']['fields'], array( 'name' => 'privacy' ) );
	if ( $consent && ! wp_list_filter( $answer['fields'], array( 'name' => 'privacy' ) ) ) {
		$answer['fields'][] = array_intersect_key( reset( $consent ), $input['items']['properties'] );
	}
	return $answer;
}

/**
 * Writes the first version of an answer to a message.
 *
 * @param string[] $sent entry: ID of the message.
 * @return string|\WP_Error
 */
function answer_idea( array $sent ) {
	$post = get_post( isset( $sent['entry'] ) ? absint( $sent['entry'] ) : 0 );
	if ( ! $post || ENTRY !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
		return new \WP_Error( 'openplug_wrong_input', __( 'You are not allowed to do this.', 'openplug-forms' ) );
	}
	$message = array();
	foreach ( entry_rows( $post->ID ) as $name => $row ) {
		// Who they are is not needed to answer: it stays here.
		$value = implode( ', ', array_filter( (array) $row['value'], 'is_scalar' ) );
		if ( '' !== trim( $value ) && ! in_array( $row['type'], array( 'email', 'tel', 'address', 'file', 'hidden', 'signature', 'checkbox' ), true ) && ! preg_match( '/name$|phone|email/i', $name ) ) {
			$message[] = $row['label'] . ': ' . $value;
		}
	}
	$before = array_slice( array_column( wp_list_filter( talk( $post->ID ), array( 'kind' => 'answer' ) ), 'text' ), -3 );
	$answer = Ai::ask(
		'Write the first version of the answer to a message that arrived from the form of a website. A person will read it, correct it and send it by email.
Write in the language of the message, politely and simply, in a few short paragraphs. Where something has to be said that you do not know, such as a price, a date or whether there is room, leave a gap in square brackets that says what goes there. No subject. Close with the name of the site.',
		array_filter(
			array(
				'site'             => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) . ': ' . wp_specialchars_decode( (string) get_bloginfo( 'description' ), ENT_QUOTES ),
				'message'          => mb_substr( implode( "\n", $message ), 0, 6000 ),
				'already_answered' => $before,
			)
		),
		array( 'text' => 'The answer' )
	);
	return is_wp_error( $answer ) ? $answer : $answer['text'];
}
