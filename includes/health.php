<?php
/**
 * What the forms say elsewhere: in Site Health, in the summary of the week, in the privacy policy.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

add_filter( 'site_status_tests', __NAMESPACE__ . '\\register_health_test' );
add_filter( 'openplug_weekly', __NAMESPACE__ . '\\weekly' );
add_action( 'admin_init', __NAMESPACE__ . '\\suggest_policy' );

/**
 * Adds our check to Site Health.
 *
 * @param array $tests Checks.
 * @return array
 */
function register_health_test( $tests ) {
	$tests['direct']['openplug_forms'] = array(
		'label' => __( 'Messages of the forms', 'openplug-forms' ),
		'test'  => __NAMESPACE__ . '\\health_test',
	);
	return $tests;
}

/**
 * Says whether the messages of the forms reach the mailbox.
 *
 * @return array
 */
function health_test() {
	$lost = count_messages( 'unsent' );
	return array(
		'test'        => 'openplug_forms',
		'status'      => $lost ? 'critical' : 'good',
		'badge'       => array( 'label' => __( 'Forms', 'openplug-forms' ), 'color' => 'blue' ),
		/* translators: %s: number of messages. */
		'label'       => $lost ? sprintf( _n( '%s message of your forms did not reach you by email', '%s messages of your forms did not reach you by email', $lost, 'openplug-forms' ), number_format_i18n( $lost ) ) : __( 'No message of your forms is waiting for you unread because of email', 'openplug-forms' ),
		'description' => '<p>' . esc_html( $lost ? __( 'They are kept on the site: read them there. Then find out why email does not leave.', 'openplug-forms' ) : __( 'When an email does not leave, the message is kept on the site and you are told here.', 'openplug-forms' ) ) . '</p>',
		'actions'     => $lost ? '<p><a href="' . esc_url( admin_url( 'admin.php?page=openplug-forms&tab=messages&status=unsent' ) ) . '">' . esc_html__( 'Read the messages', 'openplug-forms' ) . '</a></p>' : '',
	);
}

/**
 * Says how the week went.
 *
 * @param array[] $parts Parts of the summary.
 * @return array[]
 */
function weekly( $parts ) {
	$lines = array();
	$got   = count_messages( 'all', 0, 7 );
	$new   = count_messages( 'new' );
	$lost  = count_messages( 'unsent' );
	$spam  = count_messages( 'spam', 0, 7 );
	if ( $got ) {
		/* translators: %s: number of messages. */
		$lines[] = sprintf( _n( '%s message from your forms.', '%s messages from your forms.', $got, 'openplug-forms' ), number_format_i18n( $got ) );
	}
	if ( $new ) {
		/* translators: %s: number of messages. */
		$lines[] = sprintf( _n( '%s is still to read.', '%s are still to read.', $new, 'openplug-forms' ), number_format_i18n( $new ) );
	}
	if ( $lost ) {
		/* translators: %s: number of messages. */
		$lines[] = sprintf( _n( '%s did not reach you by email: read it on the site.', '%s did not reach you by email: read them on the site.', $lost, 'openplug-forms' ), number_format_i18n( $lost ) );
	}
	if ( $spam ) {
		/* translators: %s: number of messages. */
		$lines[] = sprintf( _n( '%s looked like spam.', '%s looked like spam.', $spam, 'openplug-forms' ), number_format_i18n( $spam ) );
	}
	$parts['openplug-forms'] = array(
		'name'       => __( 'Forms', 'openplug-forms' ),
		'url'        => admin_url( 'admin.php?page=openplug-forms' ),
		'capability' => 'manage_options',
		'lines'      => $lines,
	);
	return $parts;
}

/**
 * Suggests a text for the privacy policy, with the choices made in the settings.
 */
function suggest_policy() {
	$text = __( 'When you send a form of this site, what you write and the files you attach reach us by email.', 'openplug-forms' );
	if ( settings()->get( 'store' ) ) {
		$text .= ' ' . __( 'They are also kept on this site, where only the people who look after it can read them.', 'openplug-forms' );
		$days  = (int) settings()->get( 'days' );
		if ( $days ) {
			/* translators: %s: number of days. */
			$text .= ' ' . sprintf( _n( 'They are deleted after %s day.', 'They are deleted after %s days.', $days, 'openplug-forms' ), number_format_i18n( $days ) );
		}
		$text .= ' ' . __( 'You can ask us for a copy, or to delete them.', 'openplug-forms' );
	}
	$kinds = array();
	$forms = get_posts( array( 'post_type' => FORM, 'post_status' => 'publish', 'numberposts' => 200, 'fields' => 'ids' ) );
	update_meta_cache( 'post', $forms );
	foreach ( $forms as $id ) {
		$kinds = array_merge( $kinds, connections_of( form_settings( $id ) ) );
	}
	$services = array_intersect_key( connection_names(), array_flip( array_intersect( $kinds, array( 'mailchimp', 'brevo' ) ) ) );
	if ( $services ) {
		/* translators: %s: names of services. */
		$text .= ' ' . sprintf( __( 'If you ask for our newsletter, your email address and your name go to %s, which sends it.', 'openplug-forms' ), implode( ', ', $services ) );
	}
	if ( array_intersect( $kinds, array( 'webhook', 'chat' ) ) ) {
		$text .= ' ' . __( 'Some of your answers also reach the programs we work with every day: [write here which ones].', 'openplug-forms' );
	}
	$text .= ' ' . __( 'To stop abuse, a scrambled form of your internet address is counted for a short time, and never saved with the message.', 'openplug-forms' );
	wp_add_privacy_policy_content( 'OPForms', '<p>' . esc_html( $text ) . '</p>' );
}
