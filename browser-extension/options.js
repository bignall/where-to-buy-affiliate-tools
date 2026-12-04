const $ = ( id ) => document.getElementById( id );

( async () => {
	const s = await wtbGetSettings();
	$( 'siteUrl' ).value = s.siteUrl;
	$( 'username' ).value = s.username;
	if ( s.appPassword ) {
		$( 'appPassword' ).placeholder = 'Saved – leave blank to keep';
	}
} )();

function show( message, ok ) {
	const el = $( 'result' );
	el.textContent = message;
	el.className = ok ? 'ok' : 'error';
}

$( 'settings' ).addEventListener( 'submit', async ( e ) => {
	e.preventDefault();
	let siteUrl = $( 'siteUrl' ).value.trim().replace( /\/+$/, '' );
	try {
		const u = new URL( siteUrl );
		if ( ! /^https?:$/.test( u.protocol ) ) {
			throw new Error();
		}
		siteUrl = u.origin + u.pathname.replace( /\/+$/, '' );
	} catch {
		show( 'Enter the full site address, starting with https://', false );
		return;
	}

	// Ask for access to this one site.
	const granted = await chrome.permissions.request( { origins: [ wtbOriginPattern( siteUrl ) ] } );
	if ( ! granted ) {
		show( 'The extension needs permission to reach your site to add items to it.', false );
		return;
	}

	const update = { siteUrl, username: $( 'username' ).value.trim() };
	const password = $( 'appPassword' ).value.trim();
	if ( password ) {
		update.appPassword = password;
	}
	await chrome.storage.local.set( update );
	$( 'appPassword' ).value = '';
	$( 'appPassword' ).placeholder = 'Saved – leave blank to keep';

	show( 'Testing…', true );
	try {
		const setup = await wtbApi( '/extractor/setup' );
		show( `Connected to “${ setup.site }” as ${ setup.user } (Affiliate Tools ${ setup.version }). New items are saved as ${ setup.status === 'publish' ? 'published' : 'drafts' }.`, true );
	} catch ( err ) {
		show( err.message, false );
	}
} );
