<?php
/**
 * One form in every language of the site: only what visitors read changes.
 *
 * The names of the fields and what is sent stay those of the form, whatever the page: so rules, conditions and prices work
 * the same, and who reads the messages finds the answers in their own language. The texts are written where the plugin for
 * the languages of the site keeps those of the others: see the filter openplug_texts.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/** Texts of a form in the other languages: code => print of the original => translation. */
const TONGUES = '_openplug_form_texts';

/**
 * Language of who is reading.
 *
 * @param mixed $sent The one a form was sent from, when it arrives. What is not a language of the site does not count.
 * @return string Code, or empty in the main language and on a site with one.
 */
function visitor_language( $sent = null ) {
	static $kept = null;
	if ( null !== $sent ) {
		$kept = is_string( $sent ) ? $sent : '';
	}
	$all  = languages();
	$code = null === $kept ? current_language() : $kept;
	return isset( $all[ $code ] ) && (string) array_key_first( $all ) !== (string) $code ? (string) $code : '';
}

/**
 * What a text is known by: a text that changes asks for a new translation.
 *
 * @param string $text Text.
 * @return string
 */
function text_print( $text ) {
	return substr( md5( trim( str_replace( "\r\n", "\n", (string) $text ) ) ), 0, 12 );
}

/**
 * A text of a form as this visitor reads it.
 *
 * @param string $text Text, as written in the form.
 * @param int    $id   Form ID.
 * @return string The same one when there is no translation.
 */
function in_language( $text, $id ) {
	$code = '' === trim( (string) $text ) || previewing() ? '' : visitor_language();
	if ( '' === $code ) {
		return $text;
	}
	$all   = get_post_meta( $id, TONGUES, true );
	$print = text_print( $text );
	return is_array( $all ) && isset( $all[ $code ][ $print ] ) && '' !== $all[ $code ][ $print ] ? $all[ $code ][ $print ] : $text;
}

/**
 * A field with its label, example and help in the language of the visitor. Its choices keep the value they have.
 *
 * @param array $field Field.
 * @param int   $id    Form ID.
 * @return array
 */
function field_in_language( array $field, $id ) {
	foreach ( array( 'label', 'placeholder', 'help' ) as $part ) {
		$field[ $part ] = in_language( $field[ $part ], $id );
	}
	return $field;
}

/**
 * Texts and titles between the fields.
 *
 * @param string $content Content of the form.
 * @return string[] HTML inside each.
 */
function words_between( $content ) {
	$found = array();
	$walk  = static function ( array $blocks ) use ( &$walk, &$found ) {
		foreach ( $blocks as $block ) {
			if ( in_array( $block['blockName'], array( 'core/paragraph', 'core/heading', 'core/list-item' ), true ) && ! $block['innerBlocks'] && preg_match( '~^\s*<(\w+)[^>]*>(.*)</\1>\s*$~s', $block['innerHTML'], $match ) && '' !== trim( wp_strip_all_tags( $match[2] ) ) ) {
				$found[] = $match[2];
			}
			$walk( $block['innerBlocks'] );
		}
	};
	$walk( parse_blocks( $content ) );
	return $found;
}

/**
 * The content of a form, with the texts between the fields in the language of the visitor.
 *
 * @param string $content Content.
 * @param int    $id      Form ID.
 * @return string
 */
function content_in_language( $content, $id ) {
	if ( '' === visitor_language() || ! get_post_meta( $id, TONGUES, true ) ) {
		return $content;
	}
	$new = array();
	foreach ( words_between( $content ) as $html ) {
		$own = in_language( $html, $id );
		if ( $own !== $html ) {
			$new[ '>' . $html . '</' ] = '>' . $own . '</';
		}
	}
	return $new ? strtr( $content, $new ) : $content;
}

/**
 * The page to open after a form, in the language of the visitor.
 *
 * @param string $url Address.
 * @return string
 */
function page_in_language( $url ) {
	$code = '' === $url ? '' : visitor_language();
	$page = '' === $code ? 0 : url_to_postid( $url );
	$all  = $page ? translations_of( $page ) : array();
	$own  = isset( $all[ $code ] ) && 'publish' === get_post_status( $all[ $code ] ) ? get_permalink( $all[ $code ] ) : '';
	return $own ? $own : $url;
}

/**
 * What was received, for the answer to the visitor: labels and choices as they have read them.
 *
 * @param array[]  $rows Fields.
 * @param \WP_Post $form Form.
 * @return array[]
 */
function rows_in_language( array $rows, $form ) {
	if ( '' === visitor_language() ) {
		return $rows;
	}
	$fields = form_fields( $form->ID );
	foreach ( $rows as $name => $row ) {
		if ( ! isset( $fields[ $name ] ) ) {
			continue;
		}
		$rows[ $name ]['label'] = plain_label( field_in_language( $fields[ $name ], $form->ID ), $name );
		if ( in_array( $row['type'], CHOICES, true ) ) {
			$say = static function ( $value ) use ( $form ) {
				return in_language( $value, $form->ID );
			};
			$rows[ $name ]['value'] = is_array( $row['value'] ) ? array_map( $say, $row['value'] ) : $say( $row['value'] );
		} elseif ( 'checkbox' === $row['type'] && isset( $row['ticked'] ) ) {
			$rows[ $name ]['value'] = $row['ticked'] ? __( 'Yes', 'openplug-forms' ) : __( 'No', 'openplug-forms' );
		}
	}
	return $rows;
}

/**
 * Every text of a form that visitors read.
 *
 * @param \WP_Post $form Form.
 * @return array[] Print => what it is, and the text.
 */
function texts_of_form( $form ) {
	$found = array();
	$add   = static function ( $label, $text ) use ( &$found ) {
		$text = trim( (string) $text );
		if ( preg_match( '~\pL~u', wp_strip_all_tags( $text ) ) ) {
			$found += array( text_print( $text ) => array( $label, $text ) );
		}
	};
	foreach ( form_fields( $form->ID, true ) as $name => $field ) {
		if ( 'hidden' === $field['type'] ) {
			continue;
		}
		$called = plain_label( $field, $name );
		$add( __( 'Label', 'openplug-forms' ), $field['label'] );
		/* translators: %s: label of a field. */
		$add( sprintf( __( 'Example in “%s”', 'openplug-forms' ), $called ), $field['placeholder'] );
		/* translators: %s: label of a field. */
		$add( sprintf( __( 'Help of “%s”', 'openplug-forms' ), $called ), $field['help'] );
		foreach ( in_array( $field['type'], CHOICES, true ) ? field_options( $field ) : array() as $option ) {
			/* translators: %s: label of a field. */
			$add( sprintf( __( 'Choice of “%s”', 'openplug-forms' ), $called ), $option );
		}
	}
	foreach ( words_between( $form->post_content ) as $html ) {
		$add( __( 'Text among the fields', 'openplug-forms' ), $html );
	}
	if ( preg_match_all( '~<!-- wp:openplug/form-submit (\{.*?\}) /?-->~s', $form->post_content, $buttons ) ) {
		foreach ( $buttons[1] as $json ) {
			$button = json_decode( $json, true );
			$add( __( 'Send button', 'openplug-forms' ), isset( $button['text'] ) && is_string( $button['text'] ) ? wp_strip_all_tags( $button['text'] ) : '' );
		}
	}
	$settings = form_settings( $form->ID );
	$add( __( 'Message after sending', 'openplug-forms' ), $settings['success'] );
	foreach ( clean_rules( $settings['rules'] ) as $rule ) {
		$add( __( 'Message after sending, by the answers', 'openplug-forms' ), $rule['success'] );
	}
	if ( $settings['reply'] ) {
		$add( __( 'Subject of the automatic answer', 'openplug-forms' ), $settings['reply_subject'] );
		$add( __( 'Automatic answer', 'openplug-forms' ), $settings['reply_message'] );
	}
	return $found;
}

/**
 * Saves the texts of some forms in a language.
 *
 * @param array  $sent "Form ID:print" => translation. Empty: visitors read the original.
 * @param string $code Language.
 * @return true|\WP_Error
 */
function save_tongues( array $sent, $code ) {
	$all = languages();
	if ( ! isset( $all[ $code ] ) || (string) array_key_first( $all ) === (string) $code ) {
		return new \WP_Error( 'openplug_language', __( 'This language is not on the site. Nothing was saved.', 'openplug-forms' ) );
	}
	$forms = array();
	foreach ( $sent as $key => $text ) {
		if ( preg_match( '~^(\d+):([0-9a-f]{12})$~', (string) $key, $match ) && is_string( $text ) ) {
			$forms[ (int) $match[1] ][ $match[2] ] = trim( wp_kses_post( wp_check_invalid_utf8( str_replace( "\r\n", "\n", $text ) ) ) );
		}
	}
	foreach ( $forms as $id => $texts ) {
		if ( FORM !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'openplug_not_allowed', __( 'You may not change this form. Its texts were not saved.', 'openplug-forms' ) );
		}
		$kept          = get_post_meta( $id, TONGUES, true );
		$kept          = is_array( $kept ) ? $kept : array();
		$kept[ $code ] = array_filter( $texts + ( isset( $kept[ $code ] ) ? $kept[ $code ] : array() ), 'strlen' ); // Not array_merge(): a print can be all digits.
		$kept          = array_filter( $kept );
		$kept ? update_post_meta( $id, TONGUES, wp_slash( $kept ) ) : delete_post_meta( $id, TONGUES );
		clean_post_cache( $id );
	}
	return true;
}

add_filter(
	'openplug_texts',
	static function ( $all, $code ) {
		$texts = array();
		$forms = current_user_can( 'edit_pages' ) ? get_posts(
			array(
				'post_type'        => FORM,
				'post_status'      => 'publish',
				'numberposts'      => 200,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		) : array();
		foreach ( $forms as $form ) {
			if ( ! current_user_can( 'edit_post', $form->ID ) ) {
				continue;
			}
			$kept = get_post_meta( $form->ID, TONGUES, true );
			foreach ( texts_of_form( $form ) as $print => $text ) {
				$texts[ $form->ID . ':' . $print ] = array(
					'label'       => ( '' === $form->post_title ? '#' . $form->ID : $form->post_title ) . ': ' . $text[0],
					'text'        => $text[1],
					'translation' => is_array( $kept ) && isset( $kept[ $code ][ $print ] ) ? $kept[ $code ][ $print ] : '',
					'standard'    => false,
				);
			}
		}
		if ( $texts ) {
			$all['openplug-forms'] = array(
				'name'       => __( 'Forms', 'openplug-forms' ),
				'url'        => admin_url( 'admin.php?page=openplug-forms' ),
				'capability' => 'edit_pages',
				'texts'      => $texts,
				'save'       => __NAMESPACE__ . '\\save_tongues',
			);
		}
		return $all;
	},
	10,
	2
);
