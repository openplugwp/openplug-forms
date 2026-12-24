<?php
/**
 * Prints forms and fields.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * State of the form being printed: ID, and the fields already on the page.
 *
 * @param array|null|false $new New state, null to clear it, false to only read it.
 * @return array|null
 */
function current_form( $new = false ) {
	static $state = null;
	if ( false !== $new ) {
		$state = $new;
	}
	return $state;
}

/**
 * A text as a browser reads it once it is printed: "Sales &amp; Marketing" is "Sales & Marketing". WordPress writes the
 * first when the person who saves may not write any HTML, and visitors send the second.
 *
 * @param string $text Text.
 * @return string
 */
function as_read( $text ) {
	return false === strpos( $text, '&' ) ? $text : html_entity_decode( esc_html( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * Label of a field as plain text.
 *
 * @param array  $field Attributes.
 * @param string $name  Name of the field, for one without a label.
 * @return string
 */
function plain_label( array $field, $name = '' ) {
	$label = trim( as_read( wp_strip_all_tags( $field['label'] ) ) );
	return '' === $label ? (string) $name : $label;
}

/**
 * A text as the name of a field.
 *
 * @param string $text Text.
 * @return string
 */
function clean_name( $text ) {
	$name = sanitize_key( remove_accents( str_replace( ' ', '_', wp_strip_all_tags( $text ) ) ) );
	return '' === $name ? 'field' : substr( $name, 0, 40 );
}

/**
 * Name of a field in the request. Printing and receiving go through the fields in the same order, so they agree.
 *
 * @param array    $field Attributes.
 * @param string[] $used  Names already given.
 * @return string
 */
function field_name( array $field, array $used ) {
	$base = clean_name( '' !== $field['name'] ? $field['name'] : $field['label'] );
	$name = $base;
	for ( $i = 2; in_array( $name, $used, true ); $i++ ) {
		$name = $base . '_' . $i;
	}
	return $name;
}

/**
 * Attributes of a field, complete.
 *
 * @param array $attributes Attributes that differ from the default.
 * @return array
 */
function field_attributes( array $attributes ) {
	$field = array();
	$block = \WP_Block_Type_Registry::get_instance()->get_registered( 'openplug/form-field' );
	// As WordPress does when it prints the page: what is not of the right kind does not count.
	$attributes = $block->prepare_attributes_for_render( $attributes );
	foreach ( $block->attributes as $key => $attribute ) {
		if ( array_key_exists( 'default', $attribute ) ) {
			$field[ $key ] = isset( $attributes[ $key ] ) ? $attributes[ $key ] : $attribute['default'];
		}
	}
	$field['type'] = isset( field_types()[ $field['type'] ] ) ? $field['type'] : 'text';
	// The rule may hold the name as it was written, with spaces and capitals.
	$field['showIf'] = '' === $field['showIf'] ? '' : clean_name( $field['showIf'] );
	$field['value']  = as_read( $field['value'] );
	return $field;
}

/**
 * Fields of a form, by name.
 *
 * @param int  $id    Form ID.
 * @param bool $steps Whether the marks of a new step are there too, as step:1, step:2 and so on.
 * @return array[]
 */
function form_fields( $id, $steps = false ) {
	$fields = array();
	$inside = array();
	$marks  = 0;
	$walk   = function ( $blocks ) use ( &$walk, &$fields, &$inside, &$marks, $steps ) {
		foreach ( $blocks as $block ) {
			if ( isset( $block['attrs']['metadata']['blockVisibility'] ) && false === $block['attrs']['metadata']['blockVisibility'] ) {
				continue; // Hidden in the editor: it is not on the page.
			}
			if ( 'openplug/form-field' === $block['blockName'] ) {
				$field = field_attributes( $block['attrs'] );
				if ( 'step' === $field['type'] ) {
					if ( $steps ) {
						$fields[ 'step:' . ( ++$marks ) ] = $field;
					}
					continue;
				}
				$fields[ field_name( $field, array_map( 'strval', array_keys( $fields ) ) ) ] = $field;
			}
			$walk( $block['innerBlocks'] );
			// Synced patterns are kept elsewhere, and may hold fields too.
			$shared = 'core/block' === $block['blockName'] && ! empty( $block['attrs']['ref'] ) ? get_post( (int) $block['attrs']['ref'] ) : null;
			if ( $shared && 'wp_block' === $shared->post_type && 'publish' === $shared->post_status && '' === $shared->post_password && ! isset( $inside[ $shared->ID ] ) ) {
				$inside[ $shared->ID ] = true;
				$walk( parse_blocks( $shared->post_content ) );
				unset( $inside[ $shared->ID ] );
			}
		}
	};
	$shown = previewing();
	$walk( parse_blocks( $shown && (int) $shown->ID === (int) $id ? $shown->post_content : (string) get_post_field( 'post_content', $id, 'raw' ) ) );
	return $fields;
}

/**
 * What tells a form from the same form before it was changed. Pages kept by a cache may still show the old one.
 *
 * @param array[] $fields Fields, by name.
 * @return string
 */
function form_version( array $fields ) {
	$text = '';
	foreach ( $fields as $name => $field ) {
		$prices = in_array( $field['type'], CHOICES, true ) ? option_prices( $field ) : array();
		$text  .= $name . '|' . $field['type'] . '|' . implode( '|', field_options( $field ) ) . ( $prices ? '|' . wp_json_encode( $prices ) : '' ) . ( '' === $field['price'] ? '' : '|' . $field['price'] ) . "\n";
	}
	return substr( md5( $text ), 0, 12 );
}

/**
 * Choices of a menu or a list.
 *
 * @param array $field Attributes.
 * @return string[]
 */
function field_options( array $field ) {
	$options = array_map(
		function ( $line ) {
			return trim( as_read( trim( $line ) ) );
		},
		explode( "\n", $field['options'] )
	);
	return array_values( array_unique( array_filter( $options, 'strlen' ) ) );
}

/**
 * Block that shows a form.
 *
 * @param array $attributes Attributes.
 * @return string
 */
function render_block( $attributes ) {
	$html = render_form( (int) $attributes['id'], form_look( $attributes ) );
	return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
}

/**
 * Prints a form.
 *
 * @param int   $id   Form ID.
 * @param array $look Inline styles from form_look().
 * @return string
 */
function render_form( $id, array $look = array() ) {
	$look += array( 'form' => '', 'row' => '', 'button' => '' );
	$shown = previewing();
	$post  = $shown && (int) $shown->ID === (int) $id ? $shown : ( $id ? get_post( $id ) : null );
	$shown = $shown && $shown === $post;
	if ( ! $post || FORM !== $post->post_type || 'publish' !== $post->post_status || current_form() ) {
		return '';
	}
	// The same form may be twice on a page, and an ID only once.
	static $copies = array();
	$copy          = isset( $copies[ $id ] ) ? $copies[ $id ] + 1 : 1;
	$copies[ $id ] = $copy;
	$anchor        = 'opform-' . $id . ( $copy > 1 ? '_' . $copy : '' );
	$given         = given_back( $id );
	current_form( array( 'id' => $id, 'anchor' => $anchor, 'fields' => array(), 'submit' => false, 'look' => $look, 'given' => $given ) );
	$inside = do_blocks( content_in_language( $post->post_content, $id ) );
	if ( ! current_form()['submit'] ) {
		$inside .= render_submit( array( 'text' => '' ) );
	}
	$version  = form_version( current_form()['fields'] );
	$currency = form_currency( current_form()['fields'] );
	current_form( null );
	wp_enqueue_script( 'openplug-forms' );

	$status = '';
	$state  = '';
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Result of a form sent without JavaScript.
	if ( isset( $_GET['opform'], $_GET['opform_sent'] ) && absint( $_GET['opform'] ) === $id ) {
		$state  = '1' === $_GET['opform_sent'] ? 'ok' : 'error';
		$status = 'ok' === $state ? success_message( $id, isset( $_GET['opform_rule'] ) ? absint( $_GET['opform_rule'] ) : null ) : __( 'The form was not sent. Check the fields and try again.', 'openplug-forms' );
		if ( 'error' === $state && $given ) {
			$status = $given['message'];
		} elseif ( 'error' === $state && isset( $_GET['opform_why'] ) && '' !== refusal( absint( $_GET['opform_why'] ) ) ) {
			$status = refusal( absint( $_GET['opform_why'] ) );
		}
	}
	// phpcs:enable
	$label  = $post->post_title ? ' aria-label="' . esc_attr( $post->post_title ) . '"' : '';
	$label .= form_flow( $id, $inside ) . ( '' === $currency ? '' : ' data-currency="' . esc_attr( $currency ) . '"' );
	return '<form class="openplug-form" id="' . esc_attr( $anchor ) . '"' . style_attribute( $look['form'] ) . ' method="post" enctype="multipart/form-data" action="' . ( $shown ? '#' : esc_url( add_query_arg( 'form', $id, rest_url( 'openplug-forms/v1/submit' ) ) ) ) . '" data-lost="' . esc_attr__( 'Your message did not leave. It is still here: check your connection and try again.', 'openplug-forms' ) . '"' . $label . '>'
		. $inside
		// A field people don't see: only programs fill it in.
		. '<p class="openplug-form__trap" aria-hidden="true"><label>' . esc_html__( 'Leave this empty', 'openplug-forms' ) . ' <input type="text" name="contact_me_by_fax" value="" tabindex="-1" autocomplete="off"></label></p>'
		. '<input type="hidden" name="form" value="' . (int) $id . '"><input type="hidden" name="seconds" value="">'
		. '<input type="hidden" name="opform_version" value="' . esc_attr( $version ) . '"><input type="hidden" name="opform_locale" value="' . esc_attr( determine_locale() ) . '">'
		. ( '' === visitor_language() ? '' : '<input type="hidden" name="opform_language" value="' . esc_attr( visitor_language() ) . '">' )
		. ( is_singular() ? '<input type="hidden" name="opform_page" value="' . esc_url( get_permalink( get_queried_object_id() ) ) . '">' : '' )
		. ( $copy > 1 ? '<input type="hidden" name="opform_copy" value="' . (int) $copy . '">' : '' )
		. '<div class="openplug-form__status" id="' . esc_attr( $anchor ) . '_status" role="status" tabindex="-1"' . ( $state ? ' data-state="' . esc_attr( $state ) . '"' : '' ) . '>' . nl2br( esc_html( $status ) ) . '</div></form>';
}

/**
 * Prints one field.
 *
 * @param array $attributes Attributes.
 * @return string
 */
function render_field( $attributes ) {
	$form = current_form();
	if ( ! $form ) {
		return '';
	}
	$field = field_attributes( $attributes );
	$type  = $field['type'];
	if ( 'step' === $type ) {
		// Without the script it is a title among the fields, which are all there.
		return '<div class="openplug-form__step" role="heading" aria-level="3">' . esc_html( plain_label( field_in_language( $field, $form['id'] ) ) ) . '</div>';
	}
	$name = field_name( $field, array_map( 'strval', array_keys( $form['fields'] ) ) );

	$form['fields'][ $name ] = $field;
	current_form( $form );
	$field = field_in_language( $field, $form['id'] ); // Only what is read: what is sent stays as it is in the form.

	$input = 'fields[' . $name . ']';
	$id    = $form['anchor'] . '-' . $name;
	$text  = wp_kses( $field['label'], array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ), 'strong' => array(), 'em' => array() ) );
	// Of several choices none is required by itself, so there the star is read aloud too.
	$mark  = $field['required'] ? ' <span class="openplug-form__required"' . ( 'checkboxes' === $type ? '' : ' aria-hidden="true"' ) . '>*</span>' : '';
	// After a mistake, without JavaScript: what was wrong, and what was typed.
	$wrong  = isset( $form['given']['errors'][ $name ] ) ? $form['given']['errors'][ $name ] : '';
	$chosen = array( $field['value'] );
	$typed  = isset( $form['given']['values'][ $name ] ) ? (array) $form['given']['values'][ $name ] : array();
	if ( isset( $form['given']['values'] ) && ! in_array( $type, array( 'hidden', 'total' ), true ) ) {
		$chosen         = isset( $form['given']['values'][ $name ] ) ? (array) $form['given']['values'][ $name ] : array();
		$field['value'] = $chosen ? (string) reset( $chosen ) : '';
	}
	$error = '<span class="openplug-form__error" id="' . esc_attr( $id ) . '-error">' . esc_html( $wrong ) . '</span>';
	$help  = '' !== $field['help'] ? '<span class="openplug-form__help" id="' . esc_attr( $id ) . '-help">' . esc_html( $field['help'] ) . '</span>' : '';
	$about = ' aria-describedby="' . esc_attr( trim( ( $help ? $id . '-help ' : '' ) . $id . '-error' ) ) . '"';
	$bad   = '' !== $wrong ? ' aria-invalid="true"' : '';
	$need  = $field['required'] ? ' required' : '';
	$when  = '';
	if ( '' !== $field['showIf'] && 'hidden' !== $type ) {
		// "required" comes and goes with the field: the script takes care of it.
		$when = ' data-if="' . esc_attr( $field['showIf'] ) . '" data-is="' . esc_attr( wp_json_encode( wanted_answers( $field ) ) ) . '"' . ( $need ? ' data-required' : '' );
		$need = '';
	}
	$open  = '<div class="openplug-form__field' . ( $field['half'] ? ' is-half' : '' ) . '" data-field="' . esc_attr( $name ) . '"' . $when . '>';

	if ( 'hidden' === $type ) {
		return '<input type="hidden" name="' . esc_attr( $input ) . '" value="' . esc_attr( $field['value'] ) . '">';
	}
	if ( 'total' === $type ) {
		// Only shown: what is owed is worked out again when the form arrives.
		$start = (float) amount( $field['price'] );
		return '<div class="openplug-form__field openplug-form__total' . ( $field['half'] ? ' is-half' : '' ) . '" data-field="' . esc_attr( $name ) . '"' . $when . '><span class="openplug-form__sum">' . $text . '</span> <output data-openplug-total="' . esc_attr( (string) $start ) . '" aria-live="polite">' . esc_html( money( $start, $field['currency'] ) ) . '</output>' . $help . $error . '</div>';
	}
	$money = form_money( $form['id'] );
	$price = in_array( $type, PRICED, true ) ? amount( $field['price'] ) : null;
	$cost  = null === $price || in_array( $type, CHOICES, true ) ? '' : ' data-price="' . esc_attr( (string) $price ) . '"';
	if ( '' !== $cost && '' !== $money ) {
		/* translators: %s: price of one, such as 12.00 €. */
		$text .= ' <span class="openplug-form__price">' . esc_html( 'number' === $type ? sprintf( __( '%s each', 'openplug-forms' ), money( $price, $money ) ) : money( $price, $money ) ) . '</span>';
	}
	$prices = in_array( $type, CHOICES, true ) ? option_prices( $field ) : array();
	$tag    = function ( $option ) use ( $prices, $money ) {
		return isset( $prices[ $option ] ) ? array( ' data-price="' . esc_attr( (string) $prices[ $option ] ) . '"', '' === $money ? '' : money( $prices[ $option ], $money ) ) : array( '', '' );
	};
	if ( 'checkbox' === $type ) {
		return $open . '<label class="openplug-form__choice"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '" value="1"' . checked( isset( $form['given']['values'] ) && '1' === $field['value'], true, false ) . $cost . $need . $about . $bad . '> <span>' . $text . $mark . '</span></label>' . $help . $error . '</div>';
	}
	if ( 'stars' === $type ) {
		$html = $open . '<fieldset' . $about . '><legend>' . $text . $mark . '</legend><div class="openplug-form__stars">';
		$most = star_count( $field );
		for ( $star = 1; $star <= $most; $star++ ) {
			/* translators: 1: number of stars, 2: how many there are. */
			$html .= '<label><input type="radio" name="' . esc_attr( $input ) . '" value="' . $star . '"' . checked( in_array( (string) $star, $chosen, true ), true, false ) . $need . $bad . '><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.500l2.900 6.200 6.600.800-4.900 4.600 1.300 6.700L12 17.500l-5.900 3.300 1.300-6.700L2.500 9.500l6.600-.800z"/></svg><span class="openplug-form__said">' . esc_html( sprintf( __( '%1$s of %2$s', 'openplug-forms' ), number_format_i18n( $star ), number_format_i18n( $most ) ) ) . '</span></label>';
		}
		return $html . '</div></fieldset>' . $help . $error . '</div>';
	}
	if ( 'address' === $type ) {
		return $open . '<fieldset' . $about . '><legend>' . $text . $mark . '</legend>' . render_special( $field, $input, $id, $bad, $typed, '' !== $need ) . '</fieldset>' . $help . $error . '</div>';
	}
	if ( 'signature' === $type ) {
		// Either way of signing is enough, so the script and the server see to it that there is one.
		return str_replace( '<div class="openplug-form__field', '<div' . ( $field['required'] ? ' data-need="' . esc_attr__( 'Draw your signature, or type your name.', 'openplug-forms' ) . '"' : '' ) . ' class="openplug-form__field', $open ) . '<label for="' . esc_attr( $id ) . '">' . $text . $mark . '</label>' . render_special( $field, $input, $id, $about . $bad, $typed, false ) . $help . $error . '</div>';
	}
	if ( 'radio' === $type || 'checkboxes' === $type ) {
		if ( 'checkboxes' === $type && $field['required'] ) {
			$open = str_replace( '<div class="openplug-form__field', '<div data-need="' . esc_attr__( 'Choose at least one.', 'openplug-forms' ) . '" class="openplug-form__field', $open );
		}
		$html = $open . '<fieldset' . $about . '><legend>' . $text . $mark . '</legend>';
		foreach ( field_options( $field ) as $option ) {
			list( $data, $amount ) = $tag( $option );
			$html .= '<label class="openplug-form__choice"><input type="' . ( 'radio' === $type ? 'radio' : 'checkbox' ) . '" name="' . esc_attr( 'radio' === $type ? $input : $input . '[]' ) . '" value="' . esc_attr( $option ) . '"' . checked( in_array( $option, $chosen, true ), true, false ) . ( 'radio' === $type ? $need : '' ) . $data . $bad . '> <span>' . esc_html( in_language( $option, $form['id'] ) ) . ( '' === $amount ? '' : ' <span class="openplug-form__price">' . esc_html( $amount ) . '</span>' ) . '</span></label>';
		}
		return $html . '</fieldset>' . $help . $error . '</div>';
	}

	$many   = 'file' === $type ? file_count( $field ) : 1;
	$common = ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $many > 1 ? $input . '[]' : $input ) . '"' . $cost . $need . $about . $bad;
	$html   = $open . '<label for="' . esc_attr( $id ) . '">' . $text . $mark . '</label>';
	if ( 'select' === $type ) {
		$html .= '<select' . $common . '><option value="">' . esc_html( '' !== $field['placeholder'] ? $field['placeholder'] : __( 'Choose', 'openplug-forms' ) ) . '</option>';
		foreach ( field_options( $field ) as $option ) {
			list( $data, $amount ) = $tag( $option );
			$html .= '<option value="' . esc_attr( $option ) . '"' . $data . selected( $option, $field['value'], false ) . '>' . esc_html( in_language( $option, $form['id'] ) . ( '' === $amount ? '' : ' (' . $amount . ')' ) ) . '</option>';
		}
		$html .= '</select>';
	} elseif ( 'textarea' === $type ) {
		$html .= '<textarea rows="6" placeholder="' . esc_attr( $field['placeholder'] ) . '"' . $common . '>' . esc_textarea( $field['value'] ) . '</textarea>';
	} elseif ( 'file' === $type ) {
		$html .= '<input type="file" accept="' . esc_attr( '.' . implode( ',.', explode( '|', implode( '|', array_keys( file_types() ) ) ) ) ) . '" data-size="' . (int) file_limit() . '" data-large="' . esc_attr( too_large() ) . '" data-remove="' . esc_attr__( 'Remove', 'openplug-forms' ) . '"' . ( $many > 1 ? ' multiple data-most="' . $many . '" data-many="' . esc_attr( too_many( $many ) ) . '"' : '' ) . $common . '>';
		/* translators: 1: number of files, 2: size of each, such as 5 MB. */
		$html .= $many > 1 ? '<span class="openplug-form__help">' . esc_html( sprintf( __( 'Up to %1$s files, %2$s each.', 'openplug-forms' ), number_format_i18n( $many ), size_format( file_limit() ) ) ) . '</span>' : '';
	} else {
		$complete = array( 'email' => 'email', 'tel' => 'tel', 'url' => 'url', 'text' => $field['autocomplete'] );
		$range    = '';
		foreach ( in_array( $type, array( 'number', 'date', 'time' ), true ) ? array( 'min', 'max' ) : array() as $side ) {
			$range .= '' !== $field[ $side ] ? ' ' . $side . '="' . esc_attr( $field[ $side ] ) . '"' : '';
		}
		$range .= 'number' === $type ? ' step="any"' : '';
		$html  .= '<input type="' . esc_attr( $type ) . '" value="' . esc_attr( $field['value'] ) . '" placeholder="' . esc_attr( $field['placeholder'] ) . '"' . ( empty( $complete[ $type ] ) ? '' : ' autocomplete="' . esc_attr( $complete[ $type ] ) . '"' ) . $range . $common . '>';
	}
	return $html . $help . $error . '</div>';
}

/**
 * Currency of the form being printed, also before its total is reached.
 *
 * @param int $id Form ID.
 * @return string Empty without a total.
 */
function form_money( $id ) {
	static $known = array();
	if ( previewing() || ! isset( $known[ $id ] ) ) {
		$known[ $id ] = form_currency( form_fields( $id ) );
	}
	return $known[ $id ];
}

/**
 * How visitors go through a form, for the script: step by step, one question at a time, with a draft.
 *
 * @param int    $id   Form ID.
 * @param string $html Fields already printed.
 * @return string Attributes.
 */
function form_flow( $id, $html ) {
	$settings = previewing() && null !== previewing_settings() ? previewing_settings() : form_settings( $id );
	$flow     = $settings['one'] ? 'one' : ( false !== strpos( $html, 'openplug-form__step"' ) ? 'steps' : '' );
	$more     = $settings['draft'] && ! previewing() ? ' data-draft="' . (int) $id . '" data-kept="' . esc_attr__( 'What you had written is still here. It never left this browser.', 'openplug-forms' ) . '" data-forget="' . esc_attr__( 'Start again', 'openplug-forms' ) . '"' : '';
	if ( '' === $flow ) {
		return $more;
	}
	$words = array(
		'back' => __( 'Back', 'openplug-forms' ),
		'next' => __( 'Next', 'openplug-forms' ),
		/* translators: 1: number of this step, 2: number of steps. */
		'step' => 'one' === $flow ? __( 'Question %1$s of %2$s', 'openplug-forms' ) : __( 'Step %1$s of %2$s', 'openplug-forms' ),
	);
	return $more . ' data-flow="' . $flow . '" data-words="' . esc_attr( wp_json_encode( $words ) ) . '"';
}

/**
 * Settings of the form on the screen of the editor, which may not be saved yet.
 *
 * @param array|null $new Settings, or null to only read them.
 * @return array|null
 */
function previewing_settings( $new = null ) {
	static $settings = null;
	$settings = null === $new ? $settings : $new;
	return $settings;
}

/**
 * Prints the button.
 *
 * @param array $attributes Attributes.
 * @return string
 */
function render_submit( $attributes ) {
	$form = current_form();
	if ( ! $form ) {
		return '';
	}
	$form['submit'] = true;
	current_form( $form );
	$text = '' !== $attributes['text'] ? in_language( wp_strip_all_tags( $attributes['text'] ), $form['id'] ) : __( 'Send', 'openplug-forms' );
	return '<div class="openplug-form__submit wp-block-button"' . style_attribute( $form['look']['row'] ) . '><button type="submit" class="wp-block-button__link wp-element-button"' . style_attribute( $form['look']['button'] ) . '>' . esc_html( $text ) . '</button></div>';
}

/**
 * Style attribute, or nothing.
 *
 * @param string $css Declarations.
 * @return string
 */
function style_attribute( $css ) {
	return '' === $css ? '' : ' style="' . esc_attr( $css ) . '"';
}
