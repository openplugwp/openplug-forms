<?php
/**
 * A new form in two steps: choose it by its picture, say who gets the messages and where it goes. Then the
 * page where a form is seen as visitors see it, and tried.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * What was typed in the second step, and what was wrong with it.
 *
 * @param array|null $new Values, or null to only read them.
 * @return array to, place, title, page, error.
 */
function typed( $new = null ) {
	static $typed = array();
	if ( null !== $new ) {
		$typed = $new;
	}
	return $typed + array(
		'to'    => (string) get_option( 'admin_email' ),
		'place' => 'new',
		'title' => null,
		'page'  => 0,
		'each'  => array(),
		'error' => '',
	);
}

/**
 * Whether what was typed holds only complete addresses, at least one.
 *
 * @param string $text What was typed.
 * @return bool
 */
function are_addresses( $text ) {
	$right = clean_addresses( $text );
	return '' !== $right && substr_count( $right, ',' ) >= count( array_filter( preg_split( '/[,;]+/', $text ), 'trim' ) ) - 1;
}

/**
 * Handles what the page is asked to do, before anything is printed.
 */
function handle_page() {
	// phpcs:disable WordPress.Security.NonceVerification -- Each one is checked by its own function.
	$do = isset( $_POST['opforms_do'] ) ? sanitize_key( $_POST['opforms_do'] ) : '';
	// phpcs:enable
	if ( 'create' === $do ) {
		handle_create();
	} elseif ( 'empty' === $do ) {
		handle_empty();
	} elseif ( 'describe' === $do ) {
		handle_describe();
	} elseif ( 'test' === $do ) {
		handle_test();
	} elseif ( 'place' === $do ) {
		handle_place();
	} elseif ( 'connect' === $do ) {
		handle_connect();
	} elseif ( 'import' === $do ) {
		handle_import();
	} elseif ( 'swap' === $do ) {
		handle_swap();
	} elseif ( 'talk' === $do ) {
		handle_talk();
	} elseif ( isset( $_GET['privacy'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked there.
		handle_privacy();
	} else {
		handle_lists();
	}
}

/**
 * Prints the start of a form handled by handle_page().
 *
 * @param string $do Name of the action.
 * @param string $class Class of the form.
 * @param string $url   Address, if it is not the page.
 */
function open_action( $do, $class = '', $url = '' ) {
	echo '<form method="post" class="' . esc_attr( $class ) . '" action="' . esc_url( '' === $url ? settings()->url( 'forms' ) : $url ) . '"><input type="hidden" name="opforms_do" value="' . esc_attr( $do ) . '">';
	wp_nonce_field( 'openplug_forms_' . $do );
}

/**
 * Makes the form that was chosen, and puts it on its page.
 */
function handle_create() {
	check_admin_referer( 'openplug_forms_create' );
	$ready = ready_forms();
	$slug  = isset( $_POST['ready'] ) ? sanitize_key( $_POST['ready'] ) : '';
	$typed = array(
		'to'    => isset( $_POST['openplug_new']['to'] ) && is_string( $_POST['openplug_new']['to'] ) ? sanitize_text_field( wp_unslash( $_POST['openplug_new']['to'] ) ) : '',
		'place' => isset( $_POST['openplug_new']['place'] ) ? sanitize_key( $_POST['openplug_new']['place'] ) : 'later',
		'title' => isset( $_POST['openplug_new']['title'] ) && is_string( $_POST['openplug_new']['title'] ) ? sanitize_text_field( wp_unslash( $_POST['openplug_new']['title'] ) ) : '',
		'page'  => isset( $_POST['openplug_new']['page'] ) ? absint( $_POST['openplug_new']['page'] ) : 0,
		'each'  => isset( $_POST['openplug_new']['each'] ) && is_array( $_POST['openplug_new']['each'] ) ? array_map( 'sanitize_text_field', array_filter( wp_unslash( $_POST['openplug_new']['each'] ), 'is_string' ) ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Cleaned here.
		'error' => '',
	);
	$right = clean_addresses( $typed['to'] );
	if ( ! current_user_can( MAKERS ) || ! isset( $ready[ $slug ] ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-forms' ), '', array( 'response' => 403 ) );
	}
	$rules = array();
	$wrong = '';
	$split = split_field( $ready[ $slug ] );
	foreach ( $split ? field_options( $split ) : array() as $place => $option ) {
		$to = isset( $typed['each'][ $place ] ) ? $typed['each'][ $place ] : '';
		if ( '' !== $to ) {
			$wrong   = '' !== $wrong || are_addresses( $to ) ? $wrong : $option;
			$rules[] = array( 'field' => $split['name'], 'is' => $option, 'to' => clean_addresses( $to ), 'success' => '' );
		}
	}
	if ( ! are_addresses( $typed['to'] ) ) {
		$typed['error'] = __( 'Write an email address, such as info@example.com. With more than one, divide them with commas.', 'openplug-forms' );
	} elseif ( '' !== $wrong ) {
		/* translators: %s: one of the choices of a field, such as Repairs. */
		$typed['error'] = sprintf( __( 'The address for “%s” is not complete. Write one such as info@example.com, or leave it empty.', 'openplug-forms' ), $wrong );
	} elseif ( 'new' === $typed['place'] && '' === $typed['title'] ) {
		$typed['error'] = __( 'Write the title of the new page.', 'openplug-forms' );
	} elseif ( 'page' === $typed['place'] && ! isset( pages_to_choose()[ $typed['page'] ] ) ) {
		$typed['error'] = __( 'Choose the page where the form goes.', 'openplug-forms' );
	}
	if ( '' !== $typed['error'] ) {
		typed( $typed );
		return;
	}
	$id = make_form( $ready[ $slug ], $right, $rules );
	if ( ! $id ) {
		$typed['error'] = __( 'The form could not be saved. Nothing has changed: try again.', 'openplug-forms' );
		typed( $typed );
		return;
	}
	History::way(
		'openplug-forms/move-form',
		array(
			'id' => $id,
			'to' => 'trash',
		),
		array(),
		array( 'form-' . $id => get_the_title( $id ) )
	);
	$message = '';
	$type    = 'success';
	if ( 'new' === $typed['place'] ) {
		$may  = current_user_can( 'publish_pages' );
		$page = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => $may ? 'publish' : 'draft',
					'post_title'   => $typed['title'],
					'post_content' => get_comment_delimited_block_content( 'openplug/form', array( 'id' => $id ), '' ),
				)
			)
		);
		/* translators: %s: title of a page. */
		$message = $page ? sprintf( $may ? __( 'Your form is on the new page “%s”.', 'openplug-forms' ) : __( 'Your form is on the new page “%s”, which waits to be published.', 'openplug-forms' ), $typed['title'] ) : __( 'The form is ready, but the page could not be made. Choose one below.', 'openplug-forms' );
		$type    = $page ? 'success' : 'warning';
	} elseif ( 'page' === $typed['place'] ) {
		$done = put_on_page( $id, $typed['page'] );
		/* translators: %s: title of a page. */
		$message = is_wp_error( $done ) ? __( 'The form is ready.', 'openplug-forms' ) . ' ' . $done->get_error_message() : sprintf( __( 'Your form is at the end of the page “%s”.', 'openplug-forms' ), get_post_field( 'post_title', $typed['page'], 'raw' ) );
		$type    = is_wp_error( $done ) ? 'warning' : 'success';
	} else {
		$message = __( 'Your form is ready. It is on no page yet.', 'openplug-forms' );
	}
	settings()->finish( 'forms', esc_html( $message ), $type, array( 'preview' => $id, 'made' => 1 ) );
}

/**
 * The field of a ready-made form whose choices can go to different people.
 *
 * @param array $ready One of ready_forms().
 * @return array|null Attributes.
 */
function split_field( array $ready ) {
	$found = wp_list_filter( $ready['fields'], array( 'type' => 'select', 'name' => 'subject' ) );
	return $found ? reset( $found ) : null;
}

/**
 * Saves a ready-made form.
 *
 * @param array   $ready One of ready_forms().
 * @param string  $to    Who receives the messages.
 * @param array[] $rules Who receives them after a certain answer.
 * @param string  $status Status, or empty for the usual one.
 * @return int Form ID, or 0.
 */
function make_form( array $ready, $to, array $rules = array(), $status = '' ) {
	return (int) wp_insert_post(
		wp_slash(
			array(
				'post_type'    => FORM,
				'post_status'  => '' !== $status ? $status : ( current_user_can( 'publish_pages' ) ? 'publish' : 'draft' ),
				'post_title'   => free_title( $ready['title'] ),
				'post_content' => ready_content( $ready ),
				'meta_input'   => array(
					META => array_merge( form_defaults(), array( 'to' => $to, 'success' => $ready['thanks'], 'rules' => $rules ) ),
				),
			)
		)
	);
}

/**
 * A title no other form has: people tell the forms apart by it.
 *
 * @param string $title Title.
 * @return string
 */
function free_title( $title ) {
	$taken = array_map(
		function ( $form ) {
			return $form->post_title;
		},
		get_posts( array( 'post_type' => FORM, 'post_status' => 'any', 'numberposts' => 500 ) )
	);
	$free  = $title;
	for ( $i = 2; in_array( $free, $taken, true ); $i++ ) {
		$free = $title . ' ' . $i;
	}
	return $free;
}

/**
 * Starts from an almost empty form, in the editor.
 */
function handle_empty() {
	check_admin_referer( 'openplug_forms_empty' );
	$form = array(
		'title'  => __( 'New form', 'openplug-forms' ),
		'fields' => array( array( 'type' => 'text', 'label' => __( 'Name', 'openplug-forms' ), 'name' => 'name', 'autocomplete' => 'name' ) ),
		'button' => __( 'Send', 'openplug-forms' ),
		'thanks' => '',
	);
	$id   = current_user_can( MAKERS ) ? make_form( $form, clean_addresses( get_option( 'admin_email' ) ) ) : 0;
	if ( ! $id ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-forms' ), '', array( 'response' => 403 ) );
	}
	wp_safe_redirect( get_edit_post_link( $id, 'raw' ) );
	exit;
}

/**
 * Form of the request, if this person can change it.
 *
 * @return int
 */
function asked_form() {
	$id = isset( $_POST['form'] ) ? absint( $_POST['form'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by who calls.
	if ( FORM !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-forms' ), '', array( 'response' => 403 ) );
	}
	return $id;
}

/**
 * Sends a test, and keeps what happened for the page that comes next.
 */
function handle_test() {
	check_admin_referer( 'openplug_forms_test' );
	$id   = asked_form();
	$rule = isset( $_POST['rule'] ) && is_numeric( $_POST['rule'] ) ? (int) $_POST['rule'] : -1;
	set_transient( 'openplug_forms_test_' . get_current_user_id(), run_test( $id, null, null, null, $rule ) + array( 'form' => $id, 'rule' => $rule ), 5 * MINUTE_IN_SECONDS );
	settings()->finish( 'forms', '', 'success', array( 'preview' => $id, 'tested' => 1 ) + ( empty( $_POST['made'] ) ? array() : array( 'made' => 1 ) ) );
}

/**
 * Adds the link to the privacy policy where a form speaks of it without one.
 */
function handle_privacy() {
	check_admin_referer( 'openplug_forms_privacy' );
	$id = isset( $_GET['preview'] ) ? absint( $_GET['preview'] ) : 0;
	if ( FORM !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-forms' ), '', array( 'response' => 403 ) );
	}
	$post  = get_post( $id );
	$url   = get_privacy_policy_url();
	$done  = '' === $url ? false : save_content( $post, with_privacy_link( $post->post_content, $url ) );
	$right = true === $done;
	settings()->finish( 'forms', $right ? esc_html__( 'Now the line about privacy opens your privacy policy.', 'openplug-forms' ) : esc_html__( 'The link could not be added. Nothing has changed: try again.', 'openplug-forms' ), $right ? 'success' : 'error', array( 'preview' => $id ) + ( isset( $_GET['made'] ) ? array( 'made' => 1 ) : array() ) );
}

/**
 * Puts a form on one more page.
 */
function handle_place() {
	check_admin_referer( 'openplug_forms_place' );
	$id   = asked_form();
	$page = isset( $_POST['page_id'] ) ? absint( $_POST['page_id'] ) : 0;
	$done = put_on_page( $id, $page );
	/* translators: %s: title of a page. */
	$message = is_wp_error( $done ) ? $done->get_error_message() : sprintf( __( 'Your form is at the end of the page “%s”.', 'openplug-forms' ), get_post_field( 'post_title', $page, 'raw' ) );
	settings()->finish( 'forms', esc_html( $message ), is_wp_error( $done ) ? 'error' : 'success', array( 'preview' => $id ) );
}

/**
 * Prints the steps on top of a screen.
 *
 * @param int $now The one being done, from 0.
 */
function render_steps( $now ) {
	echo '<ol class="openplug-steps">';
	foreach ( array( __( 'The form', 'openplug-forms' ), __( 'Who and where', 'openplug-forms' ), __( 'A test', 'openplug-forms' ) ) as $place => $name ) {
		printf( '<li%s><span>%s</span>%s</li>', $place === $now ? ' aria-current="step"' : ( $place < $now ? ' class="is-done"' : '' ), $place < $now ? '&#10003;' : esc_html( number_format_i18n( $place + 1 ) ), esc_html( $name ) );
	}
	echo '</ol>';
}

/**
 * Prints the ready-made forms or, once one is chosen, the two questions.
 *
 * @param string $slug Form chosen, if it is.
 */
function render_start( $slug ) {
	$ready = ready_forms();
	if ( isset( $ready[ $slug ] ) ) {
		render_questions( $slug, $ready[ $slug ] );
		return;
	}
	echo '<section class="card openplug-panel opforms-gallery">';
	render_steps( 0 );
	echo '<div class="openplug-step"><div class="opforms-bar"><div><h2>' . esc_html__( 'Which form do you need?', 'openplug-forms' ) . '</h2><p class="openplug-lead">' . esc_html__( 'Choose the closest one. Every word and every field can be changed later.', 'openplug-forms' ) . '</p></div>';
	if ( has_forms() ) {
		echo '<a class="button" href="' . esc_url( settings()->url( 'forms' ) ) . '">' . esc_html__( 'Cancel', 'openplug-forms' ) . '</a>';
	}
	echo '</div>';
	render_describe();
	echo '<p class="openplug-search opforms-search hide-if-no-js"><label class="screen-reader-text" for="opforms-search">' . esc_html__( 'Search the ready-made forms', 'openplug-forms' ) . '</label><input type="search" id="opforms-search" placeholder="' . esc_attr__( 'Search: booking, signature, return…', 'openplug-forms' ) . '"></p><p class="opforms-nothing" role="status" hidden>' . esc_html__( 'No ready-made form with these words. Describe it in other words, or start from an empty one.', 'openplug-forms' ) . '</p>';
	foreach ( ready_groups() as $group => $name ) {
		echo '<h3 id="opforms-group-' . esc_attr( $group ) . '">' . esc_html( $name ) . '</h3><ul class="opforms-ready" aria-labelledby="opforms-group-' . esc_attr( $group ) . '">';
		foreach ( wp_list_filter( $ready, array( 'group' => $group ) ) as $key => $form ) {
			echo '<li data-words="' . esc_attr( wp_strip_all_tags( implode( ' ', array_merge( array( $form['title'], $form['text'] ), wp_list_pluck( $form['fields'], 'label' ) ) ) ) ) . '"><a class="openplug-choice" href="' . esc_url( settings()->url( 'forms', array( 'new' => $key ) ) ) . '"><span class="opforms-look">' . picture( $form['fields'] ) . '</span><strong><span class="dashicons dashicons-' . esc_attr( $form['icon'] ) . '" aria-hidden="true"></span>' . esc_html( $form['title'] ) . '</strong><span class="description">' . esc_html( $form['text'] ) . '</span></a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- picture() draws only shapes and numbers.
		}
		echo '</ul>';
	}
	echo '<div class="opforms-none"><p>' . esc_html__( 'Nothing like it?', 'openplug-forms' ) . '</p>';
	open_action( 'empty' );
	echo '<button type="submit" class="button">' . esc_html__( 'Start from an empty form', 'openplug-forms' ) . '</button></form>' . ( can_import() ? '<a class="button" href="' . esc_url( settings()->url( 'forms', array( 'import' => 1 ) ) ) . '">' . esc_html__( 'Copy the forms of another plugin', 'openplug-forms' ) . '</a>' : '' ) . '</div></div></section>';
}

/**
 * Prints the two questions: who gets the messages, and where the form goes.
 *
 * @param string $slug Name of the ready-made form.
 * @param array  $form Form.
 */
function render_questions( $slug, array $form ) {
	$typed = typed();
	$pages = pages_to_choose();
	$split = split_field( $form );
	// The name of a form is for who runs the site. The title of a page is for visitors.
	$names = array( 'subject' => __( 'Contact', 'openplug-forms' ), 'review' => __( 'Your review', 'openplug-forms' ) );
	$title = null === $typed['title'] ? ( isset( $names[ $slug ] ) ? $names[ $slug ] : $form['title'] ) : $typed['title'];

	echo '<div class="opforms-two"><section class="card openplug-panel openplug-setup">';
	render_steps( 1 );
	open_action( 'create', 'openplug-step', settings()->url( 'forms', array( 'new' => $slug ) ) );
	echo '<input type="hidden" name="ready" value="' . esc_attr( $slug ) . '">';
	echo '<h2>' . esc_html( $form['title'] ) . '</h2><p class="openplug-lead">' . esc_html__( 'Two questions, and your form works.', 'openplug-forms' ) . '</p>';
	if ( '' !== $typed['error'] ) {
		echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html( $typed['error'] ) . '</p></div>';
	}
	echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="opforms-to">' . esc_html__( 'Who gets the messages?', 'openplug-forms' ) . '</label></th><td><input type="text" inputmode="email" autocapitalize="off" spellcheck="false" class="regular-text" id="opforms-to" name="openplug_new[to]" value="' . esc_attr( $typed['to'] ) . '" aria-describedby="opforms-to-help" required><p class="description" id="opforms-to-help">' . esc_html__( 'An email address. More than one, divided by commas.', 'openplug-forms' ) . '</p></td></tr>';
	if ( $split ) {
		echo '<tr><th scope="row">' . esc_html__( 'Does somebody else answer some subjects?', 'openplug-forms' ) . '</th><td><fieldset aria-describedby="opforms-each-help"><legend class="screen-reader-text">' . esc_html__( 'Does somebody else answer some subjects?', 'openplug-forms' ) . '</legend><p class="description" id="opforms-each-help">' . esc_html__( 'Write an address only next to those. The others go to the one above. You can rename the subjects later.', 'openplug-forms' ) . '</p><ul class="opforms-each">';
		foreach ( field_options( $split ) as $place => $option ) {
			echo '<li><label for="opforms-each-' . (int) $place . '">' . esc_html( $option ) . '</label><input type="text" inputmode="email" autocapitalize="off" spellcheck="false" id="opforms-each-' . (int) $place . '" name="openplug_new[each][' . (int) $place . ']" value="' . esc_attr( isset( $typed['each'][ $place ] ) ? $typed['each'][ $place ] : '' ) . '" placeholder="' . esc_attr__( 'The address above', 'openplug-forms' ) . '"></li>';
		}
		echo '</ul></fieldset></td></tr>';
	}
	echo '<tr><th scope="row">' . esc_html__( 'Where does the form go?', 'openplug-forms' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Where does the form go?', 'openplug-forms' ) . '</legend>';
	$places = array( 'new' => array( __( 'On a new page', 'openplug-forms' ), current_user_can( 'publish_pages' ) ? __( 'Visitors can open it at once.', 'openplug-forms' ) : __( 'It waits to be published.', 'openplug-forms' ) ) );
	if ( $pages ) {
		$places['page'] = array( __( 'On a page that is already there', 'openplug-forms' ), __( 'At the end of it. You can move it afterwards.', 'openplug-forms' ) );
	}
	$places['later'] = array( __( 'I choose later', 'openplug-forms' ), '' );
	foreach ( $places as $value => $words ) {
		echo '<label><input type="radio" name="openplug_new[place]" value="' . esc_attr( $value ) . '"' . checked( $typed['place'], $value, false ) . '> ' . esc_html( $words[0] ) . ( '' === $words[1] ? '' : '<span class="description">' . esc_html( $words[1] ) . '</span>' ) . '</label><br>';
	}
	echo '</fieldset></td></tr>';
	echo '<tr data-openplug-when="' . esc_attr( wp_json_encode( array( 'place' => array( 'new' ) ) ) ) . '"' . ( 'new' === $typed['place'] ? '' : ' class="openplug-hidden"' ) . '><th scope="row"><label for="opforms-title">' . esc_html__( 'Title of the new page', 'openplug-forms' ) . '</label></th><td><input type="text" class="regular-text" id="opforms-title" name="openplug_new[title]" value="' . esc_attr( $title ) . '"></td></tr>';
	if ( $pages ) {
		echo '<tr data-openplug-when="' . esc_attr( wp_json_encode( array( 'place' => array( 'page' ) ) ) ) . '"' . ( 'page' === $typed['place'] ? '' : ' class="openplug-hidden"' ) . '><th scope="row"><label for="opforms-page">' . esc_html__( 'Page', 'openplug-forms' ) . '</label></th><td>';
		render_pages( $pages, 'openplug_new[page]', 'opforms-page', $typed['page'] );
		echo '</td></tr>';
	}
	echo '</table>';
	$privacy = privacy_todo( ready_content( $form ) );
	if ( $privacy ) {
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html( $privacy['title'] ) . '</strong> ' . esc_html( $privacy['text'] ) . '</p>';
		if ( '' !== $privacy['url'] ) {
			echo '<p><a class="button" href="' . esc_url( $privacy['url'] ) . '" target="_blank">' . esc_html( $privacy['button'] ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'openplug-forms' ) . '</span></a></p>';
		}
		echo '</div>';
	}
	echo '<div class="openplug-step-buttons"><a class="button" href="' . esc_url( settings()->url( 'forms', array( 'new' => 1 ) ) ) . '">' . esc_html__( 'Back', 'openplug-forms' ) . '</a><button type="submit" class="button button-primary button-hero">' . esc_html__( 'Make the form', 'openplug-forms' ) . '</button></div></form></section>';
	render_frame( preview_url( $slug ), __( 'How it looks on your site', 'openplug-forms' ) );
	echo '</div>';
}

/**
 * Prints a menu of pages.
 *
 * @param array  $pages  ID => title.
 * @param string $name   Name of the field.
 * @param string $id     ID of the field.
 * @param int    $chosen Page chosen.
 */
function render_pages( array $pages, $name, $id, $chosen = 0 ) {
	echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '"><option value="0">' . esc_html__( 'Choose a page', 'openplug-forms' ) . '</option>';
	foreach ( $pages as $page => $title ) {
		echo '<option value="' . (int) $page . '"' . selected( $chosen, $page, false ) . '>' . esc_html( $title ) . '</option>';
	}
	echo '</select>';
}

/**
 * Prints the form as visitors see it, on a computer and on a phone.
 *
 * @param string $url   Address of the preview.
 * @param string $title Title.
 */
function render_frame( $url, $title ) {
	echo '<section class="card openplug-panel opforms-preview"><div class="openplug-head opforms-bar"><h2>' . esc_html( $title ) . '</h2><p class="hide-if-no-js" role="group" aria-label="' . esc_attr__( 'Size of the preview', 'openplug-forms' ) . '"><button type="button" class="openplug-pill" data-opforms-size="" aria-pressed="true">' . esc_html__( 'Computer', 'openplug-forms' ) . '</button> <button type="button" class="openplug-pill" data-opforms-size="390" aria-pressed="false">' . esc_html__( 'Phone', 'openplug-forms' ) . '</button></p></div><div class="opforms-stage"><iframe src="' . esc_url( $url ) . '" title="' . esc_attr( $title ) . '" data-opforms-frame></iframe></div></section>';
}

/**
 * Prints one form: where it is, what it looks like, and what happened to the last test.
 *
 * @param int $id Form ID.
 */
function render_try( $id ) {
	$form     = get_post( $id );
	$pages    = pages_of( $id );
	$problems = form_problems( $id );
	$live     = 'publish' === $form->post_status;
	$edit     = (string) get_edit_post_link( $id, 'raw' );
	$settings = form_settings( $id );
	$memory   = 'openplug_forms_test_' . get_current_user_id();
	$test     = isset( $_GET['tested'] ) ? get_transient( $memory ) : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a result.
	$test     = is_array( $test ) && $id === $test['form'] ? $test : null;
	if ( $test ) {
		delete_transient( $memory );
	}
	$made = isset( $_GET['made'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows where one is.
	echo '<p class="opforms-back"><a href="' . esc_url( settings()->url( 'forms' ) ) . '">' . ( is_rtl() ? '&rarr;' : '&larr;' ) . ' ' . esc_html__( 'All forms', 'openplug-forms' ) . '</a></p>';

	$state = $problems || ! $live ? 'warning' : ( $pages ? 'good' : 'off' );
	if ( $problems ) {
		$text = implode( ' ', array_map( 'esc_html', $problems ) );
	} elseif ( ! $live ) {
		$text = esc_html__( 'It is not published yet, so visitors do not see it. Open it and press Publish.', 'openplug-forms' );
	} elseif ( ! $pages ) {
		$text = esc_html__( 'It works, but it is on no page yet. Choose one below.', 'openplug-forms' );
	} else {
		$links = array();
		foreach ( array_slice( $pages, 0, 5 ) as $page ) {
			$links[] = '' === $page['url'] ? esc_html( $page['title'] ) : '<a href="' . esc_url( $page['url'] ) . '">' . esc_html( $page['title'] ) . '</a>';
		}
		/* translators: %s: names of pages. */
		$text = sprintf( esc_html__( 'You find it on: %s', 'openplug-forms' ), implode( ', ', $links ) );
	}
	$fix = $problems || ! $live;
	if ( $made ) {
		// The last of the steps: they stay on top until the test has worked.
		$over = $test && $test['ok'];
		echo '<section class="card openplug-panel opforms-last">';
		render_steps( $over ? 3 : 2 );
		echo '<p>' . esc_html( $over ? __( 'Done: your form works, and the test has left. Below is the email, as it arrives.', 'openplug-forms' ) : ( $test ? __( 'Last step: solve what is written below, then send the test again.', 'openplug-forms' ) : __( 'Last step: send yourself a test. One click fills in the form, sends it and shows you the email.', 'openplug-forms' ) ) ) . '</p></section>';
	}
	settings()->status(
		$state,
		'' !== $form->post_title ? $form->post_title : __( '(no name)', 'openplug-forms' ),
		$text,
		array(),
		function () use ( $id, $edit, $settings, $fix, $test, $made ) {
			echo '<a class="button' . ( $fix ? ' button-primary' : '' ) . '" href="' . esc_url( $edit ) . '">' . esc_html__( 'Change the form', 'openplug-forms' ) . '</a>';
			open_action( 'test', 'opforms-test' );
			echo '<input type="hidden" name="form" value="' . (int) $id . '">' . ( $made ? '<input type="hidden" name="made" value="1">' : '' );
			// Their place among all the rules stays: it is how the test finds them.
			$rules = array_filter( clean_rules( $settings['rules'] ), __NAMESPACE__ . '\\can_apply' );
			if ( $rules ) {
				echo '<label class="screen-reader-text" for="opforms-rule">' . esc_html__( 'Answer to try', 'openplug-forms' ) . '</label><select name="rule" id="opforms-rule"><option value="-1">' . esc_html__( 'With the first answers', 'openplug-forms' ) . '</option>';
				foreach ( $rules as $place => $rule ) {
					/* translators: %s: one of the choices of a field. */
					echo '<option value="' . (int) $place . '"' . selected( $test ? $test['rule'] : -1, $place, false ) . '>' . esc_html( sprintf( __( 'With the answer “%s”', 'openplug-forms' ), $rule['is'] ) ) . '</option>';
				}
				echo '</select>';
			}
			echo '<button type="submit" class="button' . ( $fix ? '' : ' button-primary' ) . '">' . esc_html__( 'Send a test', 'openplug-forms' ) . '</button></form>';
		}
	);
	if ( $test ) {
		render_result( $test );
	}
	$privacy = privacy_todo( $form->post_content, $id );
	settings()->todo( $privacy ? array( $privacy ) : array() );
	echo '<div class="opforms-two is-wide-first">';
	render_frame( preview_url( $id ), __( 'As visitors see it', 'openplug-forms' ) );
	echo '<div class="opforms-side">';
	render_people( $id, $settings, $edit );
	render_connections( $id, $settings, $edit );
	echo '<section class="card openplug-panel" id="opforms-place"><div class="openplug-head"><h2>' . esc_html__( 'Show it on a page', 'openplug-forms' ) . '</h2></div><div class="openplug-body">';
	$choose = pages_to_choose();
	if ( $live && $choose ) {
		open_action( 'place' );
		echo '<input type="hidden" name="form" value="' . (int) $id . '"><p><label for="opforms-page"><strong>' . esc_html( $pages ? __( 'One more page', 'openplug-forms' ) : __( 'Page', 'openplug-forms' ) ) . '</strong></label><br>';
		render_pages( $choose, 'page_id', 'opforms-page' );
		echo ' <button type="submit" class="button">' . esc_html__( 'Add it at the end', 'openplug-forms' ) . '</button></p></form>';
	}
	echo '<p>' . esc_html__( 'In the editor of a page, add the block “OPForms form”: there you also change its colors.', 'openplug-forms' ) . '</p><p>' . esc_html__( 'In a page builder, or where there are no blocks, paste this:', 'openplug-forms' ) . '</p><p>';
	settings()->copy( '[opforms id="' . $id . '"]', __( 'Copy the shortcode of this form', 'openplug-forms' ) );
	echo '</p></div></section></div></div>';
}

/**
 * Prints who gets the messages, with the way to send each answer to a different person.
 *
 * @param int    $id       Form ID.
 * @param array  $settings Settings of the form.
 * @param string $edit     Address of the editor.
 */
function render_people( $id, array $settings, $edit ) {
	$usual = '' !== $settings['to'] ? $settings['to'] : (string) get_option( 'admin_email' );
	$rules = array();
	foreach ( array_filter( clean_rules( $settings['rules'] ), __NAMESPACE__ . '\\can_apply' ) as $rule ) {
		if ( '' !== $rule['to'] ) {
			$rules[] = $rule;
		}
	}
	$choices = array_filter(
		form_fields( $id ),
		function ( $field ) {
			return in_array( $field['type'], CHOICES, true );
		}
	);
	echo '<section class="card openplug-panel" id="opforms-people"><div class="openplug-head"><h2>' . esc_html__( 'Who gets the messages', 'openplug-forms' ) . '</h2></div><div class="openplug-body"><dl class="opforms-people">';
	foreach ( $rules as $rule ) {
		/* translators: %s: one of the choices of a field, such as Repairs. */
		echo '<div><dt>' . esc_html( sprintf( __( 'With the answer “%s”', 'openplug-forms' ), $rule['is'] ) ) . '</dt><dd>' . esc_html( $rule['to'] ) . '</dd></div>';
	}
	echo '<div><dt>' . esc_html( $rules ? __( 'All the others', 'openplug-forms' ) : __( 'All of them', 'openplug-forms' ) ) . '</dt><dd>' . esc_html( $usual ) . '</dd></div></dl>';
	$button = __( 'Change who gets them', 'openplug-forms' );
	if ( ! $rules && $choices ) {
		$name = array_key_first( $choices );
		/* translators: %s: name of a field with choices, such as Subject. */
		echo '<p>' . esc_html( sprintf( __( 'Does somebody else answer some of them? Each choice of “%s” can go to its own address.', 'openplug-forms' ), plain_label( $choices[ $name ], $name ) ) ) . '</p>';
		$button = __( 'Send each choice to the right person', 'openplug-forms' );
	}
	echo '<p><a class="button" href="' . esc_url( add_query_arg( 'opforms_open', 'send', $edit ) ) . '">' . esc_html( $button ) . '</a></p></div></section>';
}

/**
 * Prints what happened to a test, with the emails as they arrived.
 *
 * @param array $test Result of run_test().
 */
function render_result( array $test ) {
	echo '<section class="card openplug-panel openplug-' . ( $test['ok'] ? 'good' : 'bad' ) . ' opforms-result" id="opforms-result" tabindex="-1"><div class="openplug-head"><h2><span class="openplug-mood openplug-' . ( $test['ok'] ? 'good' : 'bad' ) . '">' . esc_html( $test['ok'] ? __( 'Test sent', 'openplug-forms' ) : __( 'The test did not work', 'openplug-forms' ) ) . '</span></h2><p>' . esc_html( $test['message'] ) . '</p>';
	if ( ! $test['ok'] && $test['mails'] && defined( 'OpenPlug\\Mail\\VERSION' ) && current_user_can( 'manage_options' ) ) {
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=openplug-mail' ) ) . '">' . esc_html__( 'Open Email', 'openplug-forms' ) . '</a></p>';
	}
	echo '</div>';
	foreach ( $test['mails'] as $mail ) {
		$name = 'answer' === $mail['kind'] ? __( 'The automatic answer, for the visitor', 'openplug-forms' ) : __( 'The email with the message', 'openplug-forms' );
		echo '<div class="openplug-body"><h3>' . esc_html( $name ) . '</h3><dl class="opforms-mail-top"><div><dt>' . esc_html__( 'To', 'openplug-forms' ) . '</dt><dd>' . esc_html( $mail['to'] ) . '</dd></div><div><dt>' . esc_html__( 'Subject', 'openplug-forms' ) . '</dt><dd>' . esc_html( $mail['subject'] ) . '</dd></div></dl>';
		if ( 'answer' === $mail['kind'] && '' !== $mail['problem'] ) {
			/* translators: %s: the reason, in the words of who sends the email. */
			echo '<p class="openplug-wrong">' . esc_html( sprintf( __( 'This one did not leave: %s', 'openplug-forms' ), $mail['problem'] ) ) . '</p>';
		}
		render_mail( $mail );
		echo '</div>';
	}
	if ( $test['ok'] ) {
		echo '<div class="openplug-body"><h3>' . esc_html__( 'What the visitor reads on the page', 'openplug-forms' ) . '</h3><p>' . nl2br( esc_html( $test['thanks'] ) ) . '</p></div>';
	}
	echo '</section>';
}

/**
 * Whether a block asks to accept the privacy policy, without a way to read it.
 *
 * @param array $block Parsed block.
 * @return bool
 */
function lacks_privacy_link( array $block ) {
	if ( 'openplug/form-field' !== $block['blockName'] ) {
		return false;
	}
	$field = field_attributes( $block['attrs'] );
	return 'checkbox' === $field['type'] && '' !== plain_label( $field ) && false === stripos( $field['label'], '<a ' ) && ( 'privacy' === $field['name'] || false !== mb_stripos( plain_label( $field ), __( 'privacy policy', 'openplug-forms' ) ) );
}

/**
 * What to do about the privacy policy a form speaks of: there is no page to read, or no link to it.
 *
 * @param string $content Blocks of the form.
 * @param int    $id      Form ID, 0 if it is not made yet.
 * @return array|null What todo() of the page shows, or null if nothing is missing.
 */
function privacy_todo( $content, $id = 0 ) {
	$found = false;
	$walk  = function ( $blocks ) use ( &$walk, &$found ) {
		foreach ( $blocks as $block ) {
			$found = $found || lacks_privacy_link( $block );
			$walk( $block['innerBlocks'] );
		}
	};
	$walk( parse_blocks( $content ) );
	if ( ! $found ) {
		return null;
	}
	if ( '' !== get_privacy_policy_url() ) {
		return $id ? array(
			'state'  => 'warning',
			'title'  => __( 'The line about privacy has no link', 'openplug-forms' ),
			'text'   => __( 'Visitors confirm that they have read your privacy policy: with a link they can open it.', 'openplug-forms' ),
			'url'    => add_query_arg( '_wpnonce', wp_create_nonce( 'openplug_forms_privacy' ), settings()->url( 'forms', array( 'preview' => $id, 'privacy' => 1 ) + ( isset( $_GET['made'] ) ? array( 'made' => 1 ) : array() ) ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows where one is.
			'button' => __( 'Add the link', 'openplug-forms' ),
		) : null;
	}
	$page  = get_post( (int) get_option( 'wp_page_for_privacy_policy' ) );
	$draft = get_option( 'wp_page_for_privacy_policy' ) && $page && in_array( $page->post_status, array( 'draft', 'pending' ), true ) && current_user_can( 'edit_post', $page->ID );
	$may   = current_user_can( 'manage_privacy_options' );
	$text  = __( 'This form asks visitors to confirm that they have read it, but there is nothing to open.', 'openplug-forms' );
	if ( $draft ) {
		$text .= ' ' . __( 'There is a draft: complete it and publish it.', 'openplug-forms' );
	} elseif ( ! $may ) {
		$text .= ' ' . __( 'Ask who runs the site to publish it.', 'openplug-forms' );
	}
	return array(
		'state'  => 'warning',
		'title'  => __( 'Your site has no privacy policy page yet.', 'openplug-forms' ),
		'text'   => $text,
		'url'    => $draft ? (string) get_edit_post_link( $page->ID, 'raw' ) : ( $may ? admin_url( 'options-privacy.php' ) : '' ),
		'button' => $draft ? __( 'Open the draft', 'openplug-forms' ) : __( 'Make the page', 'openplug-forms' ),
	);
}

/**
 * The blocks of a form, with the link to the privacy policy where it is missing.
 *
 * @param string $content Blocks.
 * @param string $url     Address of the privacy policy.
 * @return string
 */
function with_privacy_link( $content, $url ) {
	$open = '<a href="' . esc_url( $url ) . '">';
	$walk = function ( $blocks ) use ( &$walk, $open ) {
		foreach ( $blocks as $place => $block ) {
			if ( lacks_privacy_link( $block ) ) {
				$label = $block['attrs']['label'];
				$words = preg_quote( esc_html__( 'privacy policy', 'openplug-forms' ), '/' );
				$link  = preg_replace_callback(
					'/' . $words . '/iu',
					function ( $found ) use ( $open ) {
						return $open . $found[0] . '</a>';
					},
					$label,
					1,
					$count
				);
				// Other words: the whole line opens it.
				$blocks[ $place ]['attrs']['label'] = $count ? $link : $open . $label . '</a>';
			}
			$blocks[ $place ]['innerBlocks'] = $walk( $block['innerBlocks'] );
		}
		return $blocks;
	};
	return serialize_blocks( $walk( parse_blocks( $content ) ) );
}
