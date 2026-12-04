/** Shared settings and WordPress REST calls for the side panel and the options page. */

const WTB_SETTINGS_KEYS = [ 'siteUrl', 'username', 'appPassword' ];

async function wtbGetSettings() {
	const s = await chrome.storage.local.get( WTB_SETTINGS_KEYS );
	return {
		siteUrl: ( s.siteUrl || '' ).replace( /\/+$/, '' ),
		username: s.username || '',
		appPassword: s.appPassword || '',
	};
}

/** Origin pattern for a site, for chrome.permissions. */
function wtbOriginPattern( url ) {
	const u = new URL( url );
	return `${ u.protocol }//${ u.host }/*`;
}

/**
 * Call Where to Buy Affiliate Tools' REST API on the connected site.
 *
 * @returns {Promise<object>} Parsed JSON; throws Error with a readable message on failure.
 */
async function wtbApi( path, { method = 'GET', body } = {}, settings ) {
	const s = settings || ( await wtbGetSettings() );
	if ( ! s.siteUrl || ! s.username || ! s.appPassword ) {
		throw new Error( 'Connect the extension to your WordPress site in its Settings first.' );
	}
	const request = ( url ) => fetch( url, {
		method,
		credentials: 'omit',
		headers: {
			Authorization: 'Basic ' + btoa( unescape( encodeURIComponent( `${ s.username }:${ s.appPassword.replace( /\s+/g, '' ) }` ) ) ),
			'Content-Type': 'application/json',
			Accept: 'application/json',
		},
		body: body ? JSON.stringify( body ) : undefined,
	} );
	const [ route, query ] = path.split( '?' );
	let res;
	try {
		res = await request( `${ s.siteUrl }/wp-json/wtbp/v1${ path }` );
		if ( res.status === 404 ) {
			// Sites with plain permalinks only answer at ?rest_route=.
			res = await request( `${ s.siteUrl }/?rest_route=${ encodeURIComponent( `/wtbp/v1${ route }` ) }${ query ? '&' + query : '' }` );
		}
	} catch ( e ) {
		throw new Error( `Couldn't reach ${ s.siteUrl }. Check the address, and that the extension was allowed to access it.` );
	}
	let data = null;
	try {
		data = await res.json();
	} catch ( e ) {
		// Not JSON: handled below.
	}
	if ( ! res.ok ) {
		if ( res.status === 404 ) {
			throw new Error( 'Where to Buy Affiliate Tools (0.6.0 or newer) wasn\'t found on that site. Is it active?' );
		}
		throw new Error( ( data && data.message ) || `The site answered with HTTP ${ res.status }.` );
	}
	if ( ! data ) {
		throw new Error( 'The site didn\'t answer with JSON. Check the site address.' );
	}
	return data;
}
