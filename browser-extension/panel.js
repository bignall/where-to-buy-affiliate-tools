/* Where to Buy side panel: collect an item from the page, then add it to the site or update one. */
const $ = ( id ) => document.getElementById( id );

let setup = null; // From the site: stores, categories, roles…
let state = blank();

function blank() {
	return {
		mode: 'new', // Or 'update'.
		item: null, // When updating: { id, title, status, edit, view, notesRich }.
		title: '',
		description: '',
		notes: '',
		notesTouched: false, // Notes are only sent when changed, so an item's formatting is kept.
		links: [], // Saved store links: { store, url, alc, alcTitle, cloaked }.
		linkMode: 'url', // The link being added.
		url: '',
		alc: null, // { id, title, cloaked, store }
		store: '',
		storeChosen: false, // Picked by hand, so don't change it automatically.
		categories: [],
		newCategories: '',
		images: [], // { id?, url, width, height, alt, use, roles: [], primary }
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

/** The oldest Where to Buy Affiliate Tools this extension works with. */
const MIN_PLUGIN = '0.7.0';

function versionAtLeast( version, min ) {
	const a = String( version ).split( '.' ).map( Number );
	const b = min.split( '.' ).map( Number );
	for ( let i = 0; i < 3; i++ ) {
		if ( ( a[ i ] || 0 ) !== ( b[ i ] || 0 ) ) {
			return ( a[ i ] || 0 ) > ( b[ i ] || 0 );
		}
	}
	return true;
}

const STATUS_NAMES = { publish: 'published', draft: 'draft', pending: 'pending review', private: 'private', future: 'scheduled' };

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

function storeName( id ) {
	const store = setup.stores.find( ( s ) => s.id === id );
	return store ? store.name : id;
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
	const updating = state.mode === 'update';
	document.querySelector( `input[name=mode][value=${ state.mode }]` ).checked = true;
	$( 'itemPick' ).hidden = ! updating || !! state.item;
	$( 'itemBar' ).hidden = ! state.item;
	if ( state.item ) {
		$( 'itemTitle' ).textContent = state.item.title;
		$( 'itemStatus' ).textContent = `(${ STATUS_NAMES[ state.item.status ] || state.item.status })`;
		$( 'itemEdit' ).href = state.item.edit;
	}
	// When updating, the fields wait until an item is chosen.
	const ready = ! updating || !! state.item;
	document.querySelectorAll( '#form > :not(.mode):not(#itemPick):not(#itemBar):not(#result):not(#readStatus)' ).forEach( ( node ) => ( node.hidden = ! ready ) );

	$( 'title' ).value = state.title;
	$( 'description' ).value = state.description;
	$( 'notes' ).value = state.notes;
	$( 'notesRich' ).hidden = ! ( state.item && state.item.notesRich );
	$( 'url' ).value = state.url;
	$( 'newCategories' ).value = state.newCategories;
	document.querySelector( `input[name=linkMode][value=${ state.linkMode }]` ).checked = true;
	$( 'linkUrl' ).hidden = state.linkMode !== 'url';
	$( 'linkAlc' ).hidden = state.linkMode !== 'alc';
	$( 'alcChosen' ).textContent = state.alc ? `Chosen: ${ state.alc.title } (${ state.alc.cloaked })` : 'No cloaked link chosen yet.';
	$( 'reset' ).textContent = state.item ? 'Undo changes' : 'Start over';
	$( 'send' ).textContent = updating ? 'Save changes' : setup.status === 'publish' ? 'Add and publish' : 'Add as a draft';
	renderLinks();
	renderStores();
	renderCategories();
	renderImages();
}

function renderLinks() {
	const list = $( 'links' );
	list.replaceChildren();
	state.links.forEach( ( link, index ) => {
		list.append( el( 'li', {}, [
			el( 'strong', { text: storeName( link.store ) } ),
			el( 'small', { text: link.alc ? `Cloaked: ${ link.alcTitle || link.cloaked }` : link.url } ),
			el( 'button', { type: 'button', class: 'link', text: 'Remove', onclick: () => {
				state.links.splice( index, 1 );
				save();
				renderLinks();
			} } ),
		] ) );
	} );
	list.hidden = state.links.length === 0;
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
			const checked = primary ? image.primary : image.roles.includes( role.id );
			const input = primary
				? el( 'input', { type: 'radio', name: 'primary', checked } )
				: el( 'input', { type: 'checkbox', checked } );
			// A role the image already has stays tickable, so it can be taken off.
			input.disabled = ! image.use || ( ! ok && ! checked );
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
				el( 'label', { class: 'inline' }, [ use, el( 'strong', { text: image.id ? ' Keep on the item' : ' Use this image' } ) ] ),
				el( 'small', { class: 'size', text: size + ( image.id ? ' · on your site' : '' ) } ),
				! image.id && isAmazonImage( image.url ) ? el( 'p', { class: 'warn', text: 'This is an Amazon image. Amazon’s rules don’t allow copying product images to your site; check before using it.' } ) : null,
				roles,
				remove,
			] ),
		] ) );
	} );
}

/* ---------- Page reading and picking ---------- */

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
	// A new item's main image is ticked; other images (and all of them when updating) are offered unticked.
	const before = state.images.length;
	const tickFirst = state.mode === 'new' && ! state.images.some( ( i ) => i.use );
	await addImages( result.images.slice( 0, 1 ), tickFirst );
	await addImages( result.images.slice( 1 ), false );
	await save();
	renderFields();
	const found = state.images.length - before;
	setStatus( 'readStatus', `Read the page: ${ found } new image${ found === 1 ? '' : 's' }. Fields that already had text were kept.`, 'ok' );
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
		state.notesTouched = true;
	} else {
		state[ field ] = field === 'title' ? message.text.replace( /\s+/g, ' ' ) : message.text;
	}
	await save();
	renderFields();
	setStatus( 'readStatus', 'Added.', 'ok' );
} );

/* ---------- Store links ---------- */

/** The link filled in below the list, or null if there isn't one. */
function entryLink() {
	if ( state.linkMode === 'alc' ) {
		return state.alc ? { store: state.store, alc: state.alc.id, alcTitle: state.alc.title, cloaked: state.alc.cloaked, url: '' } : null;
	}
	const url = state.url.trim();
	return url ? { store: state.store, url, alc: 0 } : null;
}

/** Move the filled-in link into the list. Returns an error message, or ''. */
function addEntry() {
	const link = entryLink();
	if ( ! link ) {
		return '';
	}
	if ( ! link.store ) {
		return 'Choose the store this link is for.';
	}
	state.links = state.links.filter( ( l ) => l.store !== link.store ).concat( [ link ] );
	state.url = '';
	state.alc = null;
	state.store = '';
	state.storeChosen = false;
	return '';
}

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

/* ---------- Updating an item ---------- */

let itemTimer = null;
async function searchItems() {
	const list = $( 'itemList' );
	list.replaceChildren( el( 'li', { class: 'hint', text: 'Searching…' } ) );
	let items;
	try {
		items = await wtbApi( '/extractor/items?search=' + encodeURIComponent( $( 'itemSearch' ).value.trim() ) );
	} catch ( e ) {
		list.replaceChildren( el( 'li', { class: 'error', text: e.message } ) );
		return;
	}
	list.replaceChildren();
	if ( ! items.length ) {
		list.append( el( 'li', { class: 'hint', text: 'No items found.' } ) );
	}
	for ( const item of items ) {
		list.append( el( 'li', { class: 'item' }, [
			item.thumb ? el( 'img', { src: item.thumb, alt: '' } ) : el( 'span', { class: 'noimg' } ),
			el( 'button', { type: 'button', class: 'link', text: item.title || '(no title)', onclick: () => loadItem( item.id ) } ),
			el( 'small', { text: STATUS_NAMES[ item.status ] || item.status } ),
		] ) );
	}
}

/** Fill the panel with an item from the site. */
async function loadItem( id ) {
	setStatus( 'readStatus', 'Loading the item…' );
	let item;
	try {
		item = await wtbApi( `/extractor/items/${ id }` );
	} catch ( e ) {
		setStatus( 'readStatus', e.message, 'error' );
		return;
	}
	state = {
		...blank(),
		mode: 'update',
		item: { id: item.id, title: item.title, status: item.status, edit: item.edit, view: item.view, notesRich: item.notesRich },
		title: item.title,
		description: item.description,
		notes: item.notes,
		links: item.links,
		categories: item.categories,
		images: item.images.map( ( i ) => ( { ...i, use: true } ) ),
	};
	await save();
	renderFields();
	setStatus( 'readStatus', 'Change what you need: read or pick from the page to add text, stores and images.', 'ok' );
}

/* ---------- Sending ---------- */

async function send( event ) {
	event.preventDefault();
	const problem = addEntry();
	if ( problem ) {
		setStatus( 'result', problem, 'error' );
		return;
	}
	renderLinks();
	const updating = state.mode === 'update' && state.item;
	const used = state.images.filter( ( i ) => i.use );
	const body = {
		title: state.title.trim(),
		description: state.description.trim(),
		source_url: state.sourceUrl,
		links: state.links.map( ( l ) => ( l.alc ? { store: l.store, alc: l.alc } : { store: l.store, url: l.url } ) ),
		categories: state.categories,
		new_categories: state.newCategories.split( ',' ).map( ( s ) => s.trim() ).filter( Boolean ),
		images: used.map( ( i ) => ( i.id ? { id: i.id, roles: i.roles } : { url: i.url, alt: i.alt, roles: i.roles } ) ),
		primary: used.findIndex( ( i ) => i.primary ),
	};
	if ( ! updating || state.notesTouched ) {
		body.notes = state.notes.trim();
	}
	const copying = used.filter( ( i ) => ! i.id ).length;
	$( 'send' ).disabled = true;
	setStatus( 'result', ( updating ? 'Saving' : 'Adding the item' ) + ( copying ? ` and copying ${ copying } image${ copying === 1 ? '' : 's' }…` : '…' ) );
	let made;
	try {
		made = await wtbApi( updating ? `/extractor/items/${ state.item.id }` : '/extractor/items', { method: 'POST', body } );
	} catch ( e ) {
		setStatus( 'result', e.message, 'error' );
		$( 'send' ).disabled = false;
		return;
	}
	$( 'send' ).disabled = false;
	setStatus( 'readStatus', '' );
	const saidStatus = updating ? 'Saved. ' : made.status === 'publish' ? 'Published. ' : 'Saved as a draft. ';
	const result = $( 'result' );
	const showResult = () => {
		result.className = 'ok';
		result.replaceChildren(
			el( 'p', {}, [
				el( 'strong', { text: saidStatus } ),
				el( 'a', { href: made.edit, target: '_blank', text: 'Edit the item' } ),
				made.status === 'publish' ? ' · ' : null,
				made.status === 'publish' ? el( 'a', { href: made.view, target: '_blank', text: 'View it' } ) : null,
			] ),
			...made.problems.map( ( p ) => el( 'p', { class: 'warn', text: p } ) )
		);
	};
	await loadSetup(); // New categories and stores show up.
	if ( updating ) {
		await loadItem( made.id ); // Show what the site saved.
		setStatus( 'readStatus', '' );
	} else {
		state = blank();
		await save();
		renderFields();
	}
	showResult();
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
	if ( ! versionAtLeast( setup.version, MIN_PLUGIN ) ) {
		$( 'notConnected' ).hidden = false;
		$( 'form' ).hidden = true;
		setStatus( 'connectError', `Your site has Where to Buy Affiliate Tools ${ setup.version }. This version of the extension needs ${ MIN_PLUGIN } or newer: update the plugin, then reopen this panel.`, 'error' );
		return false;
	}
	$( 'site' ).textContent = setup.site;
	$( 'notConnected' ).hidden = true;
	$( 'form' ).hidden = false;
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
			if ( id === 'notes' ) {
				state.notesTouched = true;
			}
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
	$( 'addLink' ).addEventListener( 'click', () => {
		const problem = addEntry();
		setStatus( 'result', problem, problem ? 'error' : '' );
		save();
		renderFields();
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
	document.querySelectorAll( 'input[name=mode]' ).forEach( ( radio ) => radio.addEventListener( 'change', async () => {
		state = { ...blank(), mode: radio.value };
		await save();
		renderFields();
		setStatus( 'readStatus', '' );
		setStatus( 'result', '' );
		if ( radio.value === 'update' ) {
			searchItems();
			$( 'itemSearch' ).focus();
		}
	} ) );
	$( 'itemChange' ).addEventListener( 'click', async () => {
		state = { ...blank(), mode: 'update' };
		await save();
		renderFields();
		setStatus( 'result', '' );
		searchItems();
	} );
	$( 'itemSearch' ).addEventListener( 'input', () => {
		clearTimeout( itemTimer );
		itemTimer = setTimeout( searchItems, 300 );
	} );
	$( 'alcSearch' ).addEventListener( 'input', () => {
		clearTimeout( searchTimer );
		searchTimer = setTimeout( searchLinks, 300 );
	} );
	$( 'read' ).addEventListener( 'click', readPage );
	$( 'reset' ).addEventListener( 'click', async () => {
		if ( state.item ) {
			await loadItem( state.item.id ); // Undo changes not saved yet.
			return;
		}
		state = { ...blank(), mode: state.mode };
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

	if ( await loadSetup() && state.mode === 'update' && ! state.item ) {
		searchItems();
	}
} )();
