/**
 * The page of the forms: previews as tall as what they show, on a computer or on a phone.
 */
( () => {
	// Previews and emails come from this site, so their height can be read. On a computer a form is as wide as
	// it is on a page, only smaller: in a narrow column it would look like on a phone.
	const WIDE = 720;
	const fit = ( frame ) => {
		const page = frame.contentDocument;
		if ( ! page || ! page.body ) {
			return;
		}
		const content = page.getElementById( 'opforms-preview' ) || page.body;
		const room = frame.parentElement.clientWidth - 2 * parseFloat( getComputedStyle( frame.parentElement ).paddingLeft );
		const scale = frame.matches( '[data-opforms-frame]:not(.is-phone)' ) && room < WIDE ? room / WIDE : 1;
		frame.style.width = scale < 1 ? WIDE + 'px' : '';
		frame.style.transform = scale < 1 ? `scale(${ scale })` : '';
		frame.style.transformOrigin = document.dir === 'rtl' ? '100% 0' : '0 0';
		const height = Math.min( 2400, Math.max( 160, Math.ceil( content.getBoundingClientRect().height ) + 2 ) );
		frame.style.height = height + 'px';
		frame.style.marginBottom = scale < 1 ? Math.round( height * ( scale - 1 ) ) + 'px' : '';
		if ( ! frame.opformsWatch ) {
			frame.opformsWatch = new ResizeObserver( () => fit( frame ) );
			frame.opformsWatch.observe( frame.parentElement );
		}
		if ( frame.opformsPage !== page ) {
			frame.opformsPage = page;
			new page.defaultView.ResizeObserver( () => fit( frame ) ).observe( content );
		}
	};
	document.querySelectorAll( 'iframe[data-opforms-frame], iframe.opforms-mail' ).forEach( ( frame ) => {
		frame.addEventListener( 'load', () => fit( frame ) );
		if ( frame.contentDocument && frame.contentDocument.readyState === 'complete' && frame.contentDocument.body && frame.contentDocument.body.childElementCount ) {
			fit( frame );
		}
	} );

	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '[data-opforms-size]' );
		if ( button ) {
			const panel = button.closest( '.opforms-preview' );
			const frame = panel.querySelector( 'iframe' );
			frame.classList.toggle( 'is-phone', button.dataset.opformsSize !== '' );
			fit( frame );
			panel.querySelectorAll( '[data-opforms-size]' ).forEach( ( one ) => one.setAttribute( 'aria-pressed', one === button ) );
		}
	} );

	// On a phone, first as on a phone.
	if ( window.innerWidth < 600 ) {
		document.querySelectorAll( '[data-opforms-size="390"]' ).forEach( ( button ) => button.click() );
	}

	// Ready-made forms with the words one writes, in their name or in their fields.
	const search = document.getElementById( 'opforms-search' );
	if ( search ) {
		const bare = ( text ) => text.toLowerCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
		const cards = [ ...document.querySelectorAll( '.opforms-ready > li' ) ].map( ( card ) => [ card, bare( card.dataset.words ) ] );
		search.addEventListener( 'input', () => {
			const words = bare( search.value ).split( /\s+/ ).filter( Boolean );
			cards.forEach( ( [ card, text ] ) => ( card.hidden = ! words.every( ( word ) => text.includes( word ) ) ) );
			document.querySelectorAll( '.opforms-ready' ).forEach( ( list ) => ( list.hidden = list.previousElementSibling.hidden = ! list.querySelector( 'li:not([hidden])' ) ) );
			document.querySelector( '.opforms-nothing' ).hidden = cards.some( ( [ card ] ) => ! card.hidden );
		} );
	}

	// Choosing a form shows its messages.
	document.querySelectorAll( '[data-opforms-go]' ).forEach( ( list ) => list.addEventListener( 'change', () => list.form.submit() ) );

	// The look of the email follows the switch, before it is saved.
	const tidy = document.querySelector( 'input[type="checkbox"][name="openplug_forms[tidy]"]' );
	const mails = document.querySelectorAll( '.openplug-preview .opforms-mail' );
	if ( tidy && mails.length === 2 ) {
		const show = () => mails.forEach( ( mail ) => ( mail.hidden = mail.matches( 'iframe' ) !== tidy.checked ) );
		tidy.addEventListener( 'change', show );
		tidy.form.addEventListener( 'reset', () => setTimeout( show ) );
	}

	// So does the logo, and a picture that mail programs cannot show is told while the person is there.
	const logo = document.querySelector( 'input[name="openplug_forms[logo]"]' );
	if ( logo ) {
		const usual = window.openplugFormsLogo;
		const cell = logo.closest( 'td' );
		const help = cell.querySelector( '.description' );
		const image = cell.querySelector( '.openplug-image-look' );
		const drop = cell.querySelector( '[data-openplug-remove]' );
		const first = { id: logo.value, look: [ ...image.childNodes ], address: cell.querySelector( 'img' )?.src || '', wrong: help?.querySelector( '[data-opforms-wrong]' )?.textContent || '' };
		const change = () => {
			const picture = logo.value && logo.value !== first.id ? window.wp?.media?.attachment( Number( logo.value ) )?.toJSON() : null;
			const wrong = logo.value === first.id ? first.wrong : ( picture && ! usual.kinds.includes( picture.mime ) ? usual.wrong : '' );
			const address = wrong || ! logo.value ? usual.usual : ( picture ? ( picture.sizes?.medium || picture ).url : first.address );
			help?.querySelectorAll( '[data-opforms-wrong], [data-opforms-wrong] + br' ).forEach( ( old ) => old.remove() );
			if ( wrong && help ) {
				const text = document.createElement( 'span' );
				Object.assign( text, { className: 'openplug-wrong', textContent: wrong } );
				text.dataset.opformsWrong = '';
				text.setAttribute( 'role', 'alert' );
				help.prepend( text, document.createElement( 'br' ) );
			}
			const top = document.querySelector( '.openplug-preview iframe.opforms-mail' )?.contentDocument?.querySelector( 'table table td' );
			if ( top ) {
				const look = top.ownerDocument.createElement( address ? 'img' : 'strong' );
				look.style.cssText = address ? 'display:block;width:auto;height:auto;max-width:200px;max-height:64px;border:0' : 'font-size:18px;color:#1e1e1e';
				Object.assign( look, address ? { src: address, alt: usual.site } : { textContent: usual.site } );
				top.replaceChildren( look );
			}
		};
		logo.addEventListener( 'input', change );
		// "Discard": the browser does not take a hidden field back by itself.
		logo.form.addEventListener( 'reset', () => {
			logo.value = first.id;
			image.replaceChildren( ...first.look );
			drop.hidden = ! first.id;
			change();
		} );
	}

	// What happened to a test is what one wants to read now.
	const result = document.getElementById( 'opforms-result' );
	if ( result ) {
		result.focus( { preventScroll: true } );
		result.scrollIntoView( { block: 'start' } );
	}
} )();
