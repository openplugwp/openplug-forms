/**
 * Sends the forms without leaving the page. Without this script they still work.
 *
 * It listens to the whole page, because forms may arrive later: in a popup, or in a part loaded on its own.
 */
( function () {
	const start = Date.now();
	const FORM = 'form.openplug-form';

	const boxOf = ( form, name ) => form.querySelector( `[data-field="${ CSS.escape( name ) }"]` );

	const setError = ( form, name, message ) => {
		const box = boxOf( form, name );
		if ( ! box ) {
			return null;
		}
		const inputs = box.querySelectorAll( 'input, select, textarea' );
		box.querySelector( '.openplug-form__error' ).textContent = message;
		inputs.forEach( ( input ) => ( message ? input.setAttribute( 'aria-invalid', 'true' ) : input.removeAttribute( 'aria-invalid' ) ) );
		return inputs[ 0 ];
	};

	const setStatus = ( form, state, message ) => {
		const status = form.querySelector( '.openplug-form__status' );
		status.dataset.state = state;
		status.textContent = message;
		status.style.whiteSpace = 'pre-line';
		return status;
	};

	const answers = ( form, name ) => {
		const box = boxOf( form, name );
		if ( ! box || box.hidden ) {
			return [];
		}
		return [ ...box.querySelectorAll( 'input, select, textarea' ) ]
			.filter( ( input ) => ! [ 'checkbox', 'radio' ].includes( input.type ) || input.checked )
			.map( ( input ) => input.value.trim() )
			.filter( Boolean );
	};

	// Shows the fields that depend on other answers. The hidden ones are disabled, so they are not sent.
	const arrange = ( form ) => {
		const first = ! ( 'ready' in form.dataset );
		if ( first ) {
			sign( form );
			restore( form );
		}
		const boxes = [ ...form.querySelectorAll( '[data-if]' ) ].filter( ( box ) => boxOf( form, box.dataset.if ) );
		// A field can depend on one that depends on another: again until nothing moves.
		for ( let i = 0, moved = true; moved && i <= boxes.length; i++ ) {
			moved = false;
			boxes.forEach( ( box ) => {
				const wanted = JSON.parse( box.dataset.is );
				const given = answers( form, box.dataset.if );
				const shown = wanted.length ? given.some( ( value ) => wanted.includes( value ) ) : given.length > 0;
				moved = moved || box.hidden === shown;
				box.hidden = ! shown;
				box.querySelectorAll( 'input, select, textarea' ).forEach( ( input ) => {
					input.disabled = ! shown;
					// Of several choices none is required by itself: the server asks for at least one.
					input.required = shown && 'required' in box.dataset && ! input.name.endsWith( '[]' ) && ! box.querySelector( '.openplug-form__sign' ) && ( 'must' in input.dataset || ! input.closest( '.openplug-form__parts' ) );
				} );
			} );
		}
		add( form );
		if ( form.dataset.flow ) {
			flows.has( form ) ? paint( form ) : build( form );
		}
		form.dataset.ready = '';
	};

	// Cents of a price, once or many times: the same sum as cents() of the site.
	const cents = ( price, times = 1 ) => Math.floor( Math.round( Number( price || 0 ) * 100 ) * times + 0.5 );
	// The total, while one chooses. What counts is worked out again by the site.
	const add = ( form ) => {
		form.querySelectorAll( '[data-openplug-total]' ).forEach( ( output ) => {
			let sum = cents( output.dataset.openplugTotal );
			form.querySelectorAll( '[data-field]:not([hidden]) :is(input[data-price], select)' ).forEach( ( input ) => {
				if ( input.disabled || input.closest( '[data-field][hidden]' ) ) {
					return;
				}
				if ( input.matches( 'select' ) ) {
					sum += cents( input.selectedOptions[ 0 ]?.dataset.price );
				} else if ( input.type === 'number' ) {
					sum += cents( input.dataset.price, Math.max( 0, Number( input.value ) || 0 ) );
				} else if ( input.checked ) {
					sum += cents( input.dataset.price );
				}
			} );
			output.dataset.sum = sum;
			sum /= 100;
			let text = sum.toFixed( 2 ) + ' ' + form.dataset.currency;
			try {
				text = new Intl.NumberFormat( document.documentElement.lang || undefined, { style: 'currency', currency: form.dataset.currency } ).format( sum );
			} catch ( error ) {
				// A language or a currency this browser does not know.
			}
			if ( output.textContent !== text ) {
				output.textContent = text;
			}
		} );
	};

	// Step by step. The fields of the other steps stay in the form, only out of sight.
	const flows = new WeakMap();
	const boxesIn = ( item ) => ( item.matches( '[data-field]' ) ? [ item ] : [ ...item.querySelectorAll( '[data-field]' ) ] );
	const make = ( tag, className, text = '' ) => Object.assign( document.createElement( tag ), { className, textContent: text } );
	const build = ( form ) => {
		const one = form.dataset.flow === 'one';
		const groups = [ { title: '', items: [] } ];
		let title = '';
		[ ...form.children ].forEach( ( item ) => {
			if ( item.matches( 'input, .openplug-form__trap, .openplug-form__status, .openplug-form__draft' ) ) {
				return;
			}
			let last = groups[ groups.length - 1 ];
			if ( item.matches( '.openplug-form__step' ) ) {
				title = item.textContent;
				item.dataset.away = 'always';
				if ( last.items.length ) {
					groups.push( { title, items: [] } );
				} else {
					last.title = title;
				}
				return;
			}
			// One question at a time: what comes before a question goes with it, and so do the consents after it.
			const asks = item.querySelector( ':scope > .openplug-form__choice, :scope > output' ) ? [] : boxesIn( item );
			if ( one && asks.length && last.items.some( ( other ) => boxesIn( other ).length ) ) {
				last = { title, items: [] };
				groups.push( last );
			}
			last.items.push( item );
		} );
		const button = form.querySelector( '[type="submit"]' );
		const words = JSON.parse( form.dataset.words );
		const flow = { groups: groups.filter( ( group ) => group.items.length ), at: 0, words };
		flow.top = make( 'div', 'openplug-form__progress' );
		flow.where = make( 'p', 'openplug-form__where' );
		flow.where.tabIndex = -1;
		flow.where.setAttribute( 'aria-live', 'polite' );
		flow.bar = make( 'progress', '' );
		flow.bar.setAttribute( 'aria-hidden', 'true' );
		flow.top.append( flow.where, flow.bar );
		flow.nav = make( 'div', 'openplug-form__moves' );
		flow.back = make( 'button', 'openplug-form__back', words.back );
		flow.next = make( 'button', button.className, words.next );
		flow.next.style.cssText = button.style.cssText;
		flow.back.type = flow.next.type = 'button';
		flow.back.addEventListener( 'click', () => move( form, -1 ) );
		flow.next.addEventListener( 'click', () => move( form, 1 ) );
		flow.nav.append( flow.back, flow.next );
		form.prepend( flow.top );
		form.querySelector( '.openplug-form__status' ).before( flow.nav );
		// The browser cannot point at a field that is out of sight: each step is checked here.
		form.noValidate = true;
		flows.set( form, flow );
		paint( form );
	};
	// Those with something to ask, or only something to say.
	const steps = ( flow ) => flow.groups.filter( ( { items } ) => {
		const boxes = items.flatMap( boxesIn );
		return ! boxes.length || boxes.some( ( box ) => ! box.hidden ) || items.some( ( item ) => item.querySelector( '[type="submit"]' ) );
	} );
	const paint = ( form ) => {
		const flow = flows.get( form );
		const all = steps( flow );
		flow.at = Math.max( 0, Math.min( flow.at, all.length - 1 ) );
		const now = all[ flow.at ];
		flow.groups.forEach( ( group ) => group.items.forEach( ( item ) => item.toggleAttribute( 'data-away', group !== now ) ) );
		const text = flow.words.step.replace( '%1$s', flow.at + 1 ).replace( '%2$s', all.length ) + ( now.title ? ` · ${ now.title }` : '' );
		if ( flow.where.textContent !== text ) {
			flow.where.textContent = text;
		}
		flow.bar.max = all.length;
		flow.bar.value = flow.at + 1;
		flow.top.hidden = all.length < 2;
		flow.back.hidden = flow.at === 0;
		flow.next.hidden = flow.at === all.length - 1;
		flow.nav.hidden = all.length < 2;
	};
	const check = ( form, items ) => {
		let first = null;
		items.flatMap( boxesIn ).filter( ( box ) => ! box.hidden && ! box.closest( '[hidden]' ) ).forEach( ( box ) => {
			const wrong = [ ...box.querySelectorAll( 'input, select, textarea' ) ].find( ( input ) => ! input.disabled && ! input.checkValidity() );
			const message = wrong ? wrong.validationMessage : ( box.dataset.need && ! answers( form, box.dataset.field ).length ? box.dataset.need : '' );
			if ( message ) {
				const input = setError( form, box.dataset.field, message );
				first = first || wrong || input;
			}
		} );
		return first;
	};
	const move = ( form, by ) => {
		const flow = flows.get( form );
		const now = steps( flow )[ flow.at ];
		const wrong = by > 0 ? check( form, now.items ) : null;
		if ( wrong ) {
			focusOn( wrong );
			return;
		}
		flow.at += by;
		paint( form );
		remember( form );
		const first = form.dataset.flow === 'one' && steps( flow )[ flow.at ].items.flatMap( boxesIn ).filter( ( box ) => ! box.hidden ).map( ( box ) => box.querySelector( 'input:not([type="hidden"]), select, textarea' ) ).find( Boolean );
		( first || flow.where ).focus( { preventScroll: true } );
		flow.top.scrollIntoView( { block: 'nearest' } );
	};
	// The hidden part of a signature cannot be focused: the box for the name can.
	const focusOn = ( input ) => ( input.type === 'hidden' ? input.closest( '[data-field]' ).querySelector( 'input:not([type="hidden"])' ) || input : input ).focus();
	const reveal = ( form, input ) => {
		const flow = flows.get( form );
		const place = flow && input ? steps( flow ).findIndex( ( { items } ) => items.some( ( item ) => item.contains( input ) ) ) : -1;
		if ( place >= 0 ) {
			flow.at = place;
			paint( form );
		}
	};

	// What is being written, kept only in this browser and for three days. Never files, signatures and consents.
	const DAYS = 3 * 24 * 60 * 60 * 1000;
	const keyOf = ( form ) => `openplug-forms-${ form.dataset.draft }`;
	const kept = ( form ) => [ ...form.elements ].filter( ( input ) => input.name.startsWith( 'fields[' ) && ! [ 'file', 'hidden', 'password' ].includes( input.type ) && ! input.closest( '[data-field]' )?.querySelector( ':scope > .openplug-form__choice, .openplug-form__sign' ) );
	const timers = new WeakMap();
	const remember = ( form ) => {
		if ( ! form.dataset.draft ) {
			return;
		}
		clearTimeout( timers.get( form ) );
		timers.set( form, setTimeout( () => {
			const values = kept( form ).filter( ( input ) => ( [ 'checkbox', 'radio' ].includes( input.type ) ? input.checked : input.value ) ).map( ( input ) => [ input.name, input.value ] );
			try {
				localStorage.setItem( keyOf( form ), JSON.stringify( { when: Date.now(), version: form.elements.opform_version.value, at: flows.get( form )?.at || 0, values } ) );
			} catch ( error ) {
				// No room, or not allowed: the form works all the same.
			}
		}, 400 ) );
	};
	const forget = ( form ) => {
		clearTimeout( timers.get( form ) );
		try {
			form.dataset.draft && localStorage.removeItem( keyOf( form ) );
		} catch ( error ) {
			// Not allowed: then there is nothing to forget.
		}
		form.querySelector( '.openplug-form__draft' )?.remove();
	};
	const restore = ( form ) => {
		let draft = null;
		try {
			draft = form.dataset.draft && JSON.parse( localStorage.getItem( keyOf( form ) ) );
		} catch ( error ) {
			return;
		}
		if ( ! draft || ! Array.isArray( draft.values ) || ! draft.values.length ) {
			return;
		}
		if ( Date.now() - draft.when > DAYS || draft.version !== form.elements.opform_version.value ) {
			forget( form );
			return;
		}
		kept( form ).forEach( ( input ) => {
			const mine = draft.values.filter( ( [ name ] ) => name === input.name ).map( ( [ , value ] ) => value );
			if ( [ 'checkbox', 'radio' ].includes( input.type ) ) {
				input.checked = mine.includes( input.value );
			} else if ( mine.length ) {
				input.value = mine[ 0 ];
			}
		} );
		const note = make( 'p', 'openplug-form__draft', form.dataset.kept + ' ' );
		const again = make( 'button', 'openplug-form__back', form.dataset.forget );
		again.type = 'button';
		again.addEventListener( 'click', () => {
			forget( form );
			form.reset();
		} );
		note.append( again );
		form.prepend( note );
	};

	// Signing with a finger, a pen or the mouse. With the keyboard one types the name.
	const sign = ( form ) => form.querySelectorAll( '.openplug-form__sign[hidden]' ).forEach( ( pad ) => {
		const canvas = pad.querySelector( 'canvas' );
		const value = pad.querySelector( 'input' );
		const typed = pad.parentElement.querySelector( '[data-or]' );
		const pen = canvas.getContext( '2d' );
		if ( ! pen ) {
			return;
		}
		let last = null;
		// Always the same size inside, whatever the width of the screen.
		canvas.width = 1000;
		canvas.height = 300;
		Object.assign( pen, { lineWidth: 5, lineCap: 'round', lineJoin: 'round', strokeStyle: '#111' } );
		const at = ( event ) => {
			const { left, top, width, height } = canvas.getBoundingClientRect();
			return [ ( event.clientX - left ) * canvas.width / width, ( event.clientY - top ) * canvas.height / height ];
		};
		const line = ( to ) => {
			pen.beginPath();
			pen.moveTo( ...last );
			pen.lineTo( ...to );
			pen.stroke();
			last = to;
		};
		canvas.addEventListener( 'pointerdown', ( event ) => {
			event.preventDefault();
			canvas.setPointerCapture( event.pointerId );
			last = at( event );
			line( [ last[ 0 ] + 0.1, last[ 1 ] ] );
		} );
		canvas.addEventListener( 'pointermove', ( event ) => last && line( at( event ) ) );
		const stop = () => {
			if ( last ) {
				last = null;
				value.value = canvas.toDataURL( 'image/png' );
				value.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			}
		};
		canvas.addEventListener( 'pointerup', stop );
		canvas.addEventListener( 'pointercancel', stop );
		pad.wipe = () => {
			pen.clearRect( 0, 0, canvas.width, canvas.height );
			value.value = '';
		};
		pad.querySelector( 'button' ).addEventListener( 'click', pad.wipe );
		typed.placeholder = typed.dataset.or;
		pad.hidden = false;
	} );

	// The files one has chosen, with their pictures. Choosing again adds to them, up to what the field takes.
	const chosen = new WeakMap();
	const showFiles = ( input, files ) => {
		const box = input.closest( '[data-field]' );
		let list = box.querySelector( '.openplug-form__files' );
		list?.querySelectorAll( 'img' ).forEach( ( image ) => URL.revokeObjectURL( image.src ) );
		if ( ! list ) {
			list = make( 'ul', 'openplug-form__files' );
			input.after( list );
		}
		list.replaceChildren( ...files.map( ( file, place ) => {
			const item = make( 'li', '' );
			if ( /^image\/(jpeg|png|gif|webp)$/.test( file.type ) ) {
				const image = make( 'img', '' );
				image.alt = '';
				image.src = URL.createObjectURL( file );
				item.append( image );
			}
			const drop = make( 'button', '', '×' );
			drop.type = 'button';
			drop.setAttribute( 'aria-label', `${ input.dataset.remove }: ${ file.name }` );
			drop.addEventListener( 'click', () => {
				keepFiles( input, files.filter( ( other, i ) => i !== place ) );
				setError( input.form, box.dataset.field, '' );
				input.focus();
			} );
			item.append( make( 'span', '', file.name ), drop );
			return item;
		} ) );
	};
	const keepFiles = ( input, files ) => {
		const bag = new DataTransfer();
		files.forEach( ( file ) => bag.items.add( file ) );
		input.files = bag.files;
		chosen.set( input, files );
		showFiles( input, files );
	};
	const addFiles = ( input ) => {
		const most = Number( input.dataset.most ) || 1;
		const before = most > 1 ? chosen.get( input ) || [] : [];
		const files = [ ...before, ...[ ...input.files ].filter( ( file ) => ! before.some( ( old ) => old.name === file.name && old.size === file.size ) ) ];
		keepFiles( input, files.slice( 0, most ) );
		if ( files.length > most ) {
			setError( input.form, input.closest( '[data-field]' ).dataset.field, input.dataset.many );
		}
	};

	const arrangeAll = ( which ) => document.querySelectorAll( which ).forEach( arrange );
	arrangeAll( FORM );
	new MutationObserver( () => arrangeAll( `${ FORM }:not([data-ready])` ) ).observe( document.documentElement, { childList: true, subtree: true } );
	// The browser may put back old answers when people return to the page.
	window.addEventListener( 'pageshow', () => arrangeAll( FORM ) );

	const hidden = ( form, name ) => {
		let input = form.elements[ name ];
		if ( ! input ) {
			input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = name;
			form.append( input );
		}
		return input;
	};
	// A mark for each message, so that one sent twice is received once.
	const mark = ( form ) => {
		const input = hidden( form, 'once' );
		// How many files should arrive, and the totals one has read: the site says it if something is not the same.
		hidden( form, 'opform_files' ).value = [ ...form.querySelectorAll( 'input[type="file"]:enabled' ) ].reduce( ( sum, files ) => sum + files.files.length, 0 );
		form.querySelectorAll( '[data-field]:not([hidden]) > [data-openplug-total]' ).forEach( ( output ) => ( hidden( form, `opform_seen[${ output.parentElement.dataset.field }]` ).value = output.dataset.sum ) );
		input.value = input.value || [ ...crypto.getRandomValues( new Uint8Array( 16 ) ) ].map( ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
	};

	const fail = ( form, errors, message ) => {
		const inputs = Object.entries( errors ).map( ( [ name, text ] ) => setError( form, name, text ) );
		const status = setStatus( form, 'error', message );
		const first = inputs.find( Boolean );
		reveal( form, first );
		focusOn( first || status );
	};

	const send = async ( form ) => {
		const button = form.querySelector( '[type="submit"]' );
		if ( button.getAttribute( 'aria-disabled' ) === 'true' ) {
			return;
		}
		form.elements.seconds.value = ( ( Date.now() - start ) / 1000 ).toFixed( 1 );
		mark( form );
		form.querySelectorAll( '[data-field]' ).forEach( ( box ) => setError( form, box.dataset.field, '' ) );
		setStatus( form, '', '' );

		// A file over the limit is not worth the wait.
		const large = [ ...form.querySelectorAll( 'input[type="file"][data-large]' ) ].filter( ( input ) => ! input.disabled && [ ...input.files ].some( ( file ) => file.size > Number( input.dataset.size ) ) );
		if ( large.length ) {
			fail( form, Object.fromEntries( large.map( ( input ) => [ input.closest( '[data-field]' ).dataset.field, input.dataset.large ] ) ), large[ 0 ].dataset.large );
			return;
		}

		button.setAttribute( 'aria-disabled', 'true' );
		form.setAttribute( 'aria-busy', 'true' );
		let answer = null;
		let arrived = true;
		try {
			const response = await fetch( form.action, { method: 'POST', body: new FormData( form ), headers: { Accept: 'application/json' } } ).catch( ( error ) => {
				arrived = false;
				throw error;
			} );
			answer = await response.json();
		} catch ( error ) {
			answer = null;
		}
		button.removeAttribute( 'aria-disabled' );
		form.removeAttribute( 'aria-busy' );

		if ( ! answer || typeof answer.ok !== 'boolean' ) {
			if ( form.dataset.lost && ( ! arrived || answer ) ) {
				// No connection, or an error of the site: what was typed stays here, to try again.
				fail( form, {}, form.dataset.lost );
				return;
			}
			// The server did not answer as expected: let the browser send the form itself.
			form.submit();
			return;
		}
		if ( ! answer.ok ) {
			fail( form, answer.errors, answer.message );
			return;
		}
		form.elements.once.value = '';
		forget( form );
		// For analytics: document.addEventListener( 'openplug-forms:sent', … ).
		form.dispatchEvent( new CustomEvent( 'openplug-forms:sent', { bubbles: true, detail: { form: Number( form.elements.form.value ) } } ) );
		if ( answer.redirect ) {
			window.location.href = answer.redirect;
			return;
		}
		form.reset();
		setStatus( form, 'ok', answer.message ).focus();
	};

	const formOf = ( event ) => ( event.target instanceof Element ? event.target.closest( FORM ) : null );
	document.addEventListener( 'input', ( event ) => {
		const form = formOf( event );
		const box = form && event.target.closest( '[data-field]' );
		if ( box ) {
			setError( form, box.dataset.field, '' );
			arrange( form );
			remember( form );
		}
	} );
	document.addEventListener( 'change', ( event ) => {
		const form = formOf( event );
		if ( form ) {
			event.target.matches( 'input[type="file"]' ) && addFiles( event.target );
			arrange( form );
			remember( form );
		}
	} );
	document.addEventListener( 'reset', ( event ) => {
		const form = formOf( event );
		if ( form ) {
			form.querySelectorAll( '.openplug-form__sign' ).forEach( ( pad ) => pad.wipe?.() );
			form.querySelectorAll( '.openplug-form__files' ).forEach( ( list ) => list.replaceChildren() );
			form.querySelectorAll( 'input[type="file"]' ).forEach( ( input ) => chosen.delete( input ) );
			if ( flows.has( form ) ) {
				flows.get( form ).at = 0;
			}
			setTimeout( () => arrange( form ) );
		}
	} );
	// The preview in the editor asks for the step of the field being changed.
	document.addEventListener( 'openplug-forms:show', ( event ) => {
		const form = formOf( event );
		form && reveal( form, event.target );
	} );
	document.addEventListener( 'submit', ( event ) => {
		const form = formOf( event );
		if ( form && ! event.defaultPrevented ) {
			event.preventDefault();
			const flow = flows.get( form );
			if ( flow && flow.at < steps( flow ).length - 1 ) {
				move( form, 1 ); // Enter, in a step that is not the last.
				return;
			}
			const wrong = flow && check( form, steps( flow ).flatMap( ( { items } ) => items ) );
			if ( wrong ) {
				reveal( form, wrong );
				focusOn( wrong );
				return;
			}
			send( form );
		}
	} );
} )();
