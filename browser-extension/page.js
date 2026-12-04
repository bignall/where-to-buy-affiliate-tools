/*
 * Functions the side panel runs inside the page you're on (chrome.scripting.executeScript).
 * Each must be self-contained: it's copied into the page, without anything else from this file.
 */

/** Read what the page says about itself: title, description and product images. */
function wtbReadPage() {
	const meta = ( ...names ) => {
		for ( const name of names ) {
			const el = document.querySelector( `meta[property="${ name }"], meta[name="${ name }"]` );
			if ( el && el.content && el.content.trim() ) {
				return el.content.trim();
			}
		}
		return '';
	};
	const abs = ( url ) => {
		try {
			return new URL( url, document.baseURI ).href;
		} catch ( e ) {
			return '';
		}
	};

	// Structured product data (JSON-LD), which many shops include.
	let product = null;
	const visit = ( node ) => {
		if ( ! node || product ) {
			return;
		}
		if ( Array.isArray( node ) ) {
			node.forEach( visit );
			return;
		}
		if ( typeof node === 'object' ) {
			const type = [].concat( node[ '@type' ] || [] );
			if ( type.includes( 'Product' ) ) {
				product = node;
				return;
			}
			visit( node[ '@graph' ] );
		}
	};
	document.querySelectorAll( 'script[type="application/ld+json"]' ).forEach( ( s ) => {
		try {
			visit( JSON.parse( s.textContent ) );
		} catch ( e ) {
			// Not valid JSON: skip it.
		}
	} );

	const h1 = document.querySelector( 'h1' );
	const title = ( product && product.name ) || meta( 'og:title', 'twitter:title' ) || ( h1 && h1.innerText.trim() ) || document.title;
	const description = ( product && typeof product.description === 'string' && product.description ) || meta( 'og:description', 'twitter:description', 'description' );

	const images = [];
	const seen = new Set();
	const add = ( url, width = 0, height = 0, alt = '' ) => {
		url = typeof url === 'string' && url.trim() ? abs( url.trim() ) : '';
		if ( url && /^https?:/.test( url ) && ! seen.has( url ) ) {
			seen.add( url );
			images.push( { url, width, height, alt } );
		}
	};
	if ( product && product.image ) {
		[].concat( product.image ).forEach( ( img ) => add( typeof img === 'string' ? img : img && ( img.url || img.contentUrl ) ) );
	}
	add( meta( 'og:image:secure_url', 'og:image' ) );
	add( meta( 'twitter:image', 'twitter:image:src' ) );
	// Large images shown on the page, biggest first.
	[ ...document.images ]
		.filter( ( img ) => img.naturalWidth >= 200 && img.naturalHeight >= 200 && img.currentSrc )
		.sort( ( a, b ) => b.naturalWidth * b.naturalHeight - a.naturalWidth * a.naturalHeight )
		.slice( 0, 15 )
		.forEach( ( img ) => add( img.currentSrc, img.naturalWidth, img.naturalHeight, img.alt || '' ) );

	const canonical = document.querySelector( 'link[rel="canonical"]' );
	return {
		url: location.href,
		canonical: canonical ? abs( canonical.href ) : '',
		title: ( title || '' ).trim(),
		description: ( description || '' ).trim(),
		images,
	};
}

/**
 * Pick mode: highlight what's under the pointer; a click sends its text, or its image, to the
 * side panel. Escape (or picking) ends it.
 */
function wtbPick( field ) {
	if ( window.__wtbPickStop ) {
		window.__wtbPickStop();
	}
	const wantImage = field === 'image';
	const box = document.createElement( 'div' );
	const tip = document.createElement( 'div' );
	box.style.cssText = 'position:fixed;z-index:2147483647;pointer-events:none;border:2px solid #2271b1;background:rgba(34,113,177,.12);border-radius:3px;transition:all .05s;display:none';
	tip.style.cssText = 'position:fixed;z-index:2147483647;left:50%;top:12px;transform:translateX(-50%);padding:6px 12px;border-radius:4px;background:#1d2327;color:#fff;font:13px/1.4 -apple-system,BlinkMacSystemFont,sans-serif;pointer-events:none';
	tip.textContent = wantImage ? 'Click an image to add it · Esc to stop' : 'Click the text to use · Esc to stop';
	document.documentElement.append( box, tip );

	const imageOf = ( el ) => {
		for ( let n = el; n && n !== document.documentElement; n = n.parentElement ) {
			if ( n.tagName === 'IMG' && n.currentSrc ) {
				return { url: n.currentSrc, width: n.naturalWidth, height: n.naturalHeight, alt: n.alt || '' };
			}
			const bg = getComputedStyle( n ).backgroundImage;
			const m = bg && bg.match( /url\(["']?(.+?)["']?\)/ );
			if ( m ) {
				return { url: new URL( m[ 1 ], document.baseURI ).href, width: 0, height: 0, alt: '' };
			}
			if ( n.tagName === 'PICTURE' || n.tagName === 'A' || n.tagName === 'FIGURE' ) {
				const img = n.querySelector( 'img' );
				if ( img && img.currentSrc ) {
					return { url: img.currentSrc, width: img.naturalWidth, height: img.naturalHeight, alt: img.alt || '' };
				}
			}
		}
		return null;
	};
	const target = ( el ) => {
		if ( ! wantImage ) {
			return el;
		}
		for ( let n = el; n && n !== document.documentElement; n = n.parentElement ) {
			if ( imageOf( n ) ) {
				return n;
			}
		}
		return null;
	};

	let current = null;
	const move = ( e ) => {
		current = target( e.target );
		if ( ! current ) {
			box.style.display = 'none';
			return;
		}
		const r = current.getBoundingClientRect();
		Object.assign( box.style, { display: 'block', left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px' } );
	};
	const click = ( e ) => {
		if ( ! current ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		const message = { wtbPicked: field };
		if ( wantImage ) {
			message.image = imageOf( current );
		} else {
			const selected = String( window.getSelection() || '' ).trim();
			message.text = selected || current.innerText.trim();
		}
		stop();
		chrome.runtime.sendMessage( message );
	};
	const key = ( e ) => {
		if ( e.key === 'Escape' ) {
			stop();
			chrome.runtime.sendMessage( { wtbPicked: field, cancelled: true } );
		}
	};
	const stop = () => {
		document.removeEventListener( 'mousemove', move, true );
		document.removeEventListener( 'click', click, true );
		document.removeEventListener( 'keydown', key, true );
		box.remove();
		tip.remove();
		window.__wtbPickStop = null;
	};
	window.__wtbPickStop = stop;
	document.addEventListener( 'mousemove', move, true );
	document.addEventListener( 'click', click, true );
	document.addEventListener( 'keydown', key, true );
}

/** End pick mode, if it's on. */
function wtbStopPick() {
	if ( window.__wtbPickStop ) {
		window.__wtbPickStop();
	}
}
