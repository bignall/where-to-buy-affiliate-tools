/* Where to Buy Affiliate Tools: the Images box on the item editor. */
( function ( $ ) {
	const data = window.wtbpImages;
	const box = document.querySelector( '.wtbp-images' );
	if ( ! data || ! box ) {
		return;
	}
	const text = data.text;
	const primaryWas = String( box.dataset.primary || '0' );
	let counter = 0;

	function el( tag, attrs = {}, children = [] ) {
		const node = document.createElement( tag );
		Object.entries( attrs ).forEach( ( [ key, value ] ) => {
			if ( 'text' === key ) {
				node.textContent = value;
			} else if ( value !== false && value !== null && value !== undefined ) {
				node.setAttribute( key, true === value ? '' : value );
			}
		} );
		children.forEach( ( child ) => child && node.appendChild( child ) );
		return node;
	}

	function fits( role, width, height ) {
		if ( 'exact' === role.rule ) {
			return width === role.width && height === role.height;
		}
		if ( 'min' === role.rule ) {
			return width >= role.width && height >= role.height;
		}
		return true;
	}

	function hidden( name, value ) {
		return el( 'input', { type: 'hidden', name, value: String( value ) } );
	}

	box.textContent = '';
	box.appendChild( hidden( 'wtbp_images[present]', 1 ) );
	box.appendChild( hidden( 'wtbp_images[primary_was]', primaryWas ) );

	const list = el( 'ul', { class: 'wtbp-images__list' } );
	const empty = el( 'p', { class: 'wtbp-images__empty description', text: text.empty } );
	const add = el( 'button', { type: 'button', class: 'button wtbp-images__add', text: text.add } );
	box.append( list, empty, el( 'p', {}, [ add ] ) );

	function card( image ) {
		const i = counter++;
		const base = 'wtbp_images[items][' + i + ']';
		const width = Number( image.width ) || 0;
		const height = Number( image.height ) || 0;
		const has = image.roles || [];

		const roles = el( 'fieldset', { class: 'wtbp-img__roles' }, [ el( 'legend', { class: 'screen-reader-text', text: text.rolesLabel } ) ] );
		data.roles.forEach( ( role ) => {
			const ok = fits( role, width, height );
			const primary = 'primary' === role.id;
			const checked = has.includes( role.id );
			const input = primary
				? el( 'input', { type: 'radio', name: 'wtbp_images[primary]', value: String( image.id ), checked } )
				: el( 'input', { type: 'checkbox', name: base + '[roles][]', value: role.id, checked } );
			// A role the image doesn't fit can't be ticked; one it already has stays ticked but is flagged.
			input.disabled = ! ok && ! checked;
			const label = el( 'label', { class: 'wtbp-img__role' + ( ok ? '' : ' wtbp-img__role--nofit' ), title: role.size ? text.needs.replace( '%s', role.size ) : null }, [
				input,
				document.createTextNode( ' ' + role.name ),
			] );
			if ( role.size ) {
				label.appendChild( el( 'span', { class: 'wtbp-img__need', text: role.size } ) );
			}
			if ( ! ok && checked ) {
				label.appendChild( el( 'span', { class: 'wtbp-img__warn', text: text.noFit } ) );
			}
			roles.appendChild( label );
		} );

		const remove = el( 'button', { type: 'button', class: 'button-link button-link-delete wtbp-img__remove', 'aria-label': text.removeLabel, text: text.remove } );
		const size = width > 0 ? width + ' × ' + height : text.unknown;

		return el( 'li', { class: 'wtbp-img', 'data-id': String( image.id ) }, [
			hidden( base + '[id]', image.id ),
			el( 'span', { class: 'wtbp-img__handle', title: text.drag, 'aria-hidden': 'true' } ),
			el( 'img', { class: 'wtbp-img__thumb', src: image.url, alt: image.alt || '' } ),
			el( 'div', { class: 'wtbp-img__body' }, [
				el( 'p', { class: 'wtbp-img__file' }, [ el( 'strong', { text: image.filename || '' } ), document.createTextNode( ' ' + size ) ] ),
				roles,
				remove,
			] ),
		] );
	}

	function refresh() {
		empty.hidden = list.children.length > 0;
	}

	data.images.forEach( ( image ) => list.appendChild( card( image ) ) );
	refresh();

	$( list ).sortable( { handle: '.wtbp-img__handle, .wtbp-img__thumb', items: '> .wtbp-img', placeholder: 'wtbp-img wtbp-img--placeholder', forcePlaceholderSize: true } );

	list.addEventListener( 'click', ( event ) => {
		if ( event.target.matches( '.wtbp-img__remove' ) ) {
			event.target.closest( '.wtbp-img' ).remove();
			refresh();
		}
	} );

	let frame = null;
	add.addEventListener( 'click', () => {
		if ( ! frame ) {
			frame = wp.media( { title: text.frameTitle, multiple: 'add', library: { type: 'image' }, button: { text: text.add } } );
			frame.on( 'select', () => {
				frame.state().get( 'selection' ).each( ( attachment ) => {
					const a = attachment.toJSON();
					if ( list.querySelector( '.wtbp-img[data-id="' + a.id + '"]' ) ) {
						return; // Already on this item.
					}
					const thumb = ( a.sizes && ( a.sizes.medium || a.sizes.thumbnail || a.sizes.full ) ) || { url: a.url };
					list.appendChild(
						card( { id: a.id, url: thumb.url, width: a.width, height: a.height, filename: a.filename, alt: a.alt, roles: [] } )
					);
				} );
				refresh();
			} );
		}
		frame.open();
	} );
} )( jQuery );
