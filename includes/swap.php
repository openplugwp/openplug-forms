<?php
/**
 * Puts our copies of the forms on the pages, in place of those of another plugin. Each change can be taken back.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * How the other plugins write a form in a page: as a block and as a shortcode. The first group is the number of the form.
 *
 * @return string[][]
 */
function old_marks() {
	return array(
		'cf7'        => array( '~<!-- wp:contact-form-7/contact-form-selector (\{.*?\}) -->.*?<!-- /wp:contact-form-7/contact-form-selector -->~s', '~\[contact-form-7\s[^\]]*?\bid=["\']?([\w]+)[^\]]*\]~' ),
		'wpforms'    => array( '~<!-- wp:wpforms/form-selector (\{.*?\}) /-->~s', '~\[wpforms\s[^\]]*?\bid=["\']?(\d+)[^\]]*\]~' ),
		'gravity'    => array( '~<!-- wp:gravityforms/form (\{.*?\}) /-->~s', '~\[gravityforms?\s[^\]]*?\bid=["\']?(\d+)[^\]]*\]~' ),
		'fluent'     => array( '~<!-- wp:fluentfom/guten-block (\{.*?\}) /-->~s', '~\[fluentform\s[^\]]*?\bid=["\']?(\d+)[^\]]*\]~' ),
		'forminator' => array( '~<!-- wp:forminator/forms (\{.*?\}) /-->~s', '~\[forminator_form\s[^\]]*?\bid=["\']?(\d+)[^\]]*\]~' ),
	);
}

/**
 * The forms of other plugins written in a text.
 *
 * @param string $text Content of a page.
 * @return array[] Each with source, such as cf7:12, the piece as it is written, and whether it is a block.
 */
function old_forms_in( $text ) {
	$found = array();
	foreach ( old_marks() as $plugin => $marks ) {
		foreach ( $marks as $place => $mark ) {
			preg_match_all( $mark, $text, $all, PREG_SET_ORDER );
			foreach ( $all as $one ) {
				$id = $one[1];
				if ( ! $place ) {
					$says = json_decode( $id, true );
					$id   = '';
					foreach ( array( 'id', 'formId', 'module_id' ) as $key ) {
						$id = '' === $id && isset( $says[ $key ] ) && is_scalar( $says[ $key ] ) ? (string) $says[ $key ] : $id;
					}
				}
				$id = 'cf7' === $plugin ? cf7_number( $id ) : (int) $id;
				if ( $id ) {
					$found[] = array( $plugin . ':' . $id, $one[0], ! $place );
				}
			}
			if ( ! $place ) {
				$text = preg_replace( $mark, '', $text ); // The block holds the shortcode too.
			}
		}
	}
	return $found;
}

/**
 * Number of a form of Contact Form 7: its shortcodes have the first letters of a code instead.
 *
 * @param string $id As written.
 * @return int
 */
function cf7_number( $id ) {
	global $wpdb;
	static $known = array();
	if ( ! isset( $known[ $id ] ) ) {
		$known[ $id ] = strlen( $id ) >= 7 ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_hash' AND meta_value LIKE %s LIMIT 1", $wpdb->esc_like( $id ) . '%' ) ) : 0; // phpcs:ignore WordPress.DB
		$known[ $id ] = $known[ $id ] || ! ctype_digit( (string) $id ) ? $known[ $id ] : (int) $id;
	}
	return $known[ $id ];
}

/**
 * The pages that show forms of other plugins.
 *
 * @return array[] IDs of pages, by source.
 */
function old_places() {
	global $wpdb;
	$places = array();
	$like   = array();
	foreach ( array( '<!-- wp:contact-form-7/', '[contact-form-7 ', '<!-- wp:wpforms/', '[wpforms ', '<!-- wp:gravityforms/', '[gravityform', '<!-- wp:fluentfom/', '[fluentform ', '<!-- wp:forminator/', '[forminator_form ' ) as $piece ) {
		$like[] = $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( $piece ) . '%' );
	}
	$posts = $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','private','future','pending','draft') AND post_type <> 'revision' AND ( " . implode( ' OR ', $like ) . ' ) ORDER BY ID LIMIT 500' ); // phpcs:ignore WordPress.DB -- Prepared above.
	foreach ( $posts as $post ) {
		foreach ( old_forms_in( $post->post_content ) as $form ) {
			$places[ $form[0] ][ (int) $post->ID ] = (int) $post->ID;
		}
	}
	return array_map( 'array_values', $places );
}

/**
 * Puts our copies in place of the old forms, and publishes them.
 *
 * @param string[] $sources Forms, such as cf7:12. They must have been copied.
 * @return array pages (IDs changed), forms (IDs published), left (pages that could not be changed).
 */
function swap_forms( array $sources ) {
	$all   = forms_to_import();
	$ours  = array();
	$pages = array();
	$left  = array();
	foreach ( $sources as $source ) {
		if ( ! empty( $all[ $source ]['taken'] ) ) {
			$ours[ $source ] = $all[ $source ]['taken'];
		}
	}
	$forms = array();
	foreach ( array_intersect_key( old_places(), $ours ) as $source => $list ) {
		$pages += array_flip( $list );
		$form   = $ours[ $source ];
		if ( 'publish' !== get_post_status( $form ) && current_user_can( 'publish_post', $form ) ) {
			History::way( 'openplug-forms/form-state', array( 'id' => $form, 'state' => get_post_status( $form ) ) );
			wp_update_post( array( 'ID' => $form, 'post_status' => 'publish' ) );
			$forms[] = $form;
		}
		if ( 'publish' !== get_post_status( $form ) ) {
			unset( $ours[ $source ] ); // Visitors would find an empty place.
		}
	}
	foreach ( array_keys( $pages ) as $id ) {
		$content = get_post_field( 'post_content', $id, 'raw' );
		$rows    = array();
		foreach ( old_forms_in( $content ) as $form ) {
			if ( isset( $ours[ $form[0] ] ) ) {
				$rows[] = array( $id, $form[1], $form[2] ? '<!-- wp:openplug/form {"id":' . (int) $ours[ $form[0] ] . '} /-->' : '[opforms id="' . (int) $ours[ $form[0] ] . '"]' );
			}
		}
		if ( ! $rows || ! write_pieces( $id, $rows ) ) {
			$left[] = $id;
		}
	}
	delete_transient( 'openplug_forms_places' );
	return array(
		'pages' => array_values( array_diff( array_keys( $pages ), $left ) ),
		'forms' => $forms,
		'left'  => $left,
	);
}

/**
 * Puts some pieces of a page in place of others, with the way back.
 *
 * @param int     $id   Page.
 * @param array[] $rows Each with the page, what there is and what goes there.
 * @return bool
 */
function write_pieces( $id, array $rows ) {
	$content = (string) get_post_field( 'post_content', $id, 'raw' );
	$back    = array();
	if ( ! current_user_can( 'edit_post', $id ) ) {
		return false;
	}
	foreach ( $rows as $row ) {
		$at = strpos( $content, $row[1] );
		if ( false !== $at ) {
			$content = substr_replace( $content, $row[2], $at, strlen( $row[1] ) );
			array_unshift( $back, array( $id, $row[2], $row[1] ) );
		}
	}
	if ( ! $back ) {
		return false;
	}
	$saved = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $content ) ), true );
	if ( is_wp_error( $saved ) ) {
		return false;
	}
	History::way( 'openplug-forms/put-pieces', array( 'rows' => $back ), array(), array( 'post-' . $id => get_the_title( $id ) ) );
	return true;
}

/**
 * Prints the pages where the old forms are, to change them.
 */
function render_swap() {
	$all  = forms_to_import();
	$rows = '';
	foreach ( old_places() as $source => $pages ) {
		if ( ! isset( $all[ $source ] ) ) {
			continue;
		}
		$links = array();
		foreach ( array_slice( $pages, 0, 5 ) as $page ) {
			$title   = get_the_title( $page );
			$links[] = '<a href="' . esc_url( (string) get_permalink( $page ) ) . '" target="_blank">' . esc_html( '' === $title ? '#' . $page : $title ) . '</a>';
		}
		$more  = count( $pages ) - count( $links );
		$taken = $all[ $source ]['taken'];
		$rows .= '<li><div><label><input type="checkbox" name="sources[]" value="' . esc_attr( $source ) . '"' . ( $taken ? ' checked' : ' disabled' ) . '> <strong>' . esc_html( $all[ $source ]['title'] ) . '</strong> <span class="description">' . esc_html( $all[ $source ]['plugin'] ) . '</span></label><p>' . implode( ', ', $links ) . ( $more > 0 ? ' ' . esc_html( /* translators: %s: number of pages. */ sprintf( __( 'and %s more', 'openplug-forms' ), number_format_i18n( $more ) ) ) : '' ) . '</p></div>';
		$rows .= $taken ? '<a class="button" href="' . esc_url( settings()->url( 'forms', array( 'preview' => $taken ) ) ) . '">' . esc_html__( 'Look at the copy', 'openplug-forms' ) . '</a>' : '<span class="description">' . esc_html__( 'Copy it first', 'openplug-forms' ) . '</span>';
		$rows .= '</li>';
	}
	if ( '' === $rows ) {
		return;
	}
	settings()->open_panel( __( 'Put them on the pages', 'openplug-forms' ), esc_html__( 'In place of the old forms, on every page that shows them. The copies are published. If something is wrong, take it back from the message or from the history.', 'openplug-forms' ), false, 'pages' );
	open_action( 'swap' );
	echo '<ul class="openplug-body openplug-records">' . $rows . '</ul><div class="openplug-body"><p>' . esc_html__( 'Forms inside widgets, templates of the theme, or pages made with a page builder have to be changed by hand.', 'openplug-forms' ) . '</p><p><button type="submit" class="button button-primary">' . esc_html__( 'Put them in place', 'openplug-forms' ) . '</button></p></div></form>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
	settings()->close_panel();
}

/**
 * Puts the chosen forms in place.
 */
function handle_swap() {
	check_admin_referer( 'openplug_forms_swap' );
	if ( ! current_user_can( MAKERS ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-forms' ), '', array( 'response' => 403 ) );
	}
	$sources = isset( $_POST['sources'] ) && is_array( $_POST['sources'] ) ? array_map( 'sanitize_text_field', array_filter( wp_unslash( $_POST['sources'] ), 'is_string' ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Cleaned here.
	$done    = swap_forms( $sources );
	if ( ! $done['pages'] ) {
		settings()->finish( 'forms', esc_html__( 'No page was changed. Choose at least one form that was copied.', 'openplug-forms' ), 'warning', array( 'import' => 1 ) );
	}
	/* translators: %s: number of pages. */
	$text = sprintf( _n( '%s page has the new forms.', '%s pages have the new forms.', count( $done['pages'] ), 'openplug-forms' ), number_format_i18n( count( $done['pages'] ) ) );
	if ( $done['left'] ) {
		/* translators: %s: names of pages. */
		$text .= ' ' . sprintf( __( 'These could not be changed: %s.', 'openplug-forms' ), implode( ', ', array_map( 'get_the_title', $done['left'] ) ) );
	}
	settings()->finish( 'forms', esc_html( $text ), $done['left'] ? 'warning' : 'success', array( 'import' => 1 ) );
}
