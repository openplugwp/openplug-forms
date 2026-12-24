<?php
/**
 * Where the forms are on the site, and how one gets to a page.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

add_action( 'save_post', __NAMESPACE__ . '\\forget_places' );
add_action( 'deleted_post', __NAMESPACE__ . '\\forget_places' );
add_action( 'trashed_post', __NAMESPACE__ . '\\forget_places' );
add_action( 'untrashed_post', __NAMESPACE__ . '\\forget_places' );

/**
 * Forgets where the forms are when a page changes. Messages and orders are not pages.
 *
 * @param int $id Post ID.
 */
function forget_places( $id ) {
	$type = (string) get_post_type( $id );
	if ( ENTRY !== $type && ( FORM === $type || is_post_type_viewable( $type ) || 0 === strpos( $type, 'wp_' ) ) ) {
		delete_transient( 'openplug_forms_places' );
	}
}

/**
 * Pages that show each form, with the style they give it.
 *
 * @return array[] Form ID => list of page ID => attributes of the block (none for a shortcode).
 */
function places() {
	global $wpdb;
	$places = get_transient( 'openplug_forms_places' );
	if ( is_array( $places ) ) {
		return $places;
	}
	$places = array();
	// phpcs:disable WordPress.DB
	$posts = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','private','future','pending','draft') AND post_type NOT IN ('revision',%s,%s) AND (post_content LIKE %s OR post_content LIKE %s) ORDER BY post_status = 'publish' DESC, ID LIMIT 300",
			FORM,
			ENTRY,
			'%' . $wpdb->esc_like( '<!-- wp:openplug/form {' ) . '%',
			'%' . $wpdb->esc_like( '[opforms ' ) . '%'
		)
	);
	// phpcs:enable
	foreach ( $posts as $post ) {
		preg_match_all( '~<!-- wp:openplug/form (\{.*?\}) /-->~s', $post->post_content, $blocks );
		foreach ( $blocks[1] as $json ) {
			$attributes = json_decode( $json, true );
			if ( is_array( $attributes ) && ! empty( $attributes['id'] ) ) {
				$places += array( (int) $attributes['id'] => array() );
				$places[ (int) $attributes['id'] ] += array( (int) $post->ID => $attributes );
			}
		}
		preg_match_all( '~\[opforms\s[^\]]*?\bid=["\']?(\d+)~', $post->post_content, $codes );
		foreach ( $codes[1] as $id ) {
			$places += array( (int) $id => array() );
			$places[ (int) $id ] += array( (int) $post->ID => array() );
		}
	}
	set_transient( 'openplug_forms_places', $places, DAY_IN_SECONDS );
	return $places;
}

/**
 * Pages of one form, to read and to open.
 *
 * @param int $id Form ID.
 * @return array[] Each with title and url. When the pages do not say it (a widget, a page builder), the one of the last message.
 */
function pages_of( $id ) {
	$pages = array();
	$all   = places();
	foreach ( array_keys( isset( $all[ $id ] ) ? $all[ $id ] : array() ) as $page ) {
		$post = get_post( $page );
		if ( $post && current_user_can( 'read_post', $page ) ) {
			$draft   = 'publish' === $post->post_status ? '' : ' (' . __( 'not published', 'openplug-forms' ) . ')';
			$pages[] = array(
				'title' => ( '' !== $post->post_title ? $post->post_title : '#' . $page ) . $draft,
				'url'   => is_post_type_viewable( $post->post_type ) ? (string) ( $draft ? get_preview_post_link( $post ) : get_permalink( $post ) ) : '',
			);
		}
	}
	if ( ! $pages ) {
		$last = get_posts( array( 'post_type' => ENTRY, 'post_parent' => $id, 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_openplug_page' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$url  = $last ? (string) get_post_meta( $last[0], '_openplug_page', true ) : '';
		if ( '' !== $url ) {
			$pages[] = array( 'title' => urldecode( (string) wp_make_link_relative( $url ) ), 'url' => $url );
		}
	}
	return $pages;
}

/**
 * The block of a form as it is on the first page that shows it: with its colors.
 *
 * @param int $id Form ID.
 * @return array Attributes.
 */
function look_on_page( $id ) {
	$all  = places();
	$look = array_filter( isset( $all[ $id ] ) ? $all[ $id ] : array() );
	return array_merge( $look ? reset( $look ) : array(), array( 'id' => (int) $id ) );
}

/**
 * Whether the content of a page is kept somewhere else, by a page builder.
 *
 * @param \WP_Post $post Page.
 * @return bool
 */
function is_built( $post ) {
	foreach ( array( '_elementor_edit_mode', '_fl_builder_enabled', '_bricks_page_content_2', 'ct_builder_shortcodes', 'ct_builder_json', '_breakdance_data', 'brizy_post_uid' ) as $key ) {
		if ( get_post_meta( $post->ID, $key, true ) ) {
			return true;
		}
	}
	return 'on' === get_post_meta( $post->ID, '_et_pb_use_builder', true ) || (bool) preg_match( '/\[(vc_row|et_pb_section|fusion_builder_container)\b/', $post->post_content );
}

/**
 * Pages where a form can go, for a menu.
 *
 * @return array ID => title.
 */
function pages_to_choose() {
	$pages = array();
	foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC' ) ) as $page ) {
		// The page of the posts shows only posts.
		if ( current_user_can( 'edit_post', $page->ID ) && (int) get_option( 'page_for_posts' ) !== $page->ID ) {
			$pages[ $page->ID ] = ( '' !== $page->post_title ? $page->post_title : '#' . $page->ID ) . ( 'publish' === $page->post_status ? '' : ' (' . __( 'not published', 'openplug-forms' ) . ')' );
		}
	}
	return $pages;
}

/**
 * Puts a form at the end of a page.
 *
 * @param int $form Form ID.
 * @param int $page Page ID.
 * @return true|\WP_Error
 */
function put_on_page( $form, $page ) {
	$post = get_post( $page );
	if ( ! $post || 'page' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
		return new \WP_Error( 'page', __( 'Choose the page where the form goes.', 'openplug-forms' ) );
	}
	if ( is_built( $post ) ) {
		return new \WP_Error( 'built', __( 'That page is made with a page builder, so the form could not be added to it. Open the page in the builder, add a shortcode and paste the one below.', 'openplug-forms' ) );
	}
	$block  = has_blocks( $post->post_content ) || '' === trim( $post->post_content );
	$piece  = $block ? get_comment_delimited_block_content( 'openplug/form', array( 'id' => (int) $form ), '' ) : '[opforms id="' . (int) $form . '"]';
	return save_content( $post, rtrim( $post->post_content ) . "\n\n" . $piece );
}

/**
 * Saves the content of a page or of a form after a change made by us, with all the rest exactly as it was.
 *
 * For people who may not write any HTML, WordPress cleans the whole page at each save: a map, a video or a script
 * that somebody else put there would disappear. What we add is ours, and what was there does not come from the
 * request, so there is nothing to clean.
 *
 * @param \WP_Post $post    Page or form, as it is.
 * @param string   $content New content.
 * @return true|\WP_Error
 */
function save_content( $post, $content ) {
	$same = function ( $data, $given ) use ( $post, $content ) {
		$id = isset( $given['ID'] ) ? (int) $given['ID'] : 0;
		// Its revision too: it is made while the page is saved.
		if ( $id === (int) $post->ID || ( 'revision' === $data['post_type'] && (int) $data['post_parent'] === (int) $post->ID ) ) {
			$data['post_content'] = wp_slash( $content );
			$data['post_title']   = wp_slash( $post->post_title );
			$data['post_excerpt'] = wp_slash( $post->post_excerpt );
		}
		return $data;
	};
	add_filter( 'wp_insert_post_data', $same, PHP_INT_MAX, 2 );
	$result = wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $content ) ), true );
	remove_filter( 'wp_insert_post_data', $same, PHP_INT_MAX );
	return is_wp_error( $result ) ? $result : true;
}
