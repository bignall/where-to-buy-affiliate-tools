/* Where to Buy side panel: collect an item from the page, then send it to the site. */
const $ = ( id ) => document.getElementById( id );

let setup = null; // From the site: stores, categories, roles…
let state = blank();

function blank() {
	return {
		title: '',
		description: '',
		notes: '',
		linkMode: 'url',
		url: '',
		alc: null, // { id, title, cloaked, store }
		store: '',
		storeChosen: false, // Picked by hand, so don't change it automatically.
		categories: [],
		newCategories: '',
		images: [], // { url, width, height, alt, use, roles: [], primary }
		sourceUrl: '',
	};
}

async function save() {
	await chrome.storage.session.set( { wtbDraft: state } );
}

function setStatus( id, message, kind ) {
	$( id ).textContent = message;
	$( id ).className = kind || '';
}

function el( tag, attrs = {}, children = [] ) {
	const node = document.createElement( tag );
	for ( const [ key, value ] of Object.entries( attrs ) ) {
		if ( key === 'text' ) {
			node.textContent = value;
		} else if ( key.startsWith( 'on' ) ) {
			node.addEventListener( key.slice( 2 ), value );
		} else if ( value === true ) {
			node.setAttribute( key, '' );
		} else if ( value !== false && value != null ) {
			node.setAttribute( key, value );
		}
	}
	children.forEach( ( c ) => c != null && node.append( c ) );
	return node;
}

/* ---------- Rules shared with the plugin ---------- */

function fits( role, width, height ) {
	if ( role.rule === 'exact' ) {
		return width === role.width && height === role.height;
	}
	if ( role.rule === 'min' ) {
		return width >= role.width && height >= role.height;
	}
	return true;
}

function matchStore( url ) {
	let host = '';
	try {
		host = new URL( url ).hostname.toLowerCase();
	} catch ( e ) {
		return '';
	}
	let best = '';
	let len = 0;
	for ( const store of setup.stores ) {
		for ( let domain of store.domains.toLowerCase().split( /[\s,]+/ ) ) {
			domain = domain.replace( /^https?:\/\//, '' ).replace( /^\.+/, '' );
			if ( domain && ( host === domain || host.endsWith( '.' + domain ) ) && domain.length > len ) {
				best = store.id;
				len = domain.length;
			}
		}
	}
	return best;
}

function isAmazonImage( url ) {
	try {
		return /(^|\.)(amazon\.[a-z.]+|media-amazon\.com|ssl-images-amazon\.com|images-amazon\.com|amzn\.(to|com))$/.test( new URL( url ).hostname.toLowerCase() );
	} catch ( e ) {
		return false;
	}
}

/** Fill in an image's real size by loading it. */
function measure( image ) {
	if ( image.width && image.height ) {
		return Promise.resolve();
	}
	return new Promise( ( resolve ) => {
		const img = new Image();
		img.onload = () => {
			image.width = img.naturalWidth;
			image.height = img.naturalHeight;
			resolve();
		};
		img.onerror = () => {
			image.broken = true;
			resolve();
		};
		img.src = image.url;
	} );
}

/* ---------- Drawing ---------- */

function renderFields() {
	$( 'title' ).value = state.title;
	$( 'description' ).value = state.description;
	$( 'notes' ).value = state.notes;
	$( 'url' ).value = state.url;
	$( 'newCategories' ).value = state.newCategories;
	document.querySelector( `input[name=linkMode][value=${ state.linkMode }]` ).checked = true;
	$( 'linkUrl' ).hidden = state.linkMode !== 'url';
	$( 'linkAlc' ).hidden = state.linkMode !== 'alc';
	$( 'alcChosen' ).textContent = state.alc ? `Chosen: ${ state.alc.title } (${ state.alc.cloaked })` : 'No cloaked link chosen yet.';
	renderStores();
	renderCategories();
	renderImages();
}

function renderStores() {
	const select = $( 'store' );
	select.replaceChildren( el( 'option', { value: '', text: '(choose a store)' } ) );
	for ( const store of setup.stores ) {
		select.append( el( 'option', { value: store.id, text: store.name + ( store.enabled ? '' : ' (switched off)' ) } ) );
	}
	select.value = state.store;
}

function renderCategories() {
	const wrap = $( 'categories' );
	wrap.replaceChildren();
	if ( ! setup.categories.length ) {
		wrap.append( el( 'p', { class: 'hint', text: 'No categories yet.' } ) );
	}
	const byParent = ( parent, depth ) => {
		for ( const cat of setup.categories.filter( ( c ) => c.parent === parent ) ) {
			const box = el( 'input', { type: 'checkbox', value: String( cat.id ), checked: state.categories.includes( cat.id ) } );
			box.addEventListener( 'change', () => {
				state.categories = box.checked ? [ ...state.categories, cat.id ] : state.categories.filter( ( id ) => id !== cat.id );
				save();
			} );
			wrap.append( el( 'label', { class: 'inline', style: `margin-inline-start:${ depth * 16 }px` }, [ box, ' ' + cat.name ] ) );
			byParent( cat.id, depth + 1 );
		}
	};
	byParent( 0, 0 );
}

function renderImages() {
	const list = $( 'images' );
	list.replaceChildren();
	if ( ! state.images.length ) {
		list.append( el( 'li', { class: 'hint', text: 'No images yet. Read the page, pick one, or paste an address.' } ) );
		return;
	}
	state.images.forEach( ( image, index ) => {
		const size = image.width ? `${ image.width } × ${ image.height }` : image.broken ? 'couldn’t load' : 'size unknown';
		const use = el( 'input', { type: 'checkbox', checked: image.use } );
		use.addEventListener( 'change', () => {
			image.use = use.checked;
			if ( ! image.use ) {
				image.primary = false;
			}
			save();
			renderImages();
		} );

		const roles = el( 'div', { class: 'roles' } );
		for ( const role of setup.roles ) {
			const ok = fits( role, image.width, image.height );
			const primary = role.id === 'primary';
			const input = primary
				? el( 'input', { type: 'radio', name: 'primary', checked: image.primary } )
				: el( 'input', { type: 'checkbox', checked: image.roles.includes( role.id ) } );
			input.disabled = ! image.use || ! ok;
			input.addEventListener( 'change', () => {
				if ( primary ) {
					state.images.forEach( ( other ) => ( other.primary = other === image ) );
				} else {
					image.roles = input.checked ? [ ...image.roles, role.id ] : image.roles.filter( ( r ) => r !== role.id );
				}
				save();
			} );
			roles.append( el( 'label', { class: 'inline' + ( ok ? '' : ' nofit' ), title: role.size ? 'Needs: ' + role.size : null }, [
				input,
				' ' + role.name,
				role.size ? el( 'small', { text: ' ' + role.size } ) : null,
			] ) );
		}

		const remove = el( 'button', { type: 'button', class: 'link', text: 'Remove', onclick: () => {
			state.images.splice( index, 1 );
			save();
			renderImages();
		} } );

		list.append( el( 'li', { class: image.use ? 'used' : '' }, [
			el( 'img', { src: image.url, alt: image.alt || '' } ),
			el( 'div', {}, [
				el( 'label', { class: 'inline' }, [ use, el( 'strong', { text: ' Use this image' } ) ] ),
				el( 'small', { class: 'size', text: size } ),
				isAmazonImage( image.url ) ? el( 'p', { class: 'warn', text: 'This is an Amazon image. Amazon’s rules don’t allow copying product images to your site; check before using it.' } ) : null,
				roles,
				remove,
			] ),
		] ) );
	} );
}

/* ---------- Actions ---------- */

async function activeTab() {
	const [ tab ] = await chrome.tabs.query( { active: true, currentWindow: true } );
	return tab;
}

/**
 * Run one of page.js's functions in the current tab. Chrome lets the extension into the tab you
 * clicked its button on; for other pages it asks once for permission to read the sites you use it on.
 */
async function runInTab( func, args = [] ) {
	const tab = await activeTab();
	if ( ! tab || ( tab.url && ! /^https?:/.test( tab.url ) ) ) {
		throw new Error( 'This tab isn’t a web page the extension can read.' );
	}
	const run = () => chrome.scripting.executeScript( { target: { tabId: tab.id }, func, args } );
	try {
		return await run();
	} catch ( e ) {
		const granted = await chrome.permissions.request( { origins: [ 'https://*/*', 'http://*/*' ] } );
		if ( ! granted ) {
			throw new Error( 'The extension needs permission to read the pages you use it on. Click its toolbar button on the page, or allow access when Chrome asks.' );
		}
		return run();
	}
}

async function addImages( images, use ) {
	for ( const found of images ) {
		if ( state.images.some( ( i ) => i.url === found.url ) ) {
			continue;
		}
		const image = { url: found.url, width: found.width || 0, height: found.height || 0, alt: found.alt || '', use, roles: [], primary: false };
		state.images.push( image );
		await measure( image );
	}
	// The first image used becomes Primary, if it fits and nothing else is.
	const primaryRole = setup.roles.find( ( r ) => r.id === 'primary' );
	if ( ! state.images.some( ( i ) => i.primary ) ) {
		const first = state.images.find( ( i ) => i.use && fits( primaryRole, i.width, i.height ) );
		if ( first ) {
			first.primary = true;
		}
	}
}

async function readPage() {
	setStatus( 'readStatus', 'Reading…' );
	let result;
	try {
		[ { result } ] = await runInTab( wtbReadPage );
	} catch ( e ) {
		setStatus( 'readStatus', e.message, 'error' );
		return;
	}
	state.title = state.title || result.title;
	state.description = state.description || result.description;
	state.sourceUrl = result.canonical || result.url;
	if ( state.linkMode === 'url' && ! state.url ) {
		state.url = result.url;
		if ( ! state.storeChosen ) {
			state.store = matchStore( state.url );
		}
	}
	// The page's main image is ticked; other images are offered unticked.
	const before = state.images.length;
	await addImages( result.images.slice( 0, 1 ), true );
	await addImages( result.images.slice( 1 ), false );
	await save();
	renderFields();
	const found = state.images.length - before;
	setStatus( 'readStatus', `Read the page: ${ found } new image${ found === 1 ? '' : 's' }. Check everything, then add it.`, 'ok' );
}

async function pick( field, button ) {
	try {
		await runInTab( wtbPick, [ field ] );
		document.querySelectorAll( '.pick' ).forEach( ( b ) => b.classList.toggle( 'active', b === button ) );
		setStatus( 'readStatus', field === 'image' ? 'Click an image on the page (Esc to stop).' : 'Click the text on the page (Esc to stop). Select part of it first to use just that.' );
	} catch ( e ) {
		setStatus( 'readStatus', e.message, 'error' );
	}
}

chrome.runtime.onMessage.addListener( async ( message ) => {
	if ( ! message || ! message.wtbPicked ) {
		return;
	}
	document.querySelectorAll( '.pick' ).forEach( ( b ) => b.classList.remove( 'active' ) );
	if ( message.cancelled ) {
		setStatus( 'readStatus', '' );
		return;
	}
	const field = message.wtbPicked;
	if ( field === 'image' ) {
		if ( message.image ) {
			await addImages( [ message.image ], true );
			const added = state.images.find( ( i ) => i.url === message.image.url );
			if ( added ) {
				added.use = true;
			}
		}
	} else if ( field === 'notes' ) {
		state.notes = [ state.notes.trim(), message.text ].filter( Boolean ).join( '\n\n' );
	} else {
		state[ field ] = field === 'title' ? message.text.replace( /\s+/g, ' ' ) : message.text;
	}
	await save();
	renderFields();
	setStatus( 'readStatus', 'Added.', 'ok' );
} );

let searchTimer = null;
async function searchLinks() {
	const list = $( 'alcList' );
	list.replaceChildren( el( 'li', { class: 'hint', text: 'Searching…' } ) );
	let links;
	try {
		links = await wtbApi( '/extractor/links?search=' + encodeURIComponent( $( 'alcSearch' ).value.trim() ) );
	} catch ( e ) {
		list.replaceChildren( el( 'li', { class: 'error', text: e.message } ) );
		return;
	}
	list.replaceChildren();
	if ( ! links.length ) {
		list.append( el( 'li', { class: 'hint', text: setup.cloaker ? 'No cloaked links found.' : 'Offer Link Cloaker isn’t active on your site.' } ) );
	}
	for ( const link of links ) {
		list.append( el( 'li', {}, [
			el( 'button', { type: 'button', class: 'link', text: link.title, onclick: () => {
				state.alc = link;
				if ( ! state.storeChosen && link.store ) {
					state.store = link.store;
				}
				save();
				renderFields();
			} } ),
			el( 'small', { text: link.target || link.cloaked } ),
		] ) );
	}
}

async function send( event ) {
	event.preventDefault();
	const used = state.images.filter( ( i ) => i.use );
	const body = {
		title: state.title.trim(),
		description: state.description.trim(),
		notes: state.notes.trim(),
		source_url: state.sourceUrl,
		store: state.store,
		link: state.linkMode === 'alc' ? { alc: state.alc ? state.alc.id : 0 } : { url: state.url.trim() },
		categories: state.categories,
		new_categories: state.newCategories.split( ',' ).map( ( s ) => s.trim() ).filter( Boolean ),
		images: used.map( ( i ) => ( { url: i.url, alt: i.alt, roles: i.roles } ) ),
		primary: used.findIndex( ( i ) => i.primary ),
	};
	if ( state.linkMode === 'alc' && ! state.alc ) {
		setStatus( 'result', 'Choose a cloaked link, or switch to “Paste a link”.', 'error' );
		return;
	}
	if ( ( body.link.url || body.link.alc ) && ! body.store ) {
		setStatus( 'result', 'Choose the store this link is for.', 'error' );
		return;
	}
	$( 'send' ).disabled = true;
	setStatus( 'result', used.length ? `Adding the item and copying ${ used.length } image${ used.length === 1 ? '' : 's' }…` : 'Adding the item…' );
	let made;
	try {
		made = await wtbApi( '/extractor/items', { method: 'POST', body } );
	} catch ( e ) {
		setStatus( 'result', e.message, 'error' );
		$( 'send' ).disabled = false;
		return;
	}
	$( 'send' ).disabled = false;
	const result = $( 'result' );
	result.className = 'ok';
	result.replaceChildren(
		el( 'p', {}, [
			el( 'strong', { text: made.status === 'publish' ? 'Published. ' : 'Saved as a draft. ' } ),
			el( 'a', { href: made.edit, target: '_blank', text: 'Edit the item' } ),
			made.status === 'publish' ? ' · ' : null,
			made.status === 'publish' ? el( 'a', { href: made.view, target: '_blank', text: 'View it' } ) : null,
		] ),
		...made.problems.map( ( p ) => el( 'p', { class: 'warn', text: p } ) )
	);
	// Start fresh for the next item, keeping the result on screen.
	setStatus( 'readStatus', '' );
	state = blank();
	await save();
	renderFields();
	await loadSetup(); // New categories show up.
}

async function loadSetup() {
	const s = await wtbGetSettings();
	if ( ! s.siteUrl || ! s.appPassword ) {
		$( 'notConnected' ).hidden = false;
		$( 'form' ).hidden = true;
		return false;
	}
	try {
		setup = await wtbApi( '/extractor/setup', {}, s );
	} catch ( e ) {
		$( 'notConnected' ).hidden = false;
		$( 'form' ).hidden = true;
		setStatus( 'connectError', e.message, 'error' );
		return false;
	}
	$( 'site' ).textContent = setup.site;
	$( 'notConnected' ).hidden = true;
	$( 'form' ).hidden = false;
	$( 'send' ).textContent = setup.status === 'publish' ? 'Add and publish' : 'Add as a draft';
	renderFields();
	return true;
}

( async () => {
	const openOptions = ( e ) => {
		e.preventDefault();
		chrome.runtime.openOptionsPage();
	};
	$( 'openOptions' ).addEventListener( 'click', openOptions );
	$( 'connect' ).addEventListener( 'click', openOptions );

	const { wtbDraft } = await chrome.storage.session.get( 'wtbDraft' );
	if ( wtbDraft ) {
		state = { ...blank(), ...wtbDraft };
	}

	for ( const id of [ 'title', 'description', 'notes', 'newCategories' ] ) {
		$( id ).addEventListener( 'input', () => {
			state[ id ] = $( id ).value;
			save();
		} );
	}
	$( 'url' ).addEventListener( 'input', () => {
		state.url = $( 'url' ).value;
		if ( ! state.storeChosen ) {
			state.store = matchStore( state.url );
			$( 'store' ).value = state.store;
		}
		save();
	} );
	$( 'store' ).addEventListener( 'change', () => {
		state.store = $( 'store' ).value;
		state.storeChosen = state.store !== '';
		save();
	} );
	document.querySelectorAll( 'input[name=linkMode]' ).forEach( ( radio ) => radio.addEventListener( 'change', () => {
		state.linkMode = radio.value;
		if ( ! state.storeChosen ) {
			state.store = state.linkMode === 'alc' ? ( state.alc ? state.alc.store : '' ) : matchStore( state.url );
		}
		save();
		renderFields();
		if ( state.linkMode === 'alc' ) {
			searchLinks();
		}
	} ) );
	$( 'alcSearch' ).addEventListener( 'input', () => {
		clearTimeout( searchTimer );
		searchTimer = setTimeout( searchLinks, 300 );
	} );
	$( 'read' ).addEventListener( 'click', readPage );
	$( 'reset' ).addEventListener( 'click', async () => {
		state = blank();
		await save();
		renderFields();
		setStatus( 'readStatus', '' );
		setStatus( 'result', '' );
	} );
	document.querySelectorAll( '.pick' ).forEach( ( b ) => b.addEventListener( 'click', () => pick( b.dataset.field, b ) ) );
	$( 'addImage' ).addEventListener( 'click', async () => {
		const url = $( 'imageUrl' ).value.trim();
		if ( ! /^https?:\/\//.test( url ) ) {
			return;
		}
		await addImages( [ { url } ], true );
		$( 'imageUrl' ).value = '';
		await save();
		renderImages();
	} );
	$( 'form' ).addEventListener( 'submit', send );

	// Reconnect after Settings are saved.
	chrome.storage.onChanged.addListener( ( changes, area ) => {
		if ( area === 'local' && ( changes.siteUrl || changes.appPassword || changes.username ) ) {
			loadSetup();
		}
	} );

	await loadSetup();
} )();
