<?php
/**
 * Registers forms, entries and blocks.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

add_action( 'init', __NAMESPACE__ . '\\register_types' );
add_action( 'init', __NAMESPACE__ . '\\register_blocks' );
add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\\editor_script' );
add_filter( 'use_block_editor_for_post_type', __NAMESPACE__ . '\\use_blocks', PHP_INT_MAX, 2 );
add_filter( 'use_block_editor_for_post', __NAMESPACE__ . '\\use_blocks', PHP_INT_MAX, 2 );
add_filter( 'block_editor_settings_all', __NAMESPACE__ . '\\editor_settings', PHP_INT_MAX, 2 );
add_filter( 'block_categories_all', __NAMESPACE__ . '\\fields_first', 20, 2 );
add_filter( 'allowed_block_types_all', __NAMESPACE__ . '\\blocks_to_add', 20, 2 );

/**
 * A form is made of blocks, also on sites that write their pages without them: in a box of text there would be
 * nothing to change.
 *
 * @param bool            $use  Whether the block editor opens.
 * @param \WP_Post|string $what Post, or its type.
 * @return bool
 */
function use_blocks( $use, $what ) {
	return FORM === ( $what instanceof \WP_Post ? $what->post_type : $what ) ? true : $use;
}

/**
 * Whether the editor being opened is the one of a form.
 *
 * @param \WP_Block_Editor_Context $context Editor.
 * @return bool
 */
function edits_form( $context ) {
	return ! empty( $context->post ) && FORM === $context->post->post_type;
}

/**
 * A person who turned the visual editor off would find only code.
 *
 * @param array                    $settings Settings of the editor.
 * @param \WP_Block_Editor_Context $context  Editor.
 * @return array
 */
function editor_settings( $settings, $context ) {
	return edits_form( $context ) ? array_merge( $settings, array( 'richEditingEnabled' => true ) ) : $settings;
}

/**
 * In a form, the fields come before everything else.
 *
 * @param array[]                  $categories Groups of blocks.
 * @param \WP_Block_Editor_Context $context    Editor.
 * @return array[]
 */
function fields_first( $categories, $context ) {
	return edits_form( $context ) ? array_merge( array( array( 'slug' => 'openplug-forms', 'title' => __( 'Form fields', 'openplug-forms' ), 'icon' => null ) ), $categories ) : $categories;
}

/**
 * Blocks that can be added to a form: the fields and a few to put them in order. Those it has already are there too.
 *
 * @param bool|string[]            $allowed Blocks, or true for all.
 * @param \WP_Block_Editor_Context $context Editor.
 * @return bool|string[]
 */
function blocks_to_add( $allowed, $context ) {
	if ( ! edits_form( $context ) ) {
		return $allowed;
	}
	$useful = array( 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/image', 'core/separator', 'core/spacer', 'core/group', 'core/columns', 'core/column', 'core/block' );
	$walk   = function ( $blocks ) use ( &$walk, &$useful ) {
		foreach ( $blocks as $block ) {
			if ( $block['blockName'] ) {
				$useful[] = $block['blockName'];
			}
			$walk( $block['innerBlocks'] );
		}
	};
	$walk( parse_blocks( $context->post->post_content ) );

	/**
	 * Filters the blocks that can be added to a form, besides its fields.
	 *
	 * @param string[] $useful Names of blocks.
	 */
	$useful = (array) apply_filters( 'openplug_forms_blocks', array_values( array_unique( $useful ) ) );
	// A site may allow fewer, or none: the fields stay, or there would be no form.
	$useful = true === $allowed ? $useful : array_intersect( $useful, (array) $allowed );
	return array_values( array_unique( array_merge( array( 'openplug/form-field', 'openplug/form-submit' ), $useful ) ) );
}

/**
 * Settings of a form and their starting values.
 *
 * @return array
 */
function form_defaults() {
	return array(
		'to'            => '',
		'subject'       => '',
		'reply'         => false,
		'reply_subject' => '',
		'reply_message' => '',
		'success'       => '',
		'redirect'      => '',
		'store'         => true,
		'one'           => false,
		'draft'         => false,
		'webhook'       => '',
		'chat'          => '',
		'shared'        => '',
		'news'          => '',
		'news_list'     => '',
		'news_consent'  => '',
		'rules'         => array(),
	);
}

/**
 * Settings of one form.
 *
 * @param int $id Form ID.
 * @return array
 */
function form_settings( $id ) {
	return array_merge( form_defaults(), (array) get_post_meta( $id, META, true ) );
}

/**
 * Registers the two post types.
 */
function register_types() {
	require_once __DIR__ . '/class-forms-controller.php';
	register_post_type(
		FORM,
		array(
			'labels'                => array(
				'name'               => __( 'Forms', 'openplug-forms' ),
				'singular_name'      => __( 'Form', 'openplug-forms' ),
				'add_new'            => __( 'Add form', 'openplug-forms' ),
				'add_new_item'       => __( 'Add form', 'openplug-forms' ),
				'edit_item'          => __( 'Edit form', 'openplug-forms' ),
				'new_item'           => __( 'New form', 'openplug-forms' ),
				'search_items'       => __( 'Search forms', 'openplug-forms' ),
				'not_found'          => __( 'No forms yet.', 'openplug-forms' ),
				'not_found_in_trash' => __( 'No forms in the Trash.', 'openplug-forms' ),
			),
			'public'                => false,
			'show_ui'               => true,
			'show_in_menu'          => false, // They are listed in our page: see admin.php.
			'show_in_rest'          => true,
			'rest_controller_class' => __NAMESPACE__ . '\\Forms_Controller',
			'capability_type'       => 'page',
			'map_meta_cap'          => true,
			'supports'              => array( 'title', 'editor', 'custom-fields', 'revisions' ),
		)
	);
	register_post_type(
		ENTRY,
		array(
			'labels'              => array(
				'name'          => __( 'Messages', 'openplug-forms' ),
				'singular_name' => __( 'Message', 'openplug-forms' ),
			),
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => false,
			'show_in_rest'        => false,
			'exclude_from_search' => true,
			'capability_type'     => 'page',
			// Entries have no author: the list is for who may open them all.
			'capabilities'        => array( 'create_posts' => 'do_not_allow', 'edit_posts' => 'edit_others_pages' ),
			'map_meta_cap'        => true,
			'supports'            => false,
			'can_export'          => false,
		)
	);

	$properties = array();
	foreach ( form_defaults() as $key => $value ) {
		$properties[ $key ] = array( 'type' => is_bool( $value ) ? 'boolean' : 'string' );
	}
	$text                = array( 'type' => 'string' );
	$properties['rules'] = array(
		'type'  => 'array',
		'items' => array( 'type' => 'object', 'properties' => array( 'field' => $text, 'is' => $text, 'to' => $text, 'success' => $text ) ),
	);
	register_post_meta(
		FORM,
		META,
		array(
			'type'              => 'object',
			'single'            => true,
			'default'           => form_defaults(),
			'show_in_rest'      => array( 'schema' => array( 'type' => 'object', 'properties' => $properties ) ),
			'auth_callback'     => function () {
				return current_user_can( 'edit_pages' );
			},
			'sanitize_callback' => __NAMESPACE__ . '\\clean_form_settings',
		)
	);
}

/**
 * Addresses divided by commas, without what is not one.
 *
 * @param mixed $text Addresses.
 * @return string
 */
function clean_addresses( $text ) {
	$list = array();
	foreach ( preg_split( '/[,;\s]+/', is_scalar( $text ) ? (string) $text : '' ) as $address ) {
		$address = trim( $address, '<>"\'' ); // Copied from a mail program: Name <name@example.com>.
		// sanitize_email() mends what is written wrong, and another address comes out: better none.
		if ( is_email( $address ) && sanitize_email( $address ) === $address ) {
			$list[ strtolower( $address ) ] = $address;
		}
	}
	return implode( ', ', $list );
}

/**
 * Cleans the settings of a form.
 *
 * @param mixed $input Settings.
 * @return array
 */
function clean_form_settings( $input ) {
	$clean = form_defaults();
	foreach ( is_array( $input ) ? $input : array() as $key => $value ) {
		if ( ! array_key_exists( $key, $clean ) ) {
			continue;
		}
		if ( 'rules' === $key ) {
			$clean[ $key ] = clean_rules( $value );
		} elseif ( is_bool( $clean[ $key ] ) ) {
			$clean[ $key ] = (bool) $value;
		} elseif ( ! is_scalar( $value ) ) {
			continue;
		} elseif ( 'to' === $key ) {
			$clean[ $key ] = clean_addresses( $value );
		} elseif ( 'redirect' === $key ) {
			$clean[ $key ] = esc_url_raw( (string) $value );
		} elseif ( 'webhook' === $key || 'chat' === $key ) {
			$clean[ $key ] = clean_target( $value );
		} elseif ( 'news' === $key ) {
			$clean[ $key ] = in_array( $value, array( 'mailchimp', 'brevo' ), true ) ? $value : '';
		} else {
			$clean[ $key ] = in_array( $key, array( 'reply_message', 'success' ), true ) ? sanitize_textarea_field( (string) $value ) : sanitize_text_field( (string) $value );
		}
	}
	return $clean;
}

/**
 * Kinds of field: name and icon.
 *
 * @return array
 */
function field_types() {
	return array(
		'text'       => array( __( 'Text', 'openplug-forms' ), 'editor-textcolor' ),
		'email'      => array( __( 'Email', 'openplug-forms' ), 'email' ),
		'tel'        => array( __( 'Phone', 'openplug-forms' ), 'phone' ),
		'textarea'   => array( __( 'Long text', 'openplug-forms' ), 'editor-paragraph' ),
		'select'     => array( __( 'Menu', 'openplug-forms' ), 'arrow-down-alt2' ),
		'radio'      => array( __( 'One choice', 'openplug-forms' ), 'marker' ),
		'checkboxes' => array( __( 'Several choices', 'openplug-forms' ), 'editor-ul' ),
		'checkbox'   => array( __( 'Consent', 'openplug-forms' ), 'yes' ),
		'number'     => array( __( 'Number', 'openplug-forms' ), 'calculator' ),
		'date'       => array( __( 'Date', 'openplug-forms' ), 'calendar-alt' ),
		'time'       => array( __( 'Time', 'openplug-forms' ), 'clock' ),
		'url'        => array( __( 'Web address', 'openplug-forms' ), 'admin-links' ),
		'file'       => array( __( 'File', 'openplug-forms' ), 'paperclip' ),
		'address'    => array( __( 'Full address', 'openplug-forms' ), 'location' ),
		'stars'      => array( __( 'Stars', 'openplug-forms' ), 'star-filled' ),
		'signature'  => array( __( 'Signature', 'openplug-forms' ), 'edit' ),
		'total'      => array( __( 'Total of the prices', 'openplug-forms' ), 'money-alt' ),
		'step'       => array( __( 'New step', 'openplug-forms' ), 'controls-forward' ),
		'hidden'     => array( __( 'Hidden value', 'openplug-forms' ), 'hidden' ),
	);
}

/**
 * What a new field with choices starts from.
 *
 * @return string[]
 */
function example_choices() {
	return array( __( 'First choice', 'openplug-forms' ), __( 'Second choice', 'openplug-forms' ) );
}

/**
 * Registers the blocks. Titles, attributes and variations reach the editor from here.
 */
function register_blocks() {
	wp_register_style( 'openplug-forms', plugins_url( 'assets/form.css', __DIR__ ), array(), VERSION );
	wp_register_style( 'openplug-forms-editor', plugins_url( 'assets/editor.css', __DIR__ ), array(), VERSION );
	wp_register_script( 'openplug-forms', plugins_url( 'assets/form.js', __DIR__ ), array(), VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );

	$variations = array();
	foreach ( field_types() as $type => $item ) {
		$variations[] = array(
			'name'       => $type,
			'title'      => $item[0],
			'icon'       => $item[1],
			'attributes' => array( 'type' => $type, 'label' => 'step' === $type ? '' : ( 'total' === $type ? __( 'Total', 'openplug-forms' ) : $item[0] ) ) + ( in_array( $type, CHOICES, true ) ? array( 'options' => implode( "\n", example_choices() ) ) : array() ),
			'scope'      => array( 'inserter' ),
			'isActive'   => array( 'type' ),
			// In the list of the blocks it stands for the block itself.
			'isDefault'  => 'text' === $type,
		);
	}
	register_block_type(
		'openplug/form-field',
		array(
			'api_version'     => 3,
			'title'           => __( 'Form field', 'openplug-forms' ),
			'category'        => 'openplug-forms',
			'icon'            => 'feedback',
			'attributes'      => array(
				'type'         => array( 'type' => 'string', 'default' => 'text' ),
				'label'        => array( 'type' => 'string', 'default' => '' ),
				'name'         => array( 'type' => 'string', 'default' => '' ),
				'required'     => array( 'type' => 'boolean', 'default' => false ),
				'placeholder'  => array( 'type' => 'string', 'default' => '' ),
				'help'         => array( 'type' => 'string', 'default' => '' ),
				'options'      => array( 'type' => 'string', 'default' => '' ),
				'value'        => array( 'type' => 'string', 'default' => '' ),
				'min'          => array( 'type' => 'string', 'default' => '' ),
				'max'          => array( 'type' => 'string', 'default' => '' ),
				'half'         => array( 'type' => 'boolean', 'default' => false ),
				'autocomplete' => array( 'type' => 'string', 'default' => '' ),
				// Line by line, as the choices.
				'prices'       => array( 'type' => 'string', 'default' => '' ),
				'price'        => array( 'type' => 'string', 'default' => '' ),
				'currency'     => array( 'type' => 'string', 'default' => 'EUR' ),
				'parts'        => array( 'type' => 'string', 'default' => 'street,postcode,city,province' ),
				'showIf'       => array( 'type' => 'string', 'default' => '' ),
				'showIs'       => array( 'type' => 'string', 'default' => '' ),
			),
			'supports'        => array( 'html' => false, 'reusable' => false ),
			'variations'      => $variations,
			'style_handles'   => array( 'openplug-forms' ),
			'editor_style_handles' => array( 'openplug-forms-editor' ),
			'render_callback' => __NAMESPACE__ . '\\render_field',
		)
	);
	register_block_type(
		'openplug/form-submit',
		array(
			'api_version'     => 3,
			'title'           => __( 'Send button', 'openplug-forms' ),
			'category'        => 'openplug-forms',
			'icon'            => 'button',
			'attributes'      => array( 'text' => array( 'type' => 'string', 'default' => '' ) ),
			'supports'        => array( 'html' => false, 'multiple' => false, 'reusable' => false ),
			'style_handles'   => array( 'openplug-forms' ),
			'render_callback' => __NAMESPACE__ . '\\render_submit',
		)
	);
	register_block_type(
		'openplug/form',
		array(
			'api_version'     => 3,
			'title'           => __( 'OPForms form', 'openplug-forms' ),
			'description'     => __( 'Shows one of your forms.', 'openplug-forms' ),
			'category'        => 'widgets',
			'icon'            => 'feedback',
			'keywords'        => array( 'form', 'contact', 'opforms' ),
			'attributes'      => array( 'id' => array( 'type' => 'number', 'default' => 0 ) ) + look_attributes(),
			'supports'        => array(
				'html'                 => false,
				'align'                => array( 'wide', 'full' ),
				'color'                => array( 'text' => true, 'background' => true, 'gradients' => true, 'link' => true ),
				'typography'           => array( 'fontSize' => true, 'lineHeight' => true, '__experimentalFontFamily' => true ),
				'spacing'              => array( 'margin' => true, 'padding' => true ),
				'__experimentalBorder' => array( 'color' => true, 'radius' => true, 'style' => true, 'width' => true ),
				'shadow'               => true,
			),
			// The second is the button of WordPress, loaded only on pages that have one.
			'style_handles'   => array( 'openplug-forms', 'wp-block-button' ),
			'render_callback' => __NAMESPACE__ . '\\render_block',
		)
	);
	add_shortcode(
		'opforms',
		function ( $attributes ) {
			$attributes = shortcode_atts( array( 'id' => 0 ), $attributes );
			wp_enqueue_style( 'openplug-forms' );
			wp_enqueue_style( 'wp-block-button' );
			return render_form( absint( $attributes['id'] ) );
		}
	);
}

/**
 * Loads the editor script. Fields can be added only inside a form.
 */
function editor_script() {
	$is_form = FORM === get_post_type();
	wp_enqueue_script( 'openplug-forms-editor', plugins_url( 'assets/editor.js', __DIR__ ), array( 'wp-api-fetch', 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-core-data', 'wp-data', 'wp-dom', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-i18n', 'wp-plugins', 'wp-server-side-render' ), VERSION, true );
	wp_add_inline_script(
		'openplug-forms-editor',
		'window.openplugForms = ' . wp_json_encode(
			array(
				'isForm'  => $is_form,
				'admin'   => current_user_can( 'edit_pages' ) ? get_option( 'admin_email' ) : '',
				'newUrl'  => admin_url( 'admin.php?page=openplug-forms&new=1' ),
				'back'    => admin_url( 'admin.php?page=openplug-forms&tab=forms' ),
				'tryUrl'  => $is_form ? preview_url( get_the_ID() ) : '',
				'nonce'   => $is_form ? wp_create_nonce( 'openplug_forms_preview' ) : '',
				'types'   => $is_form ? field_types() : array(),
				'example' => example_choices(),
				'parts'   => $is_form ? array_map( 'current', address_parts() ) : array(),
				// Where a button of our page leads: straight to who gets the messages.
				'news'    => array(
					'mailchimp' => '' !== newsletter_key( 'mailchimp' ),
					'brevo'     => '' !== newsletter_key( 'brevo' ),
					'url'       => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=openplug-forms&tab=settings#openplug-group-3' ) : '',
				),
				'open'    => $is_form && isset( $_GET['opforms_open'] ) ? sanitize_key( $_GET['opforms_open'] ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only opens a panel.
				'editUrl' => admin_url( 'post.php?action=edit&post=' ),
				'pageUrl' => admin_url( 'post-new.php?post_type=page&openplug_form=' ),
			)
		) . ';',
		'before'
	);
	wp_set_script_translations( 'openplug-forms-editor', 'openplug-forms' );
}
