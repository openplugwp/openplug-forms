<?php
/**
 * A form before it is on a page, with the style of the theme, and a test that goes all the way to the mailbox.
 *
 * Only for who can edit the form. A test is never kept among the messages.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

add_action( 'template_redirect', __NAMESPACE__ . '\\render_preview', 0 );
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'openplug-forms/v1',
			'/test',
			array(
				'methods'             => 'POST',
				'callback'            => __NAMESPACE__ . '\\rest_test',
				'permission_callback' => function ( $request ) {
					return current_user_can( 'edit_post', (int) $request['form'] ) && FORM === get_post_type( (int) $request['form'] );
				},
				'args'                => array(
					'form'     => array( 'type' => 'integer', 'required' => true ),
					'title'    => array( 'type' => 'string' ),
					'content'  => array( 'type' => 'string' ),
					'settings' => array( 'type' => 'object' ),
					'rule'     => array( 'type' => 'integer', 'default' => -1 ),
				),
			)
		);
	}
);

/**
 * The form being shown in place of the one on the site.
 *
 * @param \WP_Post|null|false $new New form, null to forget it, false to only read it.
 * @return \WP_Post|null
 */
function previewing( $new = false ) {
	static $form = null;
	if ( false !== $new ) {
		$form = $new;
	}
	return $form;
}

/**
 * Address of the preview.
 *
 * @param int|string $what Form ID, or name of a ready-made form.
 * @return string
 */
function preview_url( $what ) {
	return add_query_arg( 'openplug_forms_preview', $what, home_url( '/' ) );
}

/**
 * A form that is not saved, as if it was.
 *
 * @param int    $id      Form ID, 0 for none.
 * @param string $title   Title.
 * @param string $content Blocks.
 * @return \WP_Post
 */
function unsaved_form( $id, $title, $content ) {
	return new \WP_Post(
		(object) array(
			'ID'           => (int) $id,
			'post_type'    => FORM,
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => $content,
			'filter'       => 'raw',
		)
	);
}

/**
 * Content sent by the editor, as it would be if it was saved.
 *
 * @param mixed $content Blocks.
 * @return string
 */
function clean_content( $content ) {
	$content = is_string( $content ) ? $content : '';
	return current_user_can( 'unfiltered_html' ) ? $content : wp_kses_post( $content );
}

/**
 * Prints the page of the preview.
 */
function render_preview() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only shows; what the editor sends is checked below.
	if ( ! isset( $_GET['openplug_forms_preview'] ) || ! is_string( $_GET['openplug_forms_preview'] ) ) {
		return;
	}
	$what = sanitize_key( $_GET['openplug_forms_preview'] );
	// phpcs:enable
	$id    = ctype_digit( $what ) ? (int) $what : 0;
	$ready = ready_forms();
	$may   = $id ? FORM === get_post_type( $id ) && current_user_can( 'edit_post', $id ) : isset( $ready[ $what ] ) && current_user_can( 'edit_pages' );
	if ( ! $may ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-forms' ), '', array( 'response' => 403 ) );
	}
	$post = $id ? get_post( $id ) : null;
	$form = $id ? unsaved_form( $id, $post->post_title, $post->post_content ) : unsaved_form( 0, $ready[ $what ]['title'], ready_content( $ready[ $what ] ) );
	if ( $id && isset( $_POST['content'] ) ) {
		check_admin_referer( 'openplug_forms_preview' );
		$form->post_content = clean_content( wp_unslash( $_POST['content'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Cleaned as blocks are.
		$settings           = isset( $_POST['settings'] ) && is_string( $_POST['settings'] ) ? json_decode( wp_unslash( $_POST['settings'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Cleaned below.
		is_array( $settings ) && previewing_settings( clean_form_settings( $settings ) );
	}
	previewing( $form );
	defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- The name page caches look for.
	nocache_headers();
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'X-Robots-Tag: noindex' );
	add_filter( 'show_admin_bar', '__return_false' );
	add_filter( 'pre_get_document_title', function () use ( $form ) {
		return $form->post_title;
	} );
	// Before the page is printed, so that the styles of the blocks reach the head.
	$html = \render_block( array( 'blockName' => 'openplug/form', 'attrs' => look_on_page( $id ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
	wp_add_inline_script(
		'openplug-forms',
		'window.addEventListener("submit",function(e){if(e.target.matches("form.openplug-form")){e.preventDefault();e.stopImmediatePropagation();var s=e.target.querySelector(".openplug-form__status");s.textContent=' . wp_json_encode( __( 'This is a preview: nothing was sent. To see the email, use “Send a test”.', 'openplug-forms' ) ) . ';s.focus();}},true);',
		'before'
	);
	status_header( 200 );
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
<style>html{margin:0!important}body{margin:0;min-height:0}body>:not(#opforms-preview){display:none!important}#opforms-preview{box-sizing:border-box;max-width:760px;margin:0 auto;padding:24px 20px 32px}#opforms-preview>*{margin-block:0;max-width:none}.opforms-now{outline:2px solid #3858e9;outline-offset:6px;border-radius:2px}</style>
</head>
<body <?php body_class( 'page' ); ?>>
<main id="opforms-preview" class="entry-content"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- Made by the block. ?></main>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
	exit;
}

/**
 * The words every test starts with.
 *
 * @return string
 */
function test_line() {
	return __( 'This is a test.', 'openplug-forms' );
}

/**
 * An answer to a field, as a person could give it.
 *
 * @param array    $field Field.
 * @param \WP_User $user  Who makes the test: the visitor, for once.
 * @return string|string[] The parts by name, for the fields that have them.
 */
function sample_value( array $field, $user ) {
	$options = field_options( $field );
	switch ( $field['type'] ) {
		case 'email':
			return $user->user_email;
		case 'tel':
			return '0123 456789';
		case 'url':
			return home_url( '/' );
		case 'textarea':
			return __( 'These are words written for a test, to show where a longer text goes.', 'openplug-forms' );
		case 'select':
		case 'radio':
			return in_array( $field['value'], $options, true ) ? $field['value'] : ( $options ? $options[0] : '' );
		case 'checkboxes':
			return array_slice( $options, 0, 1 );
		case 'checkbox':
			return '1';
		case 'number':
			return is_numeric( $field['value'] ) ? $field['value'] : ( is_numeric( $field['min'] ) ? $field['min'] : ( is_numeric( $field['max'] ) ? $field['max'] : '2' ) );
		case 'date':
			$date = wp_date( 'Y-m-d' );
			$date = '' !== $field['min'] ? max( $date, $field['min'] ) : $date;
			return '' !== $field['max'] ? min( $date, $field['max'] ) : $date;
		case 'time':
			return '10:00';
		case 'stars':
			return (string) star_count( $field );
		case 'signature':
			return array( 'typed' => $user->display_name );
		case 'address':
			return array( 'street' => __( '1 Example Street', 'openplug-forms' ), 'postcode' => '12345', 'city' => __( 'Example City', 'openplug-forms' ) );
		case 'hidden':
			return $field['value'];
	}
	return in_array( $field['autocomplete'], array( 'name', 'given-name', 'family-name' ), true ) ? $user->display_name : __( 'An example', 'openplug-forms' );
}

/**
 * Fills in a form and sends it, as a visitor would. The message goes to who receives the real ones, and says
 * that it is a test. The automatic answer goes to who makes the test.
 *
 * @param int         $id       Form ID.
 * @param array|null  $settings Settings, or null for those that are saved.
 * @param string|null $title    Title, or null for the saved one.
 * @param string|null $content  Blocks, or null for those that are saved.
 * @param int         $rule     Rule to try, or -1.
 * @return array ok, message, and mails (kind, to, subject, html, text, problem).
 */
function run_test( $id, $settings = null, $title = null, $content = null, $rule = -1 ) {
	$saved    = get_post( $id );
	$settings = null === $settings ? form_settings( $id ) : clean_form_settings( $settings );
	$form     = unsaved_form( $id, null === $title ? $saved->post_title : $title, null === $content ? $saved->post_content : $content );
	previewing( $form );
	$user   = wp_get_current_user();
	$fields = form_fields( $id );
	$rules  = clean_rules( $settings['rules'] );
	$stop   = function ( $message ) {
		return array( 'ok' => false, 'message' => $message, 'mails' => array() );
	};
	if ( ! $fields ) {
		return $stop( __( 'The form has no fields yet: add one, then try again.', 'openplug-forms' ) );
	}
	// Everything that travels is written as it is for real: in the language of the site, not of who tries.
	$sent = in_site_language(
		function () use ( $fields, $user ) {
			$sent = array();
			foreach ( $fields as $name => $field ) {
				$sent[ $name ] = 'file' === $field['type'] ? __( 'photo.jpg (not attached to a test)', 'openplug-forms' ) : sample_value( $field, $user );
			}
			return $sent;
		}
	);
	if ( isset( $rules[ $rule ] ) && isset( $fields[ clean_name( $rules[ $rule ]['field'] ) ] ) ) {
		$name          = clean_name( $rules[ $rule ]['field'] );
		$sent[ $name ] = 'checkboxes' === $fields[ $name ]['type'] ? array( $rules[ $rule ]['is'] ) : $rules[ $rule ]['is'];
	}
	$values = array();
	foreach ( $fields as $name => $field ) {
		if ( ! is_shown( $name, $fields, $sent ) ) {
			continue;
		}
		$label = plain_label( $field, $name );
		if ( 'total' === $field['type'] ) {
			continue; // When all the others are known.
		}
		if ( 'file' === $field['type'] ) {
			$values[ $name ] = $sent[ $name ];
			continue;
		}
		$value = clean_value( $field, $sent[ $name ] );
		if ( is_wp_error( $value ) ) {
			if ( in_array( $field['type'], CHOICES, true ) && ! field_options( $field ) ) {
				/* translators: %s: name of a field. */
				return $stop( sprintf( __( '“%s” has no choices, so nobody could send this form. Add the choices, then try again.', 'openplug-forms' ), $label ) );
			}
			/* translators: 1: name of a field, 2: what is wrong. */
			return $stop( sprintf( __( 'The test could not fill in “%1$s”: %2$s', 'openplug-forms' ), $label, $value->get_error_message() ) );
		}
		$values[ $name ] = $value;
	}
	foreach ( wp_list_filter( $fields, array( 'type' => 'total' ) ) as $name => $field ) {
		if ( is_shown( $name, $fields, $sent ) ) {
			$values[ $name ] = in_site_language(
				function () use ( $field, $fields, $values, $sent ) {
					return money( total_of( $field, array_intersect_key( $fields, $values ), $sent ), $field['currency'] );
				}
			);
		}
	}
	$rows  = make_rows( $fields, $values );
	$pages = pages_of( $id );
	$had   = count( record_mail() );
	$first = in_site_language(
		function () use ( $user ) {
			/* translators: %s: name of a person. */
			return test_line() . ' ' . sprintf( __( 'It was sent by %s from the dashboard. Nobody has to answer it.', 'openplug-forms' ), $user->display_name );
		}
	);

	$problem = send_notification( $form, $settings, $rows, $pages ? $pages[0]['url'] : '', 0, $first );
	$mails   = array( array( 'kind' => 'notification', 'problem' => $problem ) );
	$visitor = visitor_email( $rows );
	if ( '' === $problem && $settings['reply'] && '' !== $settings['reply_message'] && '' !== $visitor ) {
		$mails[] = array(
			'kind'    => 'answer',
			'problem' => in_site_language(
				function () use ( $form, $settings, $rows, $visitor ) {
					return write_answer( $form, $settings, $rows, $visitor, true );
				}
			),
		);
	}
	foreach ( array_slice( record_mail(), $had ) as $place => $mail ) {
		$mails[ $place ] += array(
			'to'      => implode( ', ', array_filter( (array) $mail['to'], 'is_string' ) ),
			'subject' => (string) $mail['subject'],
			'html'    => isset( $mail['html'] ) ? (string) $mail['html'] : '',
			'text'    => (string) $mail['text'],
		);
	}
	previewing( null );
	if ( '' !== $problem ) {
		return array(
			'ok'      => false,
			/* translators: %s: the reason, in the words of who sends the email. */
			'message' => sprintf( __( 'The email did not leave the site: %s', 'openplug-forms' ), $problem ) . ' ' . mail_advice(),
			'mails'   => $mails,
		);
	}
	update_option( 'openplug_forms_tested', 1, false );
	return array(
		'ok'      => true,
		/* translators: %s: email addresses. */
		'message' => sprintf( __( 'Sent to %s. Look in the inbox, and in the spam folder too. This is what arrives:', 'openplug-forms' ), $mails[0]['to'] ),
		'thanks'  => in_site_language(
			function () use ( $settings, $rows ) {
				return success_text( $settings, $rows );
			}
		),
		'mails'   => $mails,
	);
}

/**
 * What a visitor reads with settings that may not be saved yet.
 *
 * @param array   $settings Settings of the form.
 * @param array[] $rows     Fields.
 * @return string
 */
function success_text( array $settings, array $rows ) {
	$rule = answering_rule( $settings, $rows );
	$text = null === $rule ? $settings['success'] : clean_rules( $settings['rules'] )[ $rule ]['success'];
	return '' !== $text ? $text : __( 'Thank you. Your message has been sent.', 'openplug-forms' );
}

/**
 * What to do when email does not leave.
 *
 * @return string
 */
function mail_advice() {
	return defined( 'OpenPlug\\Mail\\VERSION' )
		? __( 'Open Email, in this menu: it says what is wrong and how to solve it.', 'openplug-forms' )
		: __( 'Many web servers are not good at sending email: a plugin that sends it through your own mailbox solves it. In the meantime the messages of your visitors are kept here.', 'openplug-forms' );
}

/**
 * Runs the test for the editor, with what is on its screen.
 *
 * @param \WP_REST_Request $request Request.
 * @return array
 */
function rest_test( $request ) {
	return run_test(
		(int) $request['form'],
		isset( $request['settings'] ) ? (array) $request['settings'] : null,
		isset( $request['title'] ) ? sanitize_text_field( $request['title'] ) : null,
		isset( $request['content'] ) ? clean_content( $request['content'] ) : null,
		(int) $request['rule']
	);
}
