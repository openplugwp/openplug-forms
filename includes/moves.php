<?php
/**
 * What comes here from other plugins. The page that does it is in move.php.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Forms made with other plugins, and their place on the pages.
 *
 * @return array[] See sdk/INTERFACE.md.
 */
function moves() {
	$files  = array(
		'cf7'        => array( 'contact-form-7/wp-contact-form-7.php' ),
		'wpforms'    => array( 'wpforms-lite/wpforms.php', 'wpforms/wpforms.php' ),
		'gravity'    => array( 'gravityforms/gravityforms.php' ),
		'fluent'     => array( 'fluentform/fluentform.php', 'fluentformpro/fluentformpro.php' ),
		'forminator' => array( 'forminator/forminator.php' ),
	);
	$groups = array();
	foreach ( forms_to_import() as $key => $form ) {
		$groups[ strtok( $key, ':' ) ][ $key ] = $form;
	}
	$bad    = (array) settings()->get( '_unread' ); // Those nothing could be read in: no use in trying again.
	$places = $groups ? old_places() : array();
	$moves  = array();
	foreach ( $groups as $id => $forms ) {
		$left   = array_diff( array_keys( wp_list_filter( $forms, array( 'taken' => 0 ) ) ), $bad );
		$pages  = array();
		foreach ( array_intersect_key( $places, $forms ) as $list ) {
			$pages += array_flip( $list );
		}
		$lost = array();
		foreach ( array_intersect_key( $forms, array_flip( $bad ) ) as $form ) {
			/* translators: %s: name of a form. */
			$lost[] = sprintf( __( '“%s” could not be read: make it again.', 'openplug-forms' ), $form['title'] );
		}
		$moves[ $id ] = array(
			'name'  => import_sources()[ $id ],
			'files' => $files[ $id ],
			/* translators: %s: number of forms. */
			'what'  => sprintf( _n( '%s form', '%s forms', count( $forms ), 'openplug-forms' ), number_format_i18n( count( $forms ) ) ),
			'left'  => count( $left ),
			'said'  => __( 'Fields, choices, who gets the messages and the words of thanks. The copies wait as drafts. The messages received stay there.', 'openplug-forms' ),
			'lost'  => $lost,
			'url'   => settings()->url( 'forms' ),
			'copy'  => static function () use ( $left ) {
				$wrong = array();
				foreach ( $left as $key ) {
					$form = import_form( $key );
					if ( is_wp_error( $form ) ) {
						$wrong[ $key ] = $form->get_error_message();
					}
				}
				if ( $wrong ) {
					settings()->update( array( '_unread' => array_values( array_unique( array_merge( (array) settings()->get( '_unread' ), array_keys( $wrong ) ) ) ) ) );
				}
				return $wrong ? new \WP_Error( 'openplug_unreadable', implode( ' ', $wrong ), array( 'status' => 409 ) ) : true;
			},
		);
		if ( $pages ) {
			$moves[ $id . '-pages' ] = array(
				'name'   => import_sources()[ $id ],
				'files'  => $files[ $id ],
				/* translators: %s: number of pages. */
				'what'   => sprintf( _n( '%s page that shows the old forms', '%s pages that show the old forms', count( $pages ), 'openplug-forms' ), number_format_i18n( count( $pages ) ) ),
				'left'   => 1,
				'own'    => true,
				'said'   => __( 'Look at the copies, then put them in place of the old ones, all together.', 'openplug-forms' ),
				'url'    => settings()->url( 'forms', array( 'import' => 1 ) ) . '#pages',
				'button' => __( 'Put them on the pages', 'openplug-forms' ),
			);
		}
	}
	return $moves;
}
