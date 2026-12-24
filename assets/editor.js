( function ( wp, data ) {
	const { createElement: el, Fragment } = wp.element;
	const { registerBlockType } = wp.blocks;
	const { useBlockProps, InspectorControls, RichText } = wp.blockEditor;
	const { PanelBody, TextControl, TextareaControl, ToggleControl, SelectControl, CheckboxControl, RangeControl, ToolbarButton, Button, Placeholder, Spinner, ExternalLink } = wp.components;
	const { __ } = wp.i18n;
	const { useSelect } = wp.data;

	// The look WordPress asks new controls to have.
	const modern = { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true };

	if ( ! data.isForm ) {
		const { BlockControls, PanelColorSettings, ContrastChecker } = wp.blockEditor;
		// Until WordPress 6.5 there was only the version that reads one setting.
		const useSettings = wp.blockEditor.useSettings || ( ( ...paths ) => paths.map( wp.blockEditor.useSetting ) );
		const only = /^\s*\[opforms\s+id=["']?(\d+)["']?\s*\]\s*$/;

		// The controls for fields, labels and button. Values of the theme are kept by name: they follow it when it changes.
		const Look = ( { attributes, setAttributes } ) => {
			const [ custom, theme, standard, sizes, spaces ] = useSettings( 'color.palette.custom', 'color.palette.theme', 'color.palette.default', 'typography.fontSizes', 'spacing.spacingSizes' );
			const colors = [ ...( custom || [] ), ...( theme || [] ), ...( standard || [] ) ];
			const read = ( key ) => {
				const value = attributes[ key ] || '';
				return value.startsWith( 'var:' ) ? colors.find( ( color ) => value === `var:preset|color|${ color.slug }` )?.color : value || undefined;
			};
			const color = ( key, label ) => ( {
				label,
				value: read( key ),
				onChange: ( value ) => {
					const preset = colors.find( ( item ) => item.color === value );
					setAttributes( { [ key ]: preset ? `var:preset|color|${ preset.slug }` : value || '' } );
				},
			} );
			const pixels = ( key, label, max ) => el( RangeControl, { ...modern, label, min: 0, max, allowReset: true, value: attributes[ key ], onChange: ( value ) => setAttributes( { [ key ]: value } ) } );
			const pick = ( key, label, options ) => el( SelectControl, { ...modern, label, value: attributes[ key ], options, onChange: ( value ) => setAttributes( { [ key ]: value } ) } );
			const asTheme = { value: '', label: __( 'As the theme', 'openplug-forms' ) };
			const presets = ( kind, list ) => [ asTheme, ...( list || [] ).map( ( item ) => ( { value: `var:preset|${ kind }|${ item.slug }`, label: item.name || item.slug } ) ) ];
			const panel = ( title, colorSettings, ...children ) => el( PanelColorSettings, { title, colorSettings, initialOpen: false, enableAlpha: true }, el( 'div', { style: { gridColumn: '1 / -1', display: 'grid', gap: '16px' } }, ...children ) );
			return el( InspectorControls, { group: 'styles' },
				panel( __( 'Fields', 'openplug-forms' ),
					[ color( 'fieldText', __( 'Text', 'openplug-forms' ) ), color( 'fieldBackground', __( 'Background', 'openplug-forms' ) ), color( 'fieldBorderColor', __( 'Border', 'openplug-forms' ) ) ],
					el( ContrastChecker, { textColor: read( 'fieldText' ), backgroundColor: read( 'fieldBackground' ) } ),
					pixels( 'fieldBorder', __( 'Border width', 'openplug-forms' ), 10 ),
					pixels( 'fieldRadius', __( 'Corners', 'openplug-forms' ), 50 ),
					pixels( 'fieldPadding', __( 'Space inside', 'openplug-forms' ), 40 ),
					pick( 'gap', __( 'Space between the fields', 'openplug-forms' ), presets( 'spacing', spaces ) )
				),
				panel( __( 'Labels', 'openplug-forms' ),
					[ color( 'labelColor', __( 'Text', 'openplug-forms' ) ) ],
					pick( 'labelSize', __( 'Size', 'openplug-forms' ), presets( 'font-size', sizes ) ),
					pick( 'labelWeight', __( 'Weight', 'openplug-forms' ), [ asTheme, { value: '400', label: __( 'Regular', 'openplug-forms' ) }, { value: '500', label: __( 'Medium', 'openplug-forms' ) }, { value: '600', label: __( 'Semi bold', 'openplug-forms' ) }, { value: '700', label: __( 'Bold', 'openplug-forms' ) } ] )
				),
				panel( __( 'Button', 'openplug-forms' ),
					[ color( 'buttonText', __( 'Text', 'openplug-forms' ) ), color( 'buttonBackground', __( 'Background', 'openplug-forms' ) ) ],
					el( ContrastChecker, { textColor: read( 'buttonText' ), backgroundColor: read( 'buttonBackground' ) } ),
					pixels( 'buttonRadius', __( 'Corners', 'openplug-forms' ), 50 ),
					pick( 'buttonAlign', __( 'Position', 'openplug-forms' ), [ { value: '', label: __( 'Left', 'openplug-forms' ) }, { value: 'center', label: __( 'Center', 'openplug-forms' ) }, { value: 'right', label: __( 'Right', 'openplug-forms' ) }, { value: 'full', label: __( 'Full width', 'openplug-forms' ) } ] )
				)
			);
		};

		registerBlockType( 'openplug/form', {
			edit: function Edit( { attributes, setAttributes } ) {
				const forms = useSelect( ( select ) => select( 'core' ).getEntityRecords( 'postType', 'openplug_form', { per_page: 100, status: 'publish', orderby: 'title', order: 'asc', _fields: 'id,title' } ), [] );
				const choose = el( SelectControl, {
					...modern,
					label: __( 'Form', 'openplug-forms' ),
					value: attributes.id,
					options: [ { value: 0, label: __( 'Choose a form', 'openplug-forms' ) }, ...( forms || [] ).map( ( form ) => ( { value: form.id, label: form.title.raw || form.title.rendered || `#${ form.id }` } ) ) ],
					onChange: ( id ) => setAttributes( { id: Number( id ) } ),
				} );
				const props = useBlockProps();
				if ( ! attributes.id ) {
					return el( 'div', props, el( Placeholder, { icon: 'feedback', label: __( 'OPForms form', 'openplug-forms' ) }, forms === null ? el( Spinner ) : choose, el( ExternalLink, { href: data.newUrl }, __( 'Make a new form', 'openplug-forms' ) ) ) );
				}
				return el( 'div', props,
					el( BlockControls, { group: 'other' }, el( ToolbarButton, { href: data.editUrl + attributes.id, target: '_blank' }, __( 'Edit form', 'openplug-forms' ) ) ),
					el( InspectorControls, null, el( PanelBody, { title: __( 'Form', 'openplug-forms' ) }, choose ) ),
					el( Look, { attributes, setAttributes } ),
					// "inert" keeps the preview from taking clicks and focus.
					el( 'div', { inert: 'true' }, el( wp.serverSideRender, { block: 'openplug/form', attributes, skipBlockSupportAttributes: true } ) )
				);
			},
			save: () => null,
			transforms: {
				from: [
					// Pasted text, and the Shortcode block already on the page.
					{ type: 'shortcode', tag: 'opforms', attributes: { id: { type: 'number', shortcode: ( { named } ) => Number( named.id ) } } },
					{
						type: 'block',
						blocks: [ 'core/shortcode' ],
						isMatch: ( { text } ) => only.test( String( text ) ),
						transform: ( { text } ) => wp.blocks.createBlock( 'openplug/form', { id: Number( String( text ).match( only )[ 1 ] ) } ),
					},
				],
			},
		} );
		return;
	}

	const { useState, useEffect, useRef } = wp.element;
	const { BlockControls, PlainText } = wp.blockEditor;
	const { Dropdown, Modal, Notice, Dashicon } = wp.components;
	const withRange = [ 'number', 'date' ];
	const withPlaceholder = [ 'text', 'email', 'tel', 'url', 'number', 'textarea', 'select' ];

	const choosable = [ 'select', 'radio', 'checkboxes' ];
	// The marks of a new step are no fields: they have no name and no answer.
	const allFields = ( blocks ) => blocks.flatMap( ( block ) => [ ...( block.name === 'openplug/form-field' && block.attributes.type !== 'step' ? [ block ] : [] ), ...allFields( block.innerBlocks ) ] );
	const hasButton = ( blocks ) => blocks.some( ( block ) => block.name === 'openplug/form-submit' || hasButton( block.innerBlocks ) );
	const plain = ( html ) => wp.dom.__unstableStripHTML( String( html ) ).trim();
	// WordPress writes "&" as "&amp;" when the person who saves may not write any HTML: here it is read as on the page.
	const decode = ( text ) => String( text || '' ).replace( /&(#\d+|#x[\da-f]+|[a-z]{2,8}\d{0,2});/gi, ( entity ) => {
		const box = document.createElement( 'textarea' );
		box.innerHTML = entity;
		return box.value;
	} );
	const lines = ( text ) => decode( text ).split( '\n' ).map( ( line ) => line.trim() ).filter( Boolean );
	const read = () => ( wp.data.select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {} ).openplug_form_settings || {};
	const write = ( changes ) => wp.data.dispatch( 'core/editor' ).editPost( { meta: { openplug_form_settings: { ...read(), ...changes } } } );

	// Names of the fields as the site gives them (field_name() in render.php): in their order, and never the same twice.
	const letters = { ß: 'ss', æ: 'ae', ø: 'o', œ: 'oe', đ: 'd', ð: 'd', ł: 'l', þ: 'th', ı: 'i' };
	const cleanName = ( text ) => String( text || '' ).replace( /<[^>]*>/g, '' ).trim().normalize( 'NFD' ).replace( / /g, '_' ).toLowerCase().replace( /[ßæøœđðłþı]/g, ( letter ) => letters[ letter ] ).replace( /[^a-z0-9_-]/g, '' ).slice( 0, 40 ) || 'field';
	const freeName = ( base, taken ) => {
		let name = base;
		for ( let i = 2; taken.includes( name ); i++ ) {
			name = `${ base }_${ i }`;
		}
		return name;
	};
	const namesOf = ( fields ) => {
		const names = new Map();
		fields.forEach( ( { clientId, attributes } ) => names.set( clientId, freeName( cleanName( attributes.name || attributes.label ), [ ...names.values() ] ) ) );
		return names;
	};
	// The name of a field others depend on. It is written down, so that it stays the same if the label changes.
	const nameOf = ( block ) => {
		const name = namesOf( allFields( wp.data.select( 'core/block-editor' ).getBlocks() ) ).get( block.clientId );
		if ( block.attributes.name !== name ) {
			wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( block.clientId, { name } );
		}
		return name;
	};

	// A field that is duplicated, or added above another one, must not take its name: rules, conditions and words in
	// braces would follow the wrong one. Who had the name keeps it, and the newcomer gets another.
	let before = null;
	let seen = null;
	const keepNames = () => {
		const store = wp.data.select( 'core/block-editor' );
		const blocks = store.getBlocks();
		// While a name is being typed, half of it may be the name of another field.
		if ( blocks === seen || document.activeElement?.closest?.( '.opforms-name' ) ) {
			return;
		}
		seen = blocks;
		const fields = allFields( blocks );
		const names = namesOf( fields );
		if ( ! fields.length ) {
			return;
		}
		const changes = new Map();
		const kept = new Map();
		fields.forEach( ( field ) => {
			const wanted = field.attributes.name && cleanName( field.attributes.name );
			if ( ! before || ! wanted || names.get( field.clientId ) === wanted ) {
				return;
			}
			const rivals = fields.filter( ( other ) => names.get( other.clientId ) === wanted || ( other.attributes.name && cleanName( other.attributes.name ) === wanted ) );
			const owner = rivals.find( ( other ) => before.get( other.clientId ) === wanted ) || rivals[ 0 ];
			kept.set( owner.clientId, wanted );
			rivals.filter( ( other ) => other !== owner && ! changes.has( other.clientId ) ).forEach( ( other ) => {
				const old = before.get( other.clientId );
				const name = other.attributes.name && old && old !== wanted && ! fields.some( ( one ) => one !== other && names.get( one.clientId ) === old ) ? old : freeName( wanted, [ wanted, ...fields.filter( ( one ) => one !== other && one !== owner ).map( ( one ) => names.get( one.clientId ) ), ...changes.values() ] );
				changes.set( other.clientId, name );
			} );
		} );
		const known = before || names;
		before = new Map( [ ...names, ...kept, ...changes ] );
		if ( ! changes.size ) {
			return;
		}
		const { updateBlockAttributes, __unstableMarkNextChangeAsNotPersistent: quietly } = wp.data.dispatch( 'core/block-editor' );
		const change = ( id, values ) => {
			quietly?.();
			updateBlockAttributes( id, values );
		};
		changes.forEach( ( name, id ) => {
			const was = cleanName( store.getBlock( id ).attributes.name || store.getBlock( id ).attributes.label );
			change( id, { name } );
			// Fields that came along with it, and wait for its answers, go on doing so.
			if ( ! known.has( id ) ) {
				fields.filter( ( field ) => ! known.has( field.clientId ) && field.attributes.showIf && cleanName( field.attributes.showIf ) === was ).forEach( ( field ) => change( field.clientId, { showIf: name } ) );
			}
		} );
	};
	wp.data.subscribe( keepNames, 'core/block-editor' );

	// A choice has a new name: what waited for the old one now waits for this.
	const follow = ( clientId, before, after ) => {
		const { getBlock, getBlocks } = wp.data.select( 'core/block-editor' );
		const { updateBlockAttributes } = wp.data.dispatch( 'core/block-editor' );
		const field = getBlock( clientId );
		if ( ! before || ! after || before === after || ! field || lines( field.attributes.options ).includes( before ) ) {
			return;
		}
		if ( decode( field.attributes.value ) === before ) {
			updateBlockAttributes( clientId, { value: after } );
		}
		const name = namesOf( allFields( getBlocks() ) ).get( clientId );
		allFields( getBlocks() ).forEach( ( block ) => {
			const answers = lines( block.attributes.showIs );
			if ( block.attributes.showIf && cleanName( block.attributes.showIf ) === name && answers.includes( before ) ) {
				updateBlockAttributes( block.clientId, { showIs: answers.map( ( answer ) => ( answer === before ? after : answer ) ).join( '\n' ) } );
			}
		} );
		const rules = read().rules || [];
		const waits = ( rule ) => rule.field && cleanName( rule.field ) === name && decode( rule.is ) === before;
		if ( rules.some( waits ) ) {
			write( { rules: rules.map( ( rule ) => ( waits( rule ) ? { ...rule, is: after } : rule ) ) } );
		}
	};

	// A list copied from a document, without its dots and its numbers.
	const pasted = ( text ) => {
		const all = lines( text.replace( /\r\n?/g, '\n' ) );
		const dot = /^[-*•·‣–—]\s+/;
		const numbered = all.every( ( line, i ) => new RegExp( `^${ i + 1 }[.)]\\s*` ).test( line ) );
		return all.map( ( line ) => ( numbered ? line.replace( /^\d+[.)]\s*/, '' ) : line.replace( dot, '' ) ).trim() ).filter( Boolean );
	};

	// The choices of a field, written where they are.
	function Choices( { clientId, attributes, setAttributes, isSelected } ) {
		const list = decode( attributes.options ).split( '\n' );
		// Line by line, as the choices: when these move, their prices go along.
		const costs = decode( attributes.prices ).split( '\n' );
		const priced = attributes.prices !== '';
		const prices = list.map( ( option, i ) => costs[ i ] || '' );
		const box = useRef();
		const before = useRef( '' );
		const [ focus, setFocus ] = useState( null );
		const [ moving, setMoving ] = useState( null );
		const [ target, setTarget ] = useState( null );
		const save = ( next, place = null, cost = prices ) => {
			setAttributes( { options: next.join( '\n' ), ...( priced ? { prices: cost.join( '\n' ) + '\n' } : {} ) } );
			setFocus( place );
		};
		useEffect( () => {
			if ( focus !== null && box.current ) {
				const rows = box.current.children;
				const row = rows[ Math.min( focus.row, rows.length - 1 ) ];
				row?.querySelector( focus.on === 'move' ? '.opforms-move' : 'input' )?.focus();
				setFocus( null );
			}
		} );
		const move = ( from, to ) => {
			if ( from !== to && to >= 0 && to < list.length ) {
				const next = [ ...list ];
				next.splice( to, 0, ...next.splice( from, 1 ) );
				const cost = [ ...prices ];
				cost.splice( to, 0, ...cost.splice( from, 1 ) );
				save( next, { row: to, on: 'move' }, cost );
			}
		};
		const remove = ( i ) => save( list.length > 1 ? list.filter( ( item, place ) => place !== i ) : [ '' ], { row: Math.max( 0, i - 1 ) }, prices.filter( ( item, place ) => place !== i ) );
		const keys = ( event, i ) => {
			const { key } = event;
			let done = true;
			if ( key === 'Enter' ) {
				save( [ ...list.slice( 0, i + 1 ), '', ...list.slice( i + 1 ) ], { row: i + 1 }, [ ...prices.slice( 0, i + 1 ), '', ...prices.slice( i + 1 ) ] );
			} else if ( key === 'Backspace' && list[ i ] === '' && list.length > 1 ) {
				remove( i );
			} else if ( key === 'ArrowUp' && i > 0 ) {
				setFocus( { row: i - 1 } );
			} else if ( key === 'ArrowDown' && i < list.length - 1 ) {
				setFocus( { row: i + 1 } );
			} else {
				done = false;
			}
			if ( done ) {
				event.preventDefault();
				event.stopPropagation();
			}
		};
		const paste = ( event, i ) => {
			const found = pasted( event.clipboardData.getData( 'text/plain' ) );
			event.stopPropagation();
			if ( found.length < 2 ) {
				return;
			}
			event.preventDefault();
			if ( lines( attributes.options ).join( '\n' ) === data.example.join( '\n' ) ) {
				// Nobody has written anything yet: the two words of the example go away.
				save( found, { row: found.length - 1 } );
				return;
			}
			const { value, selectionStart, selectionEnd } = event.target;
			// What is selected is replaced, as everywhere.
			const left = `${ value.slice( 0, selectionStart ) }${ value.slice( selectionEnd ) }`.trim() ? [ list[ i ] ] : [];
			save( [ ...list.slice( 0, i ), ...left, ...found, ...list.slice( i + 1 ) ], { row: i + left.length + found.length - 1 }, [ ...prices.slice( 0, i ), ...left.map( () => prices[ i ] ), ...found.map( () => '' ), ...prices.slice( i + 1 ) ] );
		};
		const place = ( y ) => {
			const rows = [ ...box.current.children ];
			const found = rows.findIndex( ( row ) => {
				const { top, height } = row.getBoundingClientRect();
				return y < top + height / 2;
			} );
			return found < 0 ? rows.length : found;
		};
		return el( Fragment, null,
			el( 'ul', { className: 'opforms-choices', ref: box },
				list.map( ( option, i ) => el( 'li', { key: i, className: ( moving === i ? 'is-moving' : '' ) + ( moving !== null && target === i ? ' is-target' : '' ) },
					isSelected && el( 'button', {
						type: 'button',
						className: 'opforms-move',
						style: { touchAction: 'none' },
						title: __( 'Drag to move. With the keyboard: arrow up, arrow down.', 'openplug-forms' ),
						/* translators: Accessibility text. %s: one of the choices of a field. */
						'aria-label': wp.i18n.sprintf( __( 'Move “%s”: arrow up, arrow down', 'openplug-forms' ), option ),
						onKeyDown: ( event ) => {
							if ( event.key === 'ArrowUp' || event.key === 'ArrowDown' ) {
								event.preventDefault();
								event.stopPropagation();
								move( i, i + ( event.key === 'ArrowUp' ? -1 : 1 ) );
							}
						},
						onPointerDown: ( event ) => {
							event.preventDefault();
							event.stopPropagation();
							event.currentTarget.focus();
							event.currentTarget.setPointerCapture( event.pointerId );
							setMoving( i );
							setTarget( i );
						},
						onPointerMove: ( event ) => moving !== null && setTarget( place( event.clientY ) ),
						onPointerUp: ( event ) => {
							if ( moving !== null ) {
								const to = place( event.clientY );
								setMoving( null );
								move( i, to > i ? to - 1 : to );
							}
						},
						onPointerCancel: () => setMoving( null ),
					}, '⠿' ),
					el( 'span', { className: 'opforms-dot' + ( attributes.type === 'checkboxes' ? '' : ' is-round' ), 'aria-hidden': 'true' } ),
					el( 'input', {
						type: 'text',
						value: option,
						placeholder: __( 'Write a choice', 'openplug-forms' ),
						'aria-label': wp.i18n.sprintf( /* translators: %d: number. */ __( 'Choice %d', 'openplug-forms' ), i + 1 ),
						onFocus: () => ( before.current = option.trim() ),
						onBlur: ( event ) => follow( clientId, before.current, event.target.value.trim() ),
						onChange: ( event ) => setAttributes( { options: list.map( ( item, at ) => ( at === i ? event.target.value : item ) ).join( '\n' ) } ),
						onKeyDown: ( event ) => keys( event, i ),
						onPaste: ( event ) => paste( event, i ),
					} ),
					priced && el( 'input', {
						type: 'text',
						inputMode: 'decimal',
						className: 'opforms-price',
						value: prices[ i ],
						placeholder: __( 'Price', 'openplug-forms' ),
						/* translators: Accessibility text. %s: one of the choices of a field. */
						'aria-label': wp.i18n.sprintf( __( 'Price of “%s”', 'openplug-forms' ), option ),
						onChange: ( event ) => setAttributes( { prices: prices.map( ( price, at ) => ( at === i ? event.target.value.replace( /[^\d.,-]/g, '' ) : price ) ).join( '\n' ) + '\n' } ),
						onKeyDown: ( event ) => event.stopPropagation(),
					} ),
					isSelected && el( 'button', { type: 'button', className: 'opforms-remove', onClick: () => remove( i ), 'aria-label': wp.i18n.sprintf( /* translators: %s: one of the choices of a field. */ __( 'Remove “%s”', 'openplug-forms' ), option ) }, '×' )
				) )
			),
			isSelected && el( 'button', { type: 'button', className: 'opforms-add', onClick: () => save( [ ...list, '' ], { row: list.length } ) }, __( 'Add a choice', 'openplug-forms' ) ),
			isSelected && el( 'span', { className: 'opforms-hint' }, __( 'Enter adds one. You can paste a whole list.', 'openplug-forms' ) )
		);
	}

	// The panel "Show only if".
	function Condition( { clientId, attributes, setAttributes } ) {
		const blocks = useSelect( ( select ) => select( 'core/block-editor' ).getBlocks(), [] );
		const names = namesOf( allFields( blocks ) );
		const fields = allFields( blocks ).filter( ( block ) => block.clientId !== clientId && ! [ 'hidden', 'file', 'signature', 'total' ].includes( block.attributes.type ) );
		const source = attributes.showIf ? fields.find( ( block ) => names.get( block.clientId ) === cleanName( attributes.showIf ) ) : null;
		const chosen = lines( attributes.showIs );
		const choose = ( id ) => {
			const block = fields.find( ( item ) => item.clientId === id );
			if ( ! block ) {
				setAttributes( { showIf: '', showIs: '' } );
				return;
			}
			setAttributes( { showIf: nameOf( block ), showIs: '' } );
		};
		return el( PanelBody, { title: __( 'Show only if', 'openplug-forms' ), initialOpen: !! attributes.showIf },
			el( SelectControl, {
				...modern,
				label: __( 'This field has an answer', 'openplug-forms' ),
				value: source ? source.clientId : '',
				options: [ { value: '', label: __( 'Always show', 'openplug-forms' ) }, ...fields.map( ( block ) => ( { value: block.clientId, label: plain( block.attributes.label ) || __( 'No label', 'openplug-forms' ) } ) ) ],
				onChange: choose,
			} ),
			source && choosable.includes( source.attributes.type ) && el( 'fieldset', null,
				el( 'legend', { style: { marginBottom: '8px' } }, __( 'One of these. None ticked: any answer.', 'openplug-forms' ) ),
				lines( source.attributes.options ).map( ( option ) => el( CheckboxControl, {
					key: option,
					__nextHasNoMarginBottom: true,
					label: option,
					checked: chosen.includes( option ),
					onChange: ( on ) => setAttributes( { showIs: ( on ? [ ...chosen, option ] : chosen.filter( ( item ) => item !== option ) ).join( '\n' ) } ),
				} ) )
			)
		);
	}

	const known = {
		'': __( 'Nothing', 'openplug-forms' ),
		name: __( 'Full name', 'openplug-forms' ),
		'given-name': __( 'First name', 'openplug-forms' ),
		'family-name': __( 'Last name', 'openplug-forms' ),
		organization: __( 'Company', 'openplug-forms' ),
		'street-address': __( 'Address', 'openplug-forms' ),
		'postal-code': __( 'Postcode', 'openplug-forms' ),
		'address-level2': __( 'City', 'openplug-forms' ),
		'country-name': __( 'Country', 'openplug-forms' ),
	};

	registerBlockType( 'openplug/form-field', {
		edit: function Edit( { clientId, attributes, setAttributes, isSelected } ) {
			const { type } = attributes;
			const props = useBlockProps( { className: type === 'step' ? 'opforms-step' : 'openplug-form__field' + ( attributes.half ? ' is-half' : '' ) } );
			// A form without its button, which the site adds by itself: then the last field shows how to add one more.
			const last = useSelect( ( select ) => {
				const blocks = select( 'core/block-editor' ).getBlocks();
				return ! hasButton( blocks ) && allFields( blocks ).pop()?.clientId === clientId;
			}, [ clientId ] );
			const set = ( key ) => ( value ) => setAttributes( { [ key ]: value } );
			const text = ( key, label, help ) => el( TextControl, { ...modern, key, label, help, value: attributes[ key ], onChange: set( key ) } );
			const label = el( RichText, { tagName: 'span', value: attributes.label, onChange: set( 'label' ), placeholder: __( 'Write the label', 'openplug-forms' ), allowedFormats: type === 'checkbox' ? [ 'core/link', 'core/bold' ] : [], 'aria-label': __( 'Label', 'openplug-forms' ) } );
			const mark = attributes.required ? ' *' : '';
			const off = { disabled: true, readOnly: true };
			const parts = Object.keys( data.parts ).filter( ( part ) => [ 'street', 'city', ...attributes.parts.split( ',' ) ].includes( part ) );
			const unanswered = [ 'hidden', 'total' ].includes( type );
			const choices = el( Choices, { clientId, attributes, setAttributes, isSelected } );

			if ( type === 'step' ) {
				return el( 'div', props,
					el( 'span', { className: 'opforms-step-name' }, __( 'New step', 'openplug-forms' ) ),
					el( RichText, { tagName: 'strong', value: attributes.label, onChange: set( 'label' ), placeholder: __( 'Title of this step', 'openplug-forms' ), allowedFormats: [], 'aria-label': __( 'Title of this step', 'openplug-forms' ) } ),
					isSelected && el( 'span', { className: 'opforms-hint' }, __( 'What comes after it is on a page of its own, with Back and Next. To give a title to the first step too, put one of these on top.', 'openplug-forms' ) )
				);
			}

			let body;
			if ( type === 'total' ) {
				body = el( 'div', { className: 'openplug-form__total' }, el( 'span', null, label ), el( 'output', null, `0.00 ${ attributes.currency }` ) );
			} else if ( type === 'stars' ) {
				body = el( Fragment, null, el( 'label', null, label, mark ), el( 'div', { className: 'opforms-stars', 'aria-hidden': 'true' }, '☆'.repeat( Math.max( 3, Math.min( 10, Number( attributes.max ) || 5 ) ) ) ) );
			} else if ( type === 'signature' ) {
				body = el( Fragment, null, el( 'label', null, label, mark ), el( 'div', { className: 'opforms-paper' }, __( 'Here visitors sign with a finger or the mouse, or type their name.', 'openplug-forms' ) ) );
			} else if ( type === 'address' ) {
				body = el( Fragment, null, el( 'label', null, label, mark ), el( 'div', { className: 'openplug-form__parts' }, parts.map( ( part ) => el( 'label', { key: part, className: `is-${ part }` }, el( 'span', null, data.parts[ part ] ), el( 'input', { type: 'text', ...off } ) ) ) ) );
			} else if ( type === 'checkbox' ) {
				body = el( 'div', { className: 'openplug-form__choice' }, el( 'input', { type: 'checkbox', ...off } ), el( 'span', null, label, mark ) );
			} else if ( type === 'hidden' ) {
				body = el( 'div', null, el( 'strong', null, label ), ': ', attributes.value || __( 'empty', 'openplug-forms' ) );
			} else {
				let input;
				if ( type === 'radio' || type === 'checkboxes' ) {
					input = choices;
				} else if ( type === 'select' ) {
					input = isSelected || ! lines( attributes.options ).length ? choices : el( 'select', { disabled: true }, el( 'option', null, attributes.placeholder || __( 'Choose', 'openplug-forms' ) ) );
				} else if ( withPlaceholder.includes( type ) ) {
					// What is written here is what visitors find: the starting value if there is one, or else the example.
					const key = attributes.value ? 'value' : 'placeholder';
					input = el( type === 'textarea' ? 'textarea' : 'input', {
						...( type === 'textarea' ? { rows: 6 } : { type: 'text' } ),
						className: 'opforms-example' + ( key === 'placeholder' ? ' is-example' : '' ),
						value: attributes[ key ],
						placeholder: isSelected ? __( 'An example, if it helps', 'openplug-forms' ) : '',
						'aria-label': key === 'value' ? __( 'Starting value', 'openplug-forms' ) : __( 'Example inside the field', 'openplug-forms' ),
						onChange: ( event ) => setAttributes( { [ key ]: event.target.value } ),
					} );
				} else {
					input = el( 'input', { type: type === 'file' ? 'text' : type, value: type === 'file' ? __( 'File', 'openplug-forms' ) : attributes.value, ...off } );
				}
				body = el( Fragment, null, el( 'label', null, label, mark ), input );
			}

			return el( 'div', props,
				type !== 'hidden' && el( BlockControls, { group: 'block' },
					! unanswered && el( ToolbarButton, { isPressed: attributes.required, onClick: () => setAttributes( { required: ! attributes.required } ) }, __( 'Required', 'openplug-forms' ) ),
					el( ToolbarButton, { isPressed: attributes.half, onClick: () => setAttributes( { half: ! attributes.half } ) }, __( 'Half width', 'openplug-forms' ) )
				),
				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Field', 'openplug-forms' ) },
						el( SelectControl, { ...modern, label: __( 'Kind of field', 'openplug-forms' ), value: type, options: Object.entries( data.types ).map( ( [ value, item ] ) => ( { value, label: item[ 0 ] } ) ), onChange: set( 'type' ) } ),
						! unanswered && el( ToggleControl, { __nextHasNoMarginBottom: true, label: __( 'Required', 'openplug-forms' ), checked: attributes.required, onChange: set( 'required' ) } ),
						type !== 'hidden' && el( ToggleControl, { __nextHasNoMarginBottom: true, label: __( 'Half width', 'openplug-forms' ), checked: attributes.half, onChange: set( 'half' ) } ),
						withPlaceholder.includes( type ) && text( 'placeholder', type === 'select' ? __( 'Words before a choice is made', 'openplug-forms' ) : __( 'Example inside the field', 'openplug-forms' ) ),
						! [ 'file', 'checkbox', 'checkboxes', 'select', 'radio', 'stars', 'signature', 'address', 'total' ].includes( type ) && text( 'value', __( 'Starting value', 'openplug-forms' ) ),
						[ 'select', 'radio' ].includes( type ) && el( SelectControl, { ...modern, label: __( 'Already chosen', 'openplug-forms' ), value: decode( attributes.value ), options: [ { value: '', label: __( 'None', 'openplug-forms' ) }, ...lines( attributes.options ).map( ( option ) => ( { value: option, label: option } ) ) ], onChange: set( 'value' ) } ),
						type === 'text' && el( SelectControl, { ...modern, label: __( 'Browsers can fill it in with', 'openplug-forms' ), value: attributes.autocomplete, options: Object.entries( known ).map( ( [ value, name ] ) => ( { value, label: name } ) ), onChange: set( 'autocomplete' ) } ),
						choosable.includes( type ) && el( ToggleControl, { __nextHasNoMarginBottom: true, label: __( 'Each choice has a price', 'openplug-forms' ), help: attributes.prices === '' ? '' : __( 'Write them next to the choices. Add the field “Total of the prices” to show the sum.', 'openplug-forms' ), checked: attributes.prices !== '', onChange: ( on ) => setAttributes( { prices: on ? '\n'.repeat( Math.max( 1, decode( attributes.options ).split( '\n' ).length ) ) : '' } ) } ),
						type === 'number' && text( 'price', __( 'Price of one', 'openplug-forms' ), __( 'It is multiplied by the number. Empty: no price.', 'openplug-forms' ) ),
						type === 'checkbox' && text( 'price', __( 'Price if it is ticked', 'openplug-forms' ), __( 'For something one can add. Empty: no price.', 'openplug-forms' ) ),
						type === 'total' && text( 'price', __( 'Always added', 'openplug-forms' ), __( 'Such as a fixed charge. Empty: nothing.', 'openplug-forms' ) ),
						type === 'total' && el( TextControl, { ...modern, label: __( 'Currency', 'openplug-forms' ), help: __( 'Its three letters, such as EUR, USD or GBP.', 'openplug-forms' ), maxLength: 3, value: attributes.currency, onChange: ( value ) => setAttributes( { currency: value.toUpperCase().replace( /[^A-Z]/g, '' ) } ) } ),
						type === 'stars' && el( RangeControl, { ...modern, label: __( 'How many stars', 'openplug-forms' ), min: 3, max: 10, value: Number( attributes.max ) || 5, onChange: ( value ) => setAttributes( { max: String( value ) } ) } ),
						type === 'file' && el( RangeControl, { ...modern, label: __( 'Most files', 'openplug-forms' ), min: 1, max: 10, value: Number( attributes.max ) || 1, onChange: ( value ) => setAttributes( { max: String( value ) } ) } ),
						type === 'signature' && el( 'p', null, __( 'It shows who agreed, as a signature on paper scanned. It is not a certified electronic signature.', 'openplug-forms' ) ),
						type === 'address' && Object.entries( data.parts ).filter( ( [ part ] ) => ! [ 'street', 'city' ].includes( part ) ).map( ( [ part, name ] ) => el( ToggleControl, { key: part, __nextHasNoMarginBottom: true, label: name, checked: parts.includes( part ), onChange: ( on ) => setAttributes( { parts: ( on ? [ ...parts, part ] : parts.filter( ( one ) => one !== part ) ).join( ',' ) } ) } ) ),
						withRange.includes( type ) && text( 'min', __( 'Lowest value', 'openplug-forms' ) ),
						withRange.includes( type ) && text( 'max', __( 'Highest value', 'openplug-forms' ) )
					)
				),
				type !== 'hidden' && el( InspectorControls, null, el( Condition, { clientId, attributes, setAttributes } ) ),
				el( InspectorControls, { group: 'advanced' }, el( 'div', { className: 'opforms-name', onBlur: () => setTimeout( keepNames ) }, text( 'name', __( 'Field name', 'openplug-forms' ), __( 'Used in messages, as in {name}. Empty: taken from the label.', 'openplug-forms' ) ) ) ),
				body,
				type !== 'hidden' && ( isSelected || attributes.help ) && el( PlainText, { className: 'openplug-form__help opforms-help', value: attributes.help, onChange: ( value ) => setAttributes( { help: value.replace( /\n/g, ' ' ) } ), placeholder: __( 'Help text, if it is needed', 'openplug-forms' ), 'aria-label': __( 'Help text', 'openplug-forms' ) } ),
				attributes.showIf && el( 'em', { className: 'openplug-form__help' }, __( 'Shown only after a certain answer', 'openplug-forms' ) ),
				last && el( AddHere, { after: clientId } )
			);
		},
		save: () => null,
	} );

	registerBlockType( 'openplug/form-submit', {
		edit: ( { clientId, attributes, setAttributes } ) => el( 'div', useBlockProps( { className: 'openplug-form__submit wp-block-button' } ),
			el( AddHere, { before: clientId } ),
			el( RichText, { tagName: 'span', className: 'wp-block-button__link wp-element-button', value: attributes.text, onChange: ( text ) => setAttributes( { text } ), placeholder: __( 'Send', 'openplug-forms' ), allowedFormats: [], 'aria-label': __( 'Button text', 'openplug-forms' ) } )
		),
		save: () => null,
	} );

	// Under the last field, where one looks for it.
	function AddHere( { before: next, after: previous } ) {
		return el( Dropdown, {
			className: 'opforms-here',
			contentClassName: 'opforms-menu',
			popoverProps: { placement: 'top-start' },
			renderToggle: ( { isOpen, onToggle } ) => el( 'button', { type: 'button', className: 'opforms-add', 'aria-expanded': isOpen, 'aria-haspopup': 'true', onClick: onToggle }, '+ ', __( 'Add a field', 'openplug-forms' ) ),
			renderContent: ( { onClose } ) => el( Kinds, { next, previous, onAdd: onClose } ),
		} );
	}

	// All the kinds of field, one click each. A new one goes before the button, or after the field being changed.
	function Kinds( { next, previous, onAdd } ) {
		const add = ( type, label ) => {
			const { getBlocks, getSelectedBlock, getBlockIndex, getBlockRootClientId } = wp.data.select( 'core/block-editor' );
			const now = getSelectedBlock();
			const near = next || previous || ( now && now.name === 'openplug/form-field' ? now.clientId : '' );
			const button = getBlocks().findIndex( ( block ) => block.name === 'openplug/form-submit' );
			const options = choosable.includes( type ) ? { options: data.example.join( '\n' ) } : {};
			const words = { step: '', total: __( 'Total', 'openplug-forms' ) };
			const block = wp.blocks.createBlock( 'openplug/form-field', { type, label: type in words ? words[ type ] : label, ...options } );
			onAdd?.();
			wp.data.dispatch( 'core/block-editor' ).insertBlock( block, near ? getBlockIndex( near ) + ( next ? 0 : 1 ) : button < 0 ? undefined : button, near ? getBlockRootClientId( near ) : '', !! onAdd );
			if ( ! onAdd ) {
				/* translators: %s: kind of field. */
				wp.data.dispatch( 'core/notices' ).createSuccessNotice( wp.i18n.sprintf( __( 'Added: %s. Click on it to change it.', 'openplug-forms' ), label ), { type: 'snackbar' } );
			}
		};
		return el( 'div', { className: 'opforms-kinds' }, Object.entries( data.types ).map( ( [ type, [ label, icon ] ] ) => el( Button, { key: type, variant: 'secondary', onClick: () => add( type, label ) }, el( Dashicon, { icon } ), label ) ) );
	}

	const wrong = ( text ) => String( text || '' ).split( /[,;\s]+/ ).filter( ( piece ) => piece && ! /^[^\s@]+@[^\s@]+\.[^\s@.]{2,}$/.test( piece ) );
	// An address, with a word when it is not one.
	const Addresses = ( { label, help, value, placeholder, onChange } ) => {
		const [ left, setLeft ] = useState( true );
		const mistakes = left ? wrong( value ) : [];
		return el( 'div', null,
			el( TextControl, { ...modern, label, help, placeholder, value: value || '', onChange, onFocus: () => setLeft( false ), onBlur: () => setLeft( true ) } ),
			/* translators: %s: what was written. */
			mistakes.length > 0 && el( 'p', { className: 'opforms-wrong', role: 'alert' }, wp.i18n.sprintf( __( '“%s” is not a complete address: it will not be used.', 'openplug-forms' ), mistakes.join( ' ' ) ) )
		);
	};

	// If the subject is Repairs, write to the workshop.
	function Rules( { rules, onChange } ) {
		const blocks = useSelect( ( select ) => select( 'core/block-editor' ).getBlocks(), [] );
		const fields = allFields( blocks );
		const names = namesOf( fields );
		const sources = fields.filter( ( block ) => choosable.includes( block.attributes.type ) );
		const change = ( i, values ) => onChange( rules.map( ( rule, at ) => ( at === i ? { ...rule, ...values } : rule ) ) );
		const add = () => {
			const used = rules.map( ( rule ) => rule.field + '|' + decode( rule.is ) );
			const name = nameOf( sources[ 0 ] );
			const is = lines( sources[ 0 ].attributes.options ).find( ( option ) => ! used.includes( name + '|' + option ) ) || '';
			onChange( [ ...rules, { field: name, is, to: '', success: '' } ] );
		};
		return el( 'div', { className: 'opforms-stack opforms-rules' },
			el( 'p', { style: { margin: 0 } }, el( 'strong', null, __( 'Different people for different answers', 'openplug-forms' ) ) ),
			rules.map( ( rule, i ) => {
				const source = rule.field && sources.find( ( block ) => names.get( block.clientId ) === cleanName( rule.field ) );
				const answers = source ? lines( source.attributes.options ) : [];
				const is = decode( rule.is );
				const lost = is && ! answers.includes( is );
				return el( 'fieldset', { key: i, className: 'opforms-rule' },
					el( 'legend', null, wp.i18n.sprintf( /* translators: %d: number. */ __( 'Rule %d', 'openplug-forms' ), i + 1 ) ),
					el( SelectControl, {
						...modern,
						label: __( 'If', 'openplug-forms' ),
						value: source ? source.clientId : '',
						options: [ ...( source ? [] : [ { value: '', label: __( 'Choose a field', 'openplug-forms' ) } ] ), ...sources.map( ( block ) => ( { value: block.clientId, label: plain( block.attributes.label ) || __( 'No label', 'openplug-forms' ) } ) ) ],
						onChange: ( id ) => {
							const block = sources.find( ( item ) => item.clientId === id );
							block && change( i, { field: nameOf( block ), is: '' } );
						},
					} ),
					el( SelectControl, {
						...modern,
						label: __( 'is', 'openplug-forms' ),
						value: is,
						options: [ { value: '', label: __( 'Choose an answer', 'openplug-forms' ) }, ...( lost ? [ { value: is, label: is } ] : [] ), ...answers.map( ( answer ) => ( { value: answer, label: answer } ) ) ],
						onChange: ( answer ) => change( i, { is: answer } ),
					} ),
					lost && el( 'p', { className: 'opforms-wrong' }, __( 'This answer is not in the form any more: choose another one.', 'openplug-forms' ) ),
					el( Addresses, { label: __( 'The message goes to', 'openplug-forms' ), value: rule.to, placeholder: 'workshop@example.com', onChange: ( to ) => change( i, { to } ) } ),
					el( TextareaControl, { __nextHasNoMarginBottom: true, label: __( 'The visitor reads', 'openplug-forms' ), help: __( 'Empty: the usual words.', 'openplug-forms' ), rows: 2, value: rule.success, onChange: ( success ) => change( i, { success } ) } ),
					el( Button, { variant: 'link', isDestructive: true, onClick: () => onChange( rules.filter( ( item, at ) => at !== i ) ) }, __( 'Remove this rule', 'openplug-forms' ) )
				);
			} ),
			sources.length
				? el( 'div', null, el( Button, { variant: 'secondary', onClick: add, __next40pxDefaultSize: true }, __( 'Add a rule', 'openplug-forms' ) ) )
				: el( 'p', { style: { margin: 0 } }, __( 'Add a menu or a list of choices to the form: then each answer can go to a different person.', 'openplug-forms' ) )
		);
	}

	// Asks the site for the form as it is on the screen, and shows it in a frame.
	const showIn = ( target, content, settings ) => {
		const form = document.createElement( 'form' );
		Object.assign( form, { method: 'post', action: data.tryUrl, target, hidden: true } );
		Object.entries( { content, settings, _wpnonce: data.nonce } ).forEach( ( [ name, value ] ) => {
			const field = document.createElement( 'textarea' );
			Object.assign( field, { name, value } );
			form.append( field );
		} );
		document.body.append( form );
		form.submit();
		form.remove();
	};

	// Beside the form while it is being changed: the same form, as visitors see it. Only where there is room.
	const roomy = window.matchMedia( '(min-width: 1200px)' );
	const useRoom = () => {
		const [ room, setRoom ] = useState( roomy.matches );
		useEffect( () => {
			const change = () => setRoom( roomy.matches );
			roomy.addEventListener( 'change', change );
			return () => roomy.removeEventListener( 'change', change );
		}, [] );
		return room;
	};
	const useBeside = () => {
		const wanted = useSelect( ( select ) => select( 'core/preferences' ).get( 'openplug-forms', 'beside' ) !== false, [] );
		return [ wanted, ( value ) => wp.data.dispatch( 'core/preferences' ).set( 'openplug-forms', 'beside', value ) ];
	};
	function Beside() {
		const [ wanted, setWanted ] = useBeside();
		const room = useRoom();
		const [ place, setPlace ] = useState( null );
		const shown = wanted && room;
		useEffect( () => {
			if ( ! shown ) {
				return;
			}
			const host = document.createElement( 'div' );
			host.className = 'opforms-beside';
			// The editor makes its frame again when its mode changes: ours goes back to its place.
			const put = () => host.isConnected || document.querySelector( '.interface-interface-skeleton__body' )?.append( host );
			put();
			setPlace( host );
			const again = setInterval( put, 700 );
			return () => {
				clearInterval( again );
				host.remove();
				setPlace( null );
			};
		}, [ shown ] );
		return place && wp.element.createPortal( el( Live, { onClose: () => setWanted( false ) } ), place );
	}
	function Live( { onClose } ) {
		const { blocks, meta, selected } = useSelect( ( select ) => ( {
			blocks: select( 'core/block-editor' ).getBlocks(),
			meta: select( 'core/editor' ).getEditedPostAttribute( 'meta' ),
			selected: select( 'core/block-editor' ).getSelectedBlockClientId(),
		} ), [] );
		const [ phone, setPhone ] = useState( false );
		const [ front, setFront ] = useState( 0 );
		const [ scale, setScale ] = useState( 1 );
		const box = useRef();
		const frames = [ useRef(), useRef() ];
		// What was asked last.
		const asked = useRef( '' );
		const names = namesOf( allFields( blocks ) );
		const name = names.get( selected ) || '';
		const block = allFields( blocks ).find( ( one ) => one.clientId === selected );
		const latest = useRef();
		latest.current = { names, name };
		const paint = ( frame, follow ) => {
			const page = frame?.contentDocument;
			if ( ! page || ! page.getElementById( 'opforms-preview' ) ) {
				return;
			}
			page.querySelectorAll( '.opforms-now' ).forEach( ( old ) => old.classList.remove( 'opforms-now' ) );
			const field = latest.current.name && page.querySelector( `[data-field="${ CSS.escape( latest.current.name ) }"]` );
			if ( ! field ) {
				return;
			}
			field.classList.add( 'opforms-now' );
			field.dispatchEvent( new page.defaultView.CustomEvent( 'openplug-forms:show', { bubbles: true } ) );
			const { top, bottom } = field.getBoundingClientRect();
			const { innerHeight } = page.defaultView;
			// Only this page moves, and only if the field is out of sight.
			if ( follow && ( top < 0 || bottom > innerHeight ) ) {
				page.defaultView.scrollBy( { top: top - Math.max( 24, ( innerHeight - bottom + top ) / 2 ), behavior: 'auto' } );
			}
		};
		useEffect( () => {
			const later = setTimeout( () => {
				const content = wp.data.select( 'core/editor' ).getEditedPostContent();
				const settings = JSON.stringify( read() );
				if ( asked.current !== content + settings ) {
					// The new page is prepared behind the one in sight, so nothing blinks.
					asked.current = content + settings;
					showIn( `opforms-live-${ front ? 0 : 1 }`, content, settings );
				}
			}, asked.current ? 500 : 0 );
			return () => clearTimeout( later );
		}, [ blocks, meta, front ] );
		const arrived = ( place ) => {
			const frame = frames[ place ].current;
			const page = frame.contentDocument;
			if ( ! page || ! page.getElementById( 'opforms-preview' ) ) {
				return;
			}
			const before = frames[ place ? 0 : 1 ].current.contentWindow;
			page.defaultView.scrollTo( 0, before?.scrollY || 0 );
			page.addEventListener( 'click', ( event ) => {
				const field = event.target.closest?.( '[data-field]' );
				const found = field && [ ...latest.current.names ].find( ( [ , one ] ) => one === field.dataset.field );
				// Without moving the cursor: who clicks here may want to try the field.
				found && wp.data.dispatch( 'core/block-editor' ).selectBlock( found[ 0 ], null );
			}, true );
			paint( frame, true );
			setFront( place );
		};
		useEffect( () => paint( frames[ front ].current, true ), [ name, front ] );
		// On a computer the form is as wide as on a page, only smaller.
		useEffect( () => {
			const watch = new ResizeObserver( () => setScale( phone ? 1 : Math.min( 1, box.current.clientWidth / 720 ) ) );
			watch.observe( box.current );
			return () => watch.disconnect();
		}, [ phone ] );
		const size = ( value, label ) => el( Button, { size: 'compact', isPressed: phone === value, onClick: () => setPhone( value ) }, label );
		return el( 'section', { 'aria-label': __( 'As visitors see it', 'openplug-forms' ) },
			el( 'header', null,
				el( 'h2', null, __( 'As visitors see it', 'openplug-forms' ) ),
				size( false, __( 'Computer', 'openplug-forms' ) ),
				size( true, __( 'Phone', 'openplug-forms' ) ),
				el( Button, { size: 'compact', icon: 'no-alt', label: __( 'Close the preview. It opens again from “Try it”.', 'openplug-forms' ), onClick: onClose } )
			),
			el( 'div', { className: 'opforms-beside-page' + ( phone ? ' is-phone' : '' ), ref: box },
				frames.map( ( frame, place ) => el( 'iframe', {
					key: place,
					ref: frame,
					name: `opforms-live-${ place }`,
					title: __( 'As visitors see it', 'openplug-forms' ),
					className: front === place ? '' : 'is-behind',
					'aria-hidden': front === place ? undefined : 'true',
					tabIndex: front === place ? undefined : -1,
					style: scale < 1 ? { width: '720px', height: `${ 100 / scale }%`, transform: `scale(${ scale })` } : undefined,
					onLoad: () => arrived( place ),
				} ) )
			),
			block && el( 'p', null, block.attributes.type === 'hidden'
				? __( 'Visitors do not see this field.', 'openplug-forms' )
				: ( block.attributes.showIf ? __( 'This field appears only after a certain answer: give it here to see it.', 'openplug-forms' ) : __( 'You can fill it in here to try it. Nothing is sent.', 'openplug-forms' ) ) )
		);
	}

	// The form as it is on the screen, also before it is saved: to look at it, and to send a test.
	function Try() {
		const [ open, setOpen ] = useState( false );
		const [ beside, setBeside ] = useBeside();
		const room = useRoom();
		const [ phone, setPhone ] = useState( window.innerWidth < 600 );
		const [ rule, setRule ] = useState( '-1' );
		const [ busy, setBusy ] = useState( false );
		const [ result, setResult ] = useState( null );
		const frame = useRef();
		const now = () => wp.data.select( 'core/editor' );
		// Those that wait for an answer. A rule nobody has filled in changes nothing, and could not be tried.
		const rules = ( ( open && read().rules ) || [] ).filter( ( item ) => item.field && item.is );
		useEffect( () => {
			if ( open && ! result && frame.current ) {
				showIn( frame.current.name, now().getEditedPostContent(), JSON.stringify( read() ) );
			}
		}, [ open, result ] );
		const send = () => {
			setBusy( true );
			wp.apiFetch( { path: 'openplug-forms/v1/test', method: 'POST', data: { form: now().getCurrentPostId(), title: now().getEditedPostAttribute( 'title' ), content: now().getEditedPostContent(), settings: { ...read(), rules }, rule: Number( rule ) } } )
				.then( setResult, ( error ) => setResult( { ok: false, message: error.message || __( 'The test did not leave: check the connection and try again.', 'openplug-forms' ), mails: [] } ) )
				.finally( () => setBusy( false ) );
		};
		const size = ( value, label ) => el( Button, { variant: phone === value ? 'primary' : 'secondary', 'aria-pressed': phone === value, onClick: () => setPhone( value ), __next40pxDefaultSize: true }, label );
		const mails = ( ( result && result.mails ) || [] ).filter( ( mail ) => mail.to );
		return el( 'div', { className: 'opforms-stack' },
			el( 'p', { style: { margin: 0 } }, __( 'See the form as visitors see it, and send yourself a test.', 'openplug-forms' ) ),
			el( 'div', null, el( Button, { variant: 'secondary', onClick: () => { setResult( null ); setRule( '-1' ); setOpen( true ); }, __next40pxDefaultSize: true }, __( 'Preview and test', 'openplug-forms' ) ) ),
			room && el( ToggleControl, { __nextHasNoMarginBottom: true, label: __( 'Show it beside the form while I change it', 'openplug-forms' ), checked: beside, onChange: setBeside } ),
			open && el( Modal, { title: result ? __( 'The test', 'openplug-forms' ) : __( 'As visitors see it', 'openplug-forms' ), className: 'opforms-window', size: 'large', onRequestClose: () => setOpen( false ) },
				el( 'div', { className: 'opforms-sizes' },
					result ? el( Button, { variant: 'secondary', onClick: () => setResult( null ), __next40pxDefaultSize: true }, __( 'Back to the form', 'openplug-forms' ) ) : el( Fragment, null, size( false, __( 'Computer', 'openplug-forms' ) ), size( true, __( 'Phone', 'openplug-forms' ) ) ),
					rules.length > 0 && el( SelectControl, { ...modern, label: __( 'Answer to try', 'openplug-forms' ), hideLabelFromVision: true, value: rule, options: [ { value: '-1', label: __( 'With the first answers', 'openplug-forms' ) }, ...rules.map( ( item, i ) => ( { value: String( i ), label: wp.i18n.sprintf( /* translators: %s: one of the choices of a field. */ __( 'With the answer “%s”', 'openplug-forms' ), decode( item.is ) ) } ) ) ], onChange: setRule } ),
					el( Button, { variant: 'primary', isBusy: busy, disabled: busy, onClick: send, __next40pxDefaultSize: true }, __( 'Send a test', 'openplug-forms' ) )
				),
				result
					? el( Fragment, null,
						el( Notice, { status: result.ok ? 'success' : 'error', isDismissible: false }, result.message ),
						mails.map( ( mail, i ) => el( 'div', { key: i },
							el( 'h3', null, mail.kind === 'answer' ? __( 'The automatic answer, for the visitor', 'openplug-forms' ) : __( 'The email with the message', 'openplug-forms' ) ),
							el( 'p', null, `${ __( 'To', 'openplug-forms' ) }: ${ mail.to }`, el( 'br' ), `${ __( 'Subject', 'openplug-forms' ) }: ${ mail.subject }` ),
							mail.problem && el( 'p', { className: 'opforms-wrong' }, mail.problem ),
							mail.html ? el( 'iframe', { className: 'is-mail', sandbox: '', srcDoc: mail.html, title: __( 'The email', 'openplug-forms' ) } ) : el( 'pre', null, mail.text )
						) ),
						result.ok && el( 'p', null, el( 'strong', null, __( 'What the visitor reads on the page', 'openplug-forms' ) ), el( 'br' ), result.thanks )
					)
					: el( 'iframe', { ref: frame, name: 'opforms-preview', className: phone ? 'is-phone' : '', title: __( 'As visitors see it', 'openplug-forms' ) } )
			)
		);
	}

	// Another program, a chat, a newsletter.
	function Elsewhere( { values, set, change } ) {
		const blocks = useSelect( ( select ) => select( 'core/block-editor' ).getBlocks(), [] );
		const fields = allFields( blocks );
		const names = namesOf( fields );
		const [ lists, setLists ] = useState( null );
		const [ problem, setProblem ] = useState( '' );
		const ready = values.news && data.news[ values.news ];
		useEffect( () => {
			setLists( null );
			setProblem( '' );
			if ( ready ) {
				let here = true;
				wp.apiFetch( { path: `openplug-forms/v1/lists?service=${ values.news }` } ).then( ( found ) => here && setLists( found ), ( error ) => here && setProblem( error.message ) );
				return () => {
					here = false;
				};
			}
		}, [ values.news ] );
		const chosen = String( values.shared || '' ).split( ',' ).filter( Boolean );
		const consents = fields.filter( ( block ) => block.attributes.type === 'checkbox' );
		const consent = consents.find( ( block ) => values.news_consent && names.get( block.clientId ) === cleanName( values.news_consent ) );
		const secure = ( key ) => values[ key ] && ! /^https:\/\/[^\s/]+\.[^\s/]+/.test( values[ key ] ) && el( 'p', { className: 'opforms-wrong', role: 'alert' }, __( 'Write the whole address: it starts with https://', 'openplug-forms' ) );
		const name = values.news === 'brevo' ? 'Brevo' : 'Mailchimp';
		return el( 'div', { className: 'opforms-stack' },
			el( 'div', null, el( TextControl, { ...modern, type: 'url', label: __( 'Another program (webhook)', 'openplug-forms' ), help: __( 'The address it gives you to receive data. Automation services have one too.', 'openplug-forms' ), placeholder: 'https://', value: values.webhook || '', onChange: set( 'webhook' ) } ), secure( 'webhook' ) ),
			el( 'div', null, el( TextControl, { ...modern, type: 'url', label: __( 'Team chat', 'openplug-forms' ), help: __( 'The address of an “incoming webhook” of Slack, Google Chat, Mattermost or Discord.', 'openplug-forms' ), placeholder: 'https://', value: values.chat || '', onChange: set( 'chat' ) } ), secure( 'chat' ) ),
			( values.webhook || values.chat ) && el( 'fieldset', null,
				el( 'legend', { style: { marginBottom: '8px' } }, __( 'What they receive. None ticked: everything but files and signatures.', 'openplug-forms' ) ),
				fields.map( ( block ) => {
					const field = names.get( block.clientId );
					return el( CheckboxControl, {
						key: block.clientId,
						__nextHasNoMarginBottom: true,
						label: plain( block.attributes.label ) || field,
						checked: chosen.includes( field ),
						onChange: ( on ) => {
							on && nameOf( block ); // Written down, so that it stays the same if the label changes.
							set( 'shared' )( ( on ? [ ...chosen, field ] : chosen.filter( ( one ) => one !== field ) ).join( ',' ) );
						},
					} );
				} )
			),
			el( SelectControl, { ...modern, label: __( 'Newsletter', 'openplug-forms' ), value: values.news || '', options: [ { value: '', label: __( 'None', 'openplug-forms' ) }, { value: 'mailchimp', label: 'Mailchimp' }, { value: 'brevo', label: 'Brevo' } ], onChange: ( news ) => change( { news, news_list: '' } ) } ),
			values.news && ! ready && el( 'p', { className: 'opforms-wrong' }, data.news.url
				/* translators: %s: name of a service. */
				? el( Fragment, null, wp.i18n.sprintf( __( 'First write the key of %s.', 'openplug-forms' ), name ), ' ', el( ExternalLink, { href: data.news.url }, __( 'Open the settings', 'openplug-forms' ) ) )
				/* translators: %s: name of a service. */
				: wp.i18n.sprintf( __( 'Ask who runs the site to write the key of %s in the settings of the forms.', 'openplug-forms' ), name ) ),
			problem && el( 'p', { className: 'opforms-wrong', role: 'alert' }, problem ),
			ready && ! lists && ! problem && el( Spinner ),
			ready && lists && el( SelectControl, { ...modern, label: __( 'List', 'openplug-forms' ), value: values.news_list || '', options: [ { value: '', label: __( 'Choose a list', 'openplug-forms' ) }, ...lists.map( ( list ) => ( { value: list.id, label: list.name } ) ) ], onChange: set( 'news_list' ) } ),
			ready && ( consents.length
				? el( SelectControl, { ...modern, label: __( 'Consent to the newsletter', 'openplug-forms' ), help: __( 'Only who ticks it is added. Use one of its own, not the one about privacy, and do not make it required.', 'openplug-forms' ), value: consent ? consent.clientId : '', options: [ ...( consent ? [] : [ { value: '', label: __( 'Choose a field', 'openplug-forms' ) } ] ), ...consents.map( ( block ) => ( { value: block.clientId, label: plain( block.attributes.label ) || __( 'No label', 'openplug-forms' ) } ) ) ], onChange: ( id ) => {
					const block = consents.find( ( item ) => item.clientId === id );
					block && set( 'news_consent' )( nameOf( block ) );
				} } )
				: el( 'p', null, __( 'Add a field “Consent” to the form, such as “Send me your newsletter”: only who ticks it is added.', 'openplug-forms' ) ) )
		);
	}

	const Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || wp.editPost.PluginDocumentSettingPanel;
	wp.plugins.registerPlugin( 'openplug-forms', {
		render: function Settings() {
			const [ meta, setMeta ] = wp.coreData.useEntityProp( 'postType', 'openplug_form', 'meta' );
			const id = useSelect( ( select ) => select( 'core/editor' ).getCurrentPostId(), [] );
			const published = useSelect( ( select ) => select( 'core/editor' ).isCurrentPostPublished(), [] );
			const values = ( meta && meta.openplug_form_settings ) || {};
			const set = ( key ) => ( value ) => setMeta( { ...meta, openplug_form_settings: { ...values, [ key ]: value } } );
			const text = ( key, label, help, placeholder ) => el( TextControl, { ...modern, label, help, placeholder, value: values[ key ] || '', onChange: set( key ) } );
			const area = ( key, label, help ) => el( TextareaControl, { __nextHasNoMarginBottom: true, label, help, value: values[ key ] || '', onChange: set( key ) } );
			const toggle = ( key, label ) => el( ToggleControl, { __nextHasNoMarginBottom: true, label, checked: !! values[ key ], onChange: set( key ) } );
			useEffect( () => {
				const store = wp.data.select( 'core/editor' ).isEditorPanelOpened ? 'core/editor' : 'core/edit-post';
				const show = ( panel ) => wp.data.select( store ).isEditorPanelOpened( `openplug-forms/${ panel }` ) || wp.data.dispatch( store ).toggleEditorPanelOpened( `openplug-forms/${ panel }` );
				// The first time, the fields one can add are in sight. Then it is as each person leaves it.
				if ( ! wp.data.select( 'core/preferences' ).get( 'openplug-forms', 'started' ) ) {
					wp.data.dispatch( 'core/preferences' ).set( 'openplug-forms', 'started', true );
					show( 'add' );
				}
				if ( ! [ 'send', 'elsewhere' ].includes( data.open ) ) {
					return;
				}
				// On a phone the editor closes its side while it starts.
				const later = setTimeout( () => {
					wp.data.dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/document' );
					show( data.open );
					setTimeout( () => {
						const place = document.querySelector( data.open === 'send' ? '.opforms-rules' : '.opforms-elsewhere' );
						place?.scrollIntoView( { block: 'start' } );
						place?.querySelector( 'button, select, input' )?.focus( { preventScroll: true } );
					}, 400 );
				}, 600 );
				return () => clearTimeout( later );
			}, [] );
			const stack = ( ...children ) => el( 'div', { className: 'opforms-stack' }, ...children );
			return el( Fragment, null,
				el( Beside ),
				el( Panel, { name: 'try', title: __( 'Try it', 'openplug-forms' ) }, el( Try ) ),
				el( Panel, { name: 'add', title: __( 'Add a field', 'openplug-forms' ) }, el( Kinds ) ),
				el( Panel, { name: 'send', title: __( 'Who gets the messages', 'openplug-forms' ) }, stack(
					el( Addresses, { label: __( 'Send to', 'openplug-forms' ), help: __( 'More than one address: divide them with commas.', 'openplug-forms' ), value: values.to, placeholder: data.admin, onChange: set( 'to' ) } ),
					text( 'subject', __( 'Subject', 'openplug-forms' ), __( 'You can use {form}, {site} and the field names, as in {name}.', 'openplug-forms' ) ),
					el( Rules, { rules: values.rules || [], onChange: set( 'rules' ) } )
				) ),
				el( Panel, { name: 'flow', title: __( 'How visitors go through it', 'openplug-forms' ) }, stack(
					toggle( 'one', __( 'One question at a time', 'openplug-forms' ) ),
					el( 'p', { style: { margin: 0 } }, values.one ? __( 'Each question fills the form by itself, with Back and Next. The consents stay with the last one.', 'openplug-forms' ) : __( 'To divide the form into a few steps instead, add the field “New step” where each one starts.', 'openplug-forms' ) ),
					toggle( 'draft', __( 'Keep what they write until they send it', 'openplug-forms' ) ),
					values.draft && el( 'p', { style: { margin: 0 } }, __( 'It stays in their own browser for three days, so a closed page loses nothing. Files, signatures and consents are never kept.', 'openplug-forms' ) )
				) ),
				el( Panel, { name: 'elsewhere', title: __( 'Send elsewhere too', 'openplug-forms' ) }, el( 'div', { className: 'opforms-elsewhere' }, el( Elsewhere, { values, set, change: ( changes ) => setMeta( { ...meta, openplug_form_settings: { ...values, ...changes } } ) } ) ) ),
				el( Panel, { name: 'after', title: __( 'After sending', 'openplug-forms' ) }, stack(
					area( 'success', __( 'Message on the page', 'openplug-forms' ) ),
					text( 'redirect', __( 'Or open this address', 'openplug-forms' ), '', 'https://' ),
					toggle( 'store', __( 'Keep the messages', 'openplug-forms' ) )
				) ),
				el( Panel, { name: 'reply', title: __( 'Automatic answer', 'openplug-forms' ) }, stack(
					toggle( 'reply', __( 'Write to the visitor too', 'openplug-forms' ) ),
					values.reply && text( 'reply_subject', __( 'Subject', 'openplug-forms' ) ),
					values.reply && area( 'reply_message', __( 'Message', 'openplug-forms' ), __( '{all} adds everything they wrote.', 'openplug-forms' ) )
				) ),
				el( Panel, { name: 'use', title: __( 'Show this form', 'openplug-forms' ) },
					published ? el( 'p', null, el( Button, { variant: 'secondary', href: `${ data.back }&preview=${ id }#opforms-place`, __next40pxDefaultSize: true }, __( 'Choose the page', 'openplug-forms' ) ) ) : el( 'p', null, __( 'Publish the form, then choose the page where it goes.', 'openplug-forms' ) ),
					el( 'p', null, __( 'Or, in any page, add the block “OPForms form”: there you also change its colors.', 'openplug-forms' ) ),
					el( 'p', null, __( 'Where there are no blocks, use this shortcode:', 'openplug-forms' ) ),
					el( 'code', null, `[opforms id="${ id }"]` )
				)
			);
		},
	} );
} )( window.wp, window.openplugForms );
