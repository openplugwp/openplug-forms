<?php
/**
 * The page of the plugin: how things are, the forms, the settings, the export.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/** Who can make forms, who can read the messages. The settings are for who runs the site. */
const MAKERS  = 'edit_pages';
const READERS = 'edit_others_pages';

add_action( 'admin_menu', __NAMESPACE__ . '\\lead_here', 1 );
add_action( 'admin_menu', __NAMESPACE__ . '\\finish_menu', 10000 );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue' );
add_filter( 'parent_file', __NAMESPACE__ . '\\open_menu' );
add_filter( 'openplug_suite', __NAMESPACE__ . '\\invite', 20 );
add_filter( 'default_content', __NAMESPACE__ . '\\page_with_form', 10, 2 );
add_filter( 'option_page_capability_openplug_forms', __NAMESPACE__ . '\\who_saves', 20 );
add_action( 'admin_post_openplug_forms_export', __NAMESPACE__ . '\\handle_export' );
add_action( 'admin_post_openplug_forms_file', __NAMESPACE__ . '\\handle_file' );

/**
 * Leads the addresses of before to the page of today: the lists of forms and entries, one entry, the settings.
 */
function lead_here() {
	global $pagenow;
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only addresses that moved.
	$get  = array_filter( wp_unslash( $_GET ), 'is_string' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Each one is cleaned below.
	// phpcs:enable
	$type = isset( $get['post_type'] ) ? sanitize_key( $get['post_type'] ) : '';
	$page = 'admin.php?page=openplug-forms';
	$to   = '';
	if ( 'edit.php' === $pagenow && FORM === $type && isset( $get['page'] ) && 'openplug-forms' === $get['page'] ) {
		$to = $page . '&tab=' . ( isset( $get['tab'] ) && 'general' !== $get['tab'] ? sanitize_key( $get['tab'] ) : 'settings' );
	} elseif ( 'edit.php' === $pagenow && FORM === $type ) {
		$to = $page . '&tab=forms' . ( isset( $get['trashed'] ) ? '&gone=1' : '' );
	} elseif ( 'edit.php' === $pagenow && ENTRY === $type ) {
		$status = isset( $get['post_status'] ) ? sanitize_key( $get['post_status'] ) : '';
		$status = SPAM === $status ? 'spam' : ( 'trash' === $status ? 'trash' : '' );
		$to     = $page . '&tab=messages' . ( $status ? '&status=' . $status : '' ) . ( empty( $get['form'] ) ? '' : '&form=' . absint( $get['form'] ) ) . ( empty( $get['s'] ) ? '' : '&s=' . rawurlencode( $get['s'] ) );
	} elseif ( 'post-new.php' === $pagenow && FORM === $type ) {
		$to = $page . '&tab=forms&new=1';
	} elseif ( 'post.php' === $pagenow && isset( $get['post'], $get['action'] ) && 'edit' === $get['action'] && ENTRY === get_post_type( absint( $get['post'] ) ) ) {
		$to = $page . '&tab=messages&view=' . absint( $get['post'] );
	}
	if ( '' !== $to && current_user_can( MAKERS ) ) {
		wp_safe_redirect( admin_url( $to ) );
		exit;
	}
	// A message being opened is read, before anything counts the new ones.
	$open = isset( $get['page'], $get['view'] ) && 'openplug-forms' === $get['page'] ? absint( $get['view'] ) : 0;
	if ( $open && ENTRY === get_post_type( $open ) && current_user_can( 'edit_post', $open ) ) {
		delete_post_meta( $open, '_openplug_new' );
	}
}

/**
 * How many messages are to read, in the menu.
 */
function finish_menu() {
	global $menu, $submenu;
	$count  = current_user_can( READERS ) ? count_messages( 'new' ) : 0;
	$bubble = '';
	if ( $count ) {
		/* translators: Hidden text. %s: number of messages. */
		$spoken = sprintf( _n( '%s new message', '%s new messages', $count, 'openplug-forms' ), number_format_i18n( $count ) );
		$bubble = ' <span class="awaiting-mod count-' . $count . '"><span aria-hidden="true">' . number_format_i18n( $count ) . '</span><span class="screen-reader-text">' . esc_html( $spoken ) . '</span></span>';
	}
	// phpcs:disable WordPress.WP.GlobalVariablesOverride -- The only way to add a count to a menu.
	foreach ( (array) $menu as $i => $item ) {
		if ( 'openplug-forms' === $item[2] ) {
			$menu[ $i ][0] .= $bubble;
		}
	}
	// The first line is the messages.
	foreach ( isset( $submenu['openplug-forms'] ) ? $submenu['openplug-forms'] : array() as $i => $item ) {
		if ( 'openplug-forms' === $item[2] ) {
			$submenu['openplug-forms'][ $i ][0] .= $bubble;
		}
	}
	// phpcs:enable
}

/**
 * Keeps our menu open while a form is being changed.
 *
 * @param string $file Menu to open.
 * @return string
 */
function open_menu( $file ) {
	global $submenu_file, $typenow;
	if ( FORM === $typenow ) {
		$submenu_file = 'admin.php?page=openplug-forms&amp;tab=forms'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- The way WordPress offers.
		return 'openplug-forms';
	}
	return $file;
}

/**
 * On a site with no form yet, the line on the Plugins page after activation leads to the first one.
 *
 * @param array $members Plugins, by slug.
 * @return array
 */
function invite( $members ) {
	if ( isset( $members['openplug-forms'] ) ) {
		$members['openplug-forms']['setup'] = ! has_forms();
	}
	return $members;
}

/**
 * Who can save the settings: only who runs the site, though more people open the page.
 *
 * @return string
 */
function who_saves() {
	return 'manage_options';
}

/**
 * Loads our own style and script.
 */
function enqueue() {
	if ( settings()->is_here() ) {
		Ai::assets();
		wp_enqueue_style( 'openplug-forms-admin', plugins_url( 'assets/admin.css', __DIR__ ), array( 'openplug-forms-settings' ), VERSION );
		wp_enqueue_script( 'openplug-forms-admin', plugins_url( 'assets/admin.js', __DIR__ ), array(), VERSION, true );
		wp_localize_script(
			'openplug-forms-admin',
			'openplugFormsLogo',
			array(
				'usual' => logo_url( false ), // Without a picture of its own.
				'site'  => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'kinds' => MAIL_PICTURES,
				'wrong' => __( 'Many mail programs cannot show this picture, so the emails leave without it. Choose a PNG or JPG.', 'openplug-forms' ),
			)
		);
	}
}

/**
 * Whether there is a form, published or not.
 *
 * @return bool
 */
function has_forms() {
	return (bool) get_posts( array( 'post_type' => FORM, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ), 'numberposts' => 1, 'fields' => 'ids' ) );
}

/**
 * Describes the page.
 *
 * @return array
 */
function settings_page() {
	$words = '<a href="' . esc_url( admin_url( 'options-discussion.php#disallowed_keys' ) ) . '">' . esc_html__( 'Edit the words', 'openplug-forms' ) . '</a>';
	$new   = current_user_can( READERS ) ? count_messages( 'new' ) : 0;
	$tabs  = array(
		'messages' => array(
			'title'  => __( 'Messages', 'openplug-forms' ),
			'count'  => $new ? number_format_i18n( $new ) : '',
			'render' => __NAMESPACE__ . '\\render_messages',
		),
		'forms'    => array(
			'title'  => __( 'Forms', 'openplug-forms' ),
			'render' => __NAMESPACE__ . '\\render_forms',
		),
		'settings' => array(
			'title'    => __( 'Settings', 'openplug-forms' ),
			'preview'  => __NAMESPACE__ . '\\render_email_preview',
			'sections' => array(
				array(
					'title'  => __( 'Emails', 'openplug-forms' ),
					'text'   => __( 'How the emails of the forms look, for you and for your visitors. Who receives them, and what they say, is in each form.', 'openplug-forms' ),
					'fields' => array(
						'tidy' => array(
							'type'  => 'checkbox',
							'label' => __( 'Tidy emails', 'openplug-forms' ),
							'text'  => __( 'Send the answers in a table, under the logo of the site', 'openplug-forms' ),
							'help'  => __( 'The plain text travels in the same email, for the programs that read only that. If off, there is only the plain text.', 'openplug-forms' ),
						),
						'logo' => array(
							'type'  => 'image',
							'label' => __( 'Logo', 'openplug-forms' ),
							'help'  => ( '' === logo_problem() ? '' : '<span class="openplug-wrong" data-opforms-wrong>' . esc_html( logo_problem() ) . '</span><br>' ) . esc_html__( 'Empty: the logo of your theme, or the icon of the site. A PNG or JPG picture: many mail programs do not show SVG and WebP.', 'openplug-forms' ),
							'when'  => array( 'tidy' => array( 1 ) ),
						),
					),
				),
				array(
					'title'  => __( 'Messages', 'openplug-forms' ),
					'text'   => __( 'What is kept on this site. If an email gets lost, you find the message here.', 'openplug-forms' ),
					'fields' => array(
						'store'     => array(
							'type'  => 'checkbox',
							'label' => __( 'Keep the messages', 'openplug-forms' ),
							'text'  => __( 'Save them on this site, besides sending them by email', 'openplug-forms' ),
							'help'  => __( 'If off, a message whose email does not arrive is lost, and so is what looks like spam.', 'openplug-forms' ),
						),
						'days'      => array(
							'type'  => 'number',
							'label' => __( 'Delete messages after', 'openplug-forms' ),
							'after' => __( 'days', 'openplug-forms' ),
							'min'   => 0,
							'max'   => 3650,
							'help'  => __( '0: they stay until you delete them. Your privacy policy should say how long you keep them.', 'openplug-forms' ),
							'when'  => array( 'store' => array( 1 ) ),
						),
						'file_size' => array(
							'type'  => 'number',
							'label' => __( 'Largest file', 'openplug-forms' ),
							'after' => 'MB',
							'min'   => 1,
							'max'   => 1000,
							/* translators: %s: size, such as 64 MB. */
							'help'  => sprintf( __( 'For forms where visitors attach files. Your server accepts up to %s.', 'openplug-forms' ), size_format( wp_max_upload_size() ) ),
						),
					),
				),
				array(
					'title'  => __( 'Spam', 'openplug-forms' ),
					'text'   => __( 'Every form already has a hidden field and a timer that stop most programs. What looks like spam waits for 30 days in Messages, Spam. Nothing is sent to other services.', 'openplug-forms' ),
					'fields' => array(
						'limit'   => array(
							'type'  => 'number',
							'label' => __( 'Most messages in 10 minutes', 'openplug-forms' ),
							'after' => __( 'from the same connection', 'openplug-forms' ),
							'min'   => 0,
							'max'   => 1000,
							'help'  => __( '0: no limit. Choose it if visitors are told that they sent too many messages and it is not true: on some servers all of them seem to use the same connection.', 'openplug-forms' ),
						),
						'links'   => array(
							'type'  => 'number',
							'label' => __( 'Most links in a message', 'openplug-forms' ),
							'after' => __( 'links', 'openplug-forms' ),
							'min'   => 0,
							'max'   => 100,
							'help'  => __( 'A message with more is treated as spam. 0: any number.', 'openplug-forms' ),
						),
						'blocked' => array(
							'type'  => 'checkbox',
							'label' => __( 'Blocked words', 'openplug-forms' ),
							'text'  => __( 'Treat as spam messages with the words that are not allowed in comments', 'openplug-forms' ),
							'help'  => $words,
						),
					),
				),
				array(
					'title'  => __( 'Newsletters', 'openplug-forms' ),
					'text'   => __( 'With a key, a form can add to your newsletter who ticks its consent. Which list, and which consent, you choose in each form, under “Send elsewhere too”.', 'openplug-forms' ),
					'fields' => array(
						'mailchimp_key' => array(
							'type'     => 'password',
							'label'    => __( 'Key of Mailchimp', 'openplug-forms' ),
							'sanitize' => __NAMESPACE__ . '\\lock_key',
							'help'     => esc_html__( 'In Mailchimp: your picture, Account & billing, Extras, API keys, Create A Key. To delete the one saved here, write only a dash.', 'openplug-forms' ),
						),
						'news_confirm'  => array(
							'type'  => 'checkbox',
							'label' => __( 'Confirmation in Mailchimp', 'openplug-forms' ),
							'text'  => __( 'Mailchimp asks people to confirm by email before it adds them', 'openplug-forms' ),
							'help'  => __( 'It proves that the address belongs to who wrote it. In several countries it is expected.', 'openplug-forms' ),
						),
						'brevo_key'     => array(
							'type'     => 'password',
							'label'    => __( 'Key of Brevo', 'openplug-forms' ),
							'sanitize' => __NAMESPACE__ . '\\lock_key',
							'help'     => esc_html__( 'In Brevo: Settings, SMTP & API, API keys, Generate a new API key. To delete the one saved here, write only a dash.', 'openplug-forms' ),
						),
					),
				),
			),
		),
	);
	if ( ! current_user_can( READERS ) ) {
		unset( $tabs['messages'] );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		unset( $tabs['settings'] );
	}
	return array(
		'name'       => 'OPForms',
		'title'      => __( 'Forms', 'openplug-forms' ),
		'menu'       => __( 'Forms', 'openplug-forms' ),
		'main'       => array( 26, 'M3 2h14a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zM5 5v1.500h6V5zm0 3v3h10V8zm5 5v2.500h5V13z' ),
		'intro'      => esc_html__( 'Visitors write to you from your pages. The messages reach your mailbox, and stay here too.', 'openplug-forms' ),
		'capability' => MAKERS,
		'load'       => __NAMESPACE__ . '\\handle_page',
		'overview'   => __NAMESPACE__ . '\\overview',
		'tabs'       => $tabs,
	);
}

/**
 * Shows an email with the look that is being chosen.
 */
function render_email_preview() {
	$user = wp_get_current_user();
	$form = unsaved_form( 0, __( 'Contact', 'openplug-forms' ), '' );
	$rows = array(
		'name'    => array( 'label' => __( 'Name', 'openplug-forms' ), 'type' => 'text', 'value' => $user->display_name ),
		'email'   => array( 'label' => __( 'Email', 'openplug-forms' ), 'type' => 'email', 'value' => $user->user_email ),
		'message' => array( 'label' => __( 'Message', 'openplug-forms' ), 'type' => 'textarea', 'value' => __( 'Hello, are you open on Saturday?', 'openplug-forms' ) ),
	);
	previewing( $form );
	echo '<div class="card openplug-panel"><div class="openplug-head"><h2>' . esc_html__( 'The email you receive', 'openplug-forms' ) . '</h2></div>';
	render_mail( array( 'html' => notification_letter( $form, $rows, home_url( '/' ), 0 ), 'text' => fill( '{all}', $rows, $form ) . "\n\n--\n" . home_url( '/' ) ), ! settings()->get( 'tidy' ) );
	echo '</div>';
	previewing( null );
}

/**
 * Prints an email in a frame of its own, where nothing can run.
 *
 * @param array     $mail  Email, with html and text.
 * @param bool|null $plain Whether the text is on view. Null: when there is no other.
 */
function render_mail( array $mail, $plain = null ) {
	$plain = null === $plain ? '' === $mail['html'] : $plain;
	if ( '' !== $mail['html'] ) {
		echo '<iframe class="opforms-mail" sandbox="allow-same-origin" title="' . esc_attr__( 'The email', 'openplug-forms' ) . '" srcdoc="' . esc_attr( $mail['html'] ) . '"' . ( $plain ? ' hidden' : '' ) . '></iframe>';
	}
	echo '<pre class="opforms-mail"' . ( $plain ? '' : ' hidden' ) . '>' . esc_html( $mail['text'] ) . '</pre>';
}

/**
 * How the forms are, for the top of the page and for Home.
 *
 * @return array state, title, text, number, label, todo.
 */
function overview() {
	$forms = get_posts( array( 'post_type' => FORM, 'post_status' => 'publish', 'numberposts' => 100 ) );
	$new   = count_messages( 'new' );
	$lost  = count_messages( 'unsent' );
	$month = count_messages( 'all', 0, 30 );
	$now   = array(
		'state'  => 'good',
		'title'  => __( 'No new messages', 'openplug-forms' ),
		'text'   => __( 'You have read them all.', 'openplug-forms' ),
		'number' => number_format_i18n( $month ),
		'label'  => __( 'messages in 30 days', 'openplug-forms' ),
		'todo'   => array(),
	);
	if ( $lost ) {
		$now['todo'][] = array(
			'state'  => 'bad',
			/* translators: %s: number of messages. */
			'title'  => sprintf( _n( '%s message did not reach you by email', '%s messages did not reach you by email', $lost, 'openplug-forms' ), number_format_i18n( $lost ) ),
			'text'   => _n( 'It is kept here: read it, so nobody waits for an answer. It says why its email did not leave.', 'They are kept here: read them, so nobody waits for an answer. Each one says why its email did not leave.', $lost, 'openplug-forms' ),
			'url'    => settings()->url( 'messages', array( 'status' => 'unsent' ) ),
			'button' => _n( 'Read it', 'Read them', $lost, 'openplug-forms' ),
		);
	}
	$stuck = lost_deliveries();
	if ( $stuck ) {
		$first         = reset( $stuck );
		$now['todo'][] = array(
			'state'  => 'warning',
			/* translators: %s: number of messages. */
			'title'  => sprintf( _n( '%s message did not reach the other places you chose', '%s messages did not reach the other places you chose', count( $stuck ), 'openplug-forms' ), number_format_i18n( count( $stuck ) ) ),
			'text'   => $first['problem'],
			'url'    => settings()->url( 'forms', array( 'preview' => $first['form'] ) ) . '#opforms-elsewhere',
			'button' => __( 'Look at it', 'openplug-forms' ),
		);
	}
	foreach ( $forms as $form ) {
		$problems = form_problems( $form->ID );
		if ( $problems ) {
			$now['todo'][] = array(
				'state'  => 'warning',
				/* translators: %s: name of a form. */
				'title'  => sprintf( __( 'The form “%s” has something to fix', 'openplug-forms' ), $form->post_title ),
				'text'   => implode( ' ', $problems ),
				'url'    => (string) get_edit_post_link( $form->ID, 'raw' ),
				'button' => __( 'Change the form', 'openplug-forms' ),
			);
		}
	}
	if ( ! $forms ) {
		$now['state']  = 'off';
		$now['title']  = __( 'No form on the site yet', 'openplug-forms' );
		$now['text']   = __( 'Choose one that is ready, say who gets the messages, and it is on a page.', 'openplug-forms' );
		$now['number'] = '';
		$now['todo'][] = array(
			'state'  => 'off',
			'title'  => __( 'Let visitors write to you', 'openplug-forms' ),
			'text'   => $now['text'],
			'url'    => settings()->url( 'forms', array( 'new' => 1 ) ),
			'button' => __( 'Choose a form', 'openplug-forms' ),
		);
	} elseif ( $now['todo'] ) {
		$now['state'] = $now['todo'][0]['state'];
		$now['title'] = $now['todo'][0]['title'];
		$now['text']  = $now['todo'][0]['text'];
	} elseif ( $new ) {
		/* translators: %s: number of messages. */
		$now['title'] = sprintf( _n( '%s new message', '%s new messages', $new, 'openplug-forms' ), number_format_i18n( $new ) );
		$now['text']  = _n( 'It is in your mailbox too.', 'They are in your mailbox too.', $new, 'openplug-forms' );
	} elseif ( ! count_messages( 'all' ) ) {
		$now['title']  = __( 'Your form waits for its first message', 'openplug-forms' );
		$now['text']   = __( 'Send a test, to see the email that arrives.', 'openplug-forms' );
		$now['number'] = '';
		if ( ! get_option( 'openplug_forms_tested' ) ) {
			$now['todo'][] = array(
				'state'  => 'off',
				'title'  => __( 'Try your form', 'openplug-forms' ),
				'text'   => __( 'One click fills it in and sends it to you.', 'openplug-forms' ),
				'url'    => settings()->url( 'forms', array( 'preview' => $forms[0]->ID ) ),
				'button' => __( 'Send a test', 'openplug-forms' ),
			);
		}
	}
	return $now;
}

/**
 * Prints how the forms are, what to do, and how the month went.
 */
function render_status() {
	$now   = overview();
	$new   = count_messages( 'new' );
	$first = $now['todo'] ? $now['todo'][0] : ( $new ? array(
		'url'    => settings()->url( 'messages', array( 'status' => 'new' ) ),
		'button' => __( 'Read the new ones', 'openplug-forms' ),
	) : array(
		'url'    => settings()->url( 'forms', array( 'new' => 1 ) ),
		'button' => __( 'Add a form', 'openplug-forms' ),
	) );
	settings()->status(
		$now['state'],
		$now['title'],
		esc_html( $now['text'] ),
		array(
			__( 'Messages in 30 days', 'openplug-forms' ) => number_format_i18n( count_messages( 'all', 0, 30 ) ),
			__( 'Still to read', 'openplug-forms' )       => number_format_i18n( $new ),
			__( 'Looked like spam', 'openplug-forms' )    => number_format_i18n( count_messages( 'spam' ) ),
		),
		function () use ( $first ) {
			echo '<a class="button button-primary" href="' . esc_url( $first['url'] ) . '">' . esc_html( $first['button'] ) . '</a>';
		}
	);
	settings()->todo( array_slice( $now['todo'], 1 ) ); // The first one is above.
}

/**
 * Prints the messages of the last month as a chart, if there are some.
 */
function render_month() {
	global $wpdb;
	$rows = array();
	for ( $day = 29; $day >= 0; $day-- ) {
		$rows[ wp_date( 'Y-m-d', time() - $day * DAY_IN_SECONDS ) ] = array( 0, 0 );
	}
	// phpcs:disable WordPress.DB
	$counts = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(post_date) AS day, post_status = %s AS spam, COUNT(*) AS total FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish', %s) AND post_date >= %s GROUP BY day, spam", SPAM, ENTRY, SPAM, array_key_first( $rows ) ) );
	// phpcs:enable
	foreach ( $counts as $count ) {
		if ( isset( $rows[ $count->day ] ) ) {
			$rows[ $count->day ][ (int) $count->spam ] = (int) $count->total;
		}
	}
	if ( array_sum( array_map( 'array_sum', $rows ) ) < 5 ) {
		return; // A few messages say more in the list.
	}
	$shown = array();
	foreach ( $rows as $day => $numbers ) {
		$shown[ date_i18n( get_option( 'date_format' ), strtotime( $day ) ) ] = $numbers;
	}
	settings()->chart( __( 'Last 30 days', 'openplug-forms' ), array( __( 'Messages', 'openplug-forms' ), __( 'Looked like spam', 'openplug-forms' ) ), $shown );
}

/**
 * Prints the forms, or what was asked: a new one, or one to try.
 */
function render_forms() {
	require_once __DIR__ . '/list.php';
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	$new   = isset( $_GET['new'] ) ? sanitize_key( $_GET['new'] ) : '';
	$id    = isset( $_GET['preview'] ) ? absint( $_GET['preview'] ) : 0;
	$trash = isset( $_GET['status'] ) && 'trash' === $_GET['status'];
	$gone  = isset( $_GET['gone'] );
	// phpcs:enable
	if ( $id && FORM === get_post_type( $id ) && 'trash' !== get_post_status( $id ) && current_user_can( 'edit_post', $id ) ) {
		render_try( $id );
		return;
	}
	if ( isset( $_GET['import'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
		render_import();
		return;
	}
	if ( '' !== $new || ! has_forms() ) {
		render_start( $new );
		return;
	}
	if ( $gone ) {
		wp_admin_notice( esc_html__( 'The form is in the Trash: you can take it back from there. Its messages stay.', 'openplug-forms' ), array( 'type' => 'success', 'dismissible' => true ) );
	}
	$counts = wp_count_posts( FORM );
	$url    = settings()->url( 'forms', $trash ? array( 'status' => 'trash' ) : array() );
	echo '<div class="openplug-bar"><h2>' . esc_html( $trash ? __( 'Forms in the Trash', 'openplug-forms' ) : __( 'Your forms', 'openplug-forms' ) ) . '</h2><div class="openplug-buttons">' . ( can_import() ? '<a class="button" href="' . esc_url( settings()->url( 'forms', array( 'import' => 1 ) ) ) . '">' . esc_html__( 'Copy the forms of another plugin', 'openplug-forms' ) . '</a>' : '' ) . '<a class="button button-primary" href="' . esc_url( settings()->url( 'forms', array( 'new' => 1 ) ) ) . '">' . esc_html__( 'Add a form', 'openplug-forms' ) . '</a></div></div>';
	$pills = '';
	if ( $counts->trash || $trash ) {
		$pills = sprintf(
			'<ul class="openplug-pills"><li><a href="%s"%s>%s</a></li><li><a href="%s"%s>%s <span>%s</span></a></li></ul>',
			esc_url( settings()->url( 'forms' ) ),
			$trash ? '' : ' aria-current="page"',
			esc_html__( 'All', 'openplug-forms' ),
			esc_url( settings()->url( 'forms', array( 'status' => 'trash' ) ) ),
			$trash ? ' aria-current="page"' : '',
			esc_html__( 'Trash', 'openplug-forms' ),
			esc_html( number_format_i18n( $counts->trash ) )
		);
	}
	$table = new Listing(
		array(
			'url'     => $url,
			'columns' => array(
				'name'     => __( 'Form', 'openplug-forms' ),
				'pages'    => __( 'Where it is', 'openplug-forms' ),
				'to'       => __( 'Who gets the messages', 'openplug-forms' ),
				'messages' => __( 'Messages', 'openplug-forms' ),
			),
			'search'  => $counts->publish + $counts->draft > 20,
			'views'   => $pills,
			'bulk'    => array(),
			'empty'   => $trash ? __( 'The Trash is empty.', 'openplug-forms' ) : __( 'No form with these words.', 'openplug-forms' ),
			'read'    => function ( $query ) use ( $trash ) {
				$forms = new \WP_Query(
					array(
						'post_type'      => FORM,
						'post_status'    => $trash ? 'trash' : array( 'publish', 'draft', 'pending', 'private', 'future' ),
						'posts_per_page' => $query['limit'],
						'offset'         => $query['offset'],
						's'              => $query['search'],
						'orderby'        => 'title',
						'order'          => 'ASC',
					)
				);
				return array( $forms->posts, $forms->found_posts );
			},
			'cell'    => function ( $post, $column ) use ( $url, $trash ) {
				return form_cell( $post, $column, $url, $trash );
			},
		)
	);
	$table->show();
}

/**
 * Prints a cell of the list of the forms.
 *
 * @param \WP_Post $form   Form.
 * @param string   $column Column.
 * @param string   $url    Address of the list.
 * @param bool     $trash  Whether the list is the Trash.
 * @return string|array HTML, with the actions for the first column.
 */
function form_cell( $form, $column, $url, $trash ) {
	$id       = $form->ID;
	$title    = '' !== $form->post_title ? $form->post_title : __( '(no name)', 'openplug-forms' );
	$settings = form_settings( $id );
	if ( 'name' === $column ) {
		$edit    = (string) get_edit_post_link( $id, 'raw' );
		$actions = array();
		$state   = 'publish' === $form->post_status || $trash ? '' : ' <span class="openplug-tag">' . esc_html__( 'Not published', 'openplug-forms' ) . '</span>';
		if ( $trash ) {
			$actions['restore'] = '<a href="' . esc_url( Listing::action( $url, 'restore', $id ) ) . '">' . esc_html__( 'Take it back', 'openplug-forms' ) . '</a>';
			$actions['delete']  = '<a class="submitdelete" data-openplug-confirm="' . esc_attr__( 'Delete this form? It cannot be brought back. Its messages stay.', 'openplug-forms' ) . '" data-openplug-yes="' . esc_attr__( 'Delete', 'openplug-forms' ) . '" href="' . esc_url( Listing::action( $url, 'delete', $id ) ) . '">' . esc_html__( 'Delete', 'openplug-forms' ) . '</a>';
		} elseif ( current_user_can( 'edit_post', $id ) ) {
			$actions['edit']    = '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Change', 'openplug-forms' ) . '</a>';
			$actions['preview'] = '<a href="' . esc_url( settings()->url( 'forms', array( 'preview' => $id ) ) ) . '">' . esc_html__( 'Preview and test', 'openplug-forms' ) . '</a>';
			if ( current_user_can( 'delete_post', $id ) ) {
				$ask = 'publish' === $form->post_status && pages_of( $id ) ? __( 'Move this form to the Trash? It disappears from the pages where it is. Its messages stay.', 'openplug-forms' ) : __( 'Move this form to the Trash? Its messages stay.', 'openplug-forms' );

				$actions['trash'] = '<a class="submitdelete" data-openplug-confirm="' . esc_attr( $ask ) . '" data-openplug-yes="' . esc_attr__( 'Move to Trash', 'openplug-forms' ) . '" href="' . esc_url( Listing::action( $url, 'trash', $id ) ) . '">' . esc_html__( 'Trash', 'openplug-forms' ) . '</a>';
			}
		}
		$name = $trash || ! current_user_can( 'edit_post', $id ) ? esc_html( $title ) : '<a class="row-title" href="' . esc_url( settings()->url( 'forms', array( 'preview' => $id ) ) ) . '">' . esc_html( $title ) . '</a>';
		return array( '<span class="opforms-small" aria-hidden="true">' . picture( form_fields( $id ) ) . '</span><strong>' . $name . '</strong>' . $state, $actions );
	}
	if ( 'pages' === $column ) {
		$pages = array();
		foreach ( pages_of( $id ) as $page ) {
			$pages[] = '' === $page['url'] ? esc_html( $page['title'] ) : '<a href="' . esc_url( $page['url'] ) . '">' . esc_html( $page['title'] ) . '</a>';
		}
		return $pages ? implode( '<br>', array_slice( $pages, 0, 4 ) ) . ( count( $pages ) > 4 ? '<br>…' : '' ) : '<span class="openplug-mood openplug-off">' . esc_html__( 'On no page yet', 'openplug-forms' ) . '</span>';
	}
	if ( 'to' === $column ) {
		$others = array_diff( array_unique( array_filter( array_column( clean_rules( $settings['rules'] ), 'to' ) ) ), array( $settings['to'] ) );
		$shown  = esc_html( '' !== $settings['to'] ? $settings['to'] : (string) get_option( 'admin_email' ) );
		return $shown . ( $others ? '<br><span class="description">' . esc_html__( 'Or, by the answer:', 'openplug-forms' ) . ' ' . esc_html( implode( ', ', $others ) ) . '</span>' : '' );
	}
	$count = number_format_i18n( count_messages( 'all', $id ) );
	return current_user_can( READERS ) ? '<a href="' . esc_url( settings()->url( 'messages', array( 'form' => $id ) ) ) . '">' . esc_html( $count ) . '</a>' : esc_html( $count );
}

/**
 * Starts a new page with a form already in it.
 *
 * @param string   $content Content.
 * @param \WP_Post $post    New page.
 * @return string
 */
function page_with_form( $content, $post ) {
	$id = isset( $_GET['openplug_form'] ) ? absint( $_GET['openplug_form'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only fills in an unsaved page.
	return $id && 'page' === $post->post_type && FORM === get_post_type( $id ) ? get_comment_delimited_block_content( 'openplug/form', array( 'id' => $id ), '' ) : $content;
}

/**
 * Name of the form of an entry.
 *
 * @param int $id Form ID.
 * @return string
 */
function form_title( $id ) {
	return FORM === get_post_type( $id ) ? (string) get_post_field( 'post_title', $id, 'raw' ) : __( 'Deleted form', 'openplug-forms' );
}

/**
 * Sends the entries as CSV.
 */
function handle_export() {
	check_admin_referer( 'openplug_forms_export' );
	if ( ! current_user_can( 'edit_others_pages' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-forms' ), '', array( 'response' => 403 ) );
	}
	$form  = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
	$query = array( 'post_type' => ENTRY, 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' );
	$ids   = get_posts( $form ? $query + array( 'post_parent' => $form ) : $query );
	// A few at a time, straight from the database: all together, thousands would not fit in memory.
	$read    = function () use ( $ids ) {
		global $wpdb;
		foreach ( array_chunk( $ids, 500 ) as $some ) {
			// phpcs:ignore WordPress.DB
			$posts = $wpdb->get_results( "SELECT ID, post_date, post_parent, post_content FROM {$wpdb->posts} WHERE ID IN (" . implode( ',', array_map( 'intval', $some ) ) . ')', OBJECT_K );
			foreach ( $some as $id ) {
				$rows = isset( $posts[ $id ] ) ? json_decode( $posts[ $id ]->post_content, true ) : null;
				if ( is_array( $rows ) ) {
					yield $posts[ $id ] => $rows;
				}
			}
		}
	};
	$columns = array();
	foreach ( $read() as $rows ) {
		foreach ( $rows as $name => $row ) {
			$columns += array( $name => $row['label'] );
		}
	}
	// A cell that starts like a formula would run in a spreadsheet.
	$safe = function ( $text ) {
		$text = preg_match( '/^[=+\-@\t\r]/', $text ) && ! preg_match( '/^[+\-]?[\d\s().\/\-]+$/', $text ) ? "'" . $text : $text;
		// In many countries spreadsheets divide the cells at semicolons, and at new lines, even between quotes.
		return preg_replace( '/([;\t\r\n]\s*)(?=[=+\-@])/', "\$1'", $text );
	};
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=entries-' . wp_date( 'Y-m-d' ) . '.csv' );
	// phpcs:disable WordPress.WP.AlternativeFunctions
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" ); // Excel needs it to read accents.
	fputcsv( $out, array_merge( array( __( 'Date', 'openplug-forms' ), __( 'Form', 'openplug-forms' ) ), array_map( $safe, array_values( $columns ) ) ), ',', '"', '' );
	foreach ( $read() as $post => $rows ) {
		$line = array( $post->post_date, $safe( get_post_field( 'post_title', $post->post_parent, 'raw' ) ) );
		foreach ( array_keys( $columns ) as $name ) {
			$line[] = isset( $rows[ $name ] ) ? $safe( row_text( $rows[ $name ] ) ) : '';
		}
		fputcsv( $out, $line, ',', '"', '' );
	}
	fclose( $out );
	// phpcs:enable
	exit;
}

/**
 * Sends a file received with a form.
 */
function handle_file() {
	check_admin_referer( 'openplug_forms_file' );
	$id   = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
	$name = isset( $_GET['field'] ) ? sanitize_key( $_GET['field'] ) : '';
	$place = isset( $_GET['place'] ) ? absint( $_GET['place'] ) : 0;
	$rows  = ENTRY === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ? entry_rows( $id ) : array();
	$files = isset( $rows[ $name ] ) ? row_files( $rows[ $name ] ) : array();
	$file  = isset( $files[ $place ] ) ? $files[ $place ]['path'] : '';
	if ( ! $file || ! is_file( $file ) ) {
		wp_die( esc_html__( 'This file is not there any more.', 'openplug-forms' ), '', array( 'response' => 404 ) );
	}
	// Only what is really a picture opens on the page. Everything else is downloaded.
	$picture = isset( $_GET['show'] ) ? picture_kind( $file ) : '';
	nocache_headers();
	header( 'X-Content-Type-Options: nosniff' );
	header( "Content-Security-Policy: default-src 'none'; sandbox" );
	header( 'Content-Type: ' . ( '' === $picture ? 'application/octet-stream' : $picture ) );
	header( 'Content-Disposition: ' . ( '' === $picture ? 'attachment' : 'inline' ) . '; filename="' . sanitize_file_name( $files[ $place ]['title'] ) . '"' );
	header( 'Content-Length: ' . filesize( $file ) );
	readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}
