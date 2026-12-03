/* Where to Buy Affiliate Tools: "Write with AI" in the item editor. Nothing is saved here; you save the item. */
( function () {
	var cfg = window.wtbAi || {};
	var t = cfg.text || {};
	var ns = '/' + ( cfg.ns || 'wtbp/v1' );

	var box = document.querySelector( '.wtb-ai' );
	if ( ! box || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}
	var button = box.querySelector( '.wtb-ai__write' );
	var status = box.querySelector( '.wtb-ai__status' );
	var imageBox = box.querySelector( '.wtb-ai__image' );
	if ( ! button ) {
		return;
	}

	function say( text, kind ) {
		status.textContent = text;
		status.className = 'wtb-ai__status' + ( kind ? ' wtb-ai__status--' + kind : '' );
	}

	function hidden( name, value ) {
		var form = document.getElementById( 'post' );
		var input = form && form.querySelector( 'input[name="' + name + '"]' );
		if ( form && ! input ) {
			input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = name;
			form.appendChild( input );
		}
		if ( input ) {
			input.value = value;
		}
	}

	function setField( el, value, replace ) {
		if ( ! el || ! value ) {
			return false;
		}
		if ( el.value.trim() !== '' && ! replace ) {
			return false;
		}
		el.value = value;
		el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		return true;
	}

	function notesEmpty() {
		var ed = window.tinymce && window.tinymce.get( 'content' );
		var html = ed && ! ed.isHidden() ? ed.getContent() : ( document.getElementById( 'content' ) || {} ).value || '';
		return html.replace( /<[^>]*>/g, '' ).trim() === '';
	}

	function setNotes( html, replace ) {
		if ( ! html || ( ! notesEmpty() && ! replace ) ) {
			return false;
		}
		var ed = window.tinymce && window.tinymce.get( 'content' );
		if ( ed && ! ed.isHidden() ) {
			ed.setContent( html );
			ed.fire( 'change' );
		} else {
			var area = document.getElementById( 'content' );
			if ( area ) {
				area.value = html;
			}
		}
		return true;
	}

	button.addEventListener( 'click', function () {
		if ( ! cfg.item || document.getElementById( 'auto_draft' ) && document.getElementById( 'auto_draft' ).value === '1' ) {
			say( t.saveFirst, 'error' );
			return;
		}
		var fill = {};
		box.querySelectorAll( '.wtb-ai__fill' ).forEach( function ( c ) {
			fill[ c.value ] = c.checked;
		} );
		var replace = box.querySelector( '.wtb-ai__replace' ).checked;
		button.disabled = true;
		box.classList.add( 'wtb-ai--busy' );
		say( t.working, 'busy' );
		imageBox.hidden = true;

		window.wp.apiFetch( { path: ns + '/ai/write', method: 'POST', data: { item: cfg.item } } ).then( function ( r ) {
			var skipped = false;
			if ( fill.description ) {
				skipped = ! setField( document.getElementById( 'excerpt' ), r.description, replace ) || skipped;
			}
			if ( fill.notes ) {
				skipped = ! setNotes( r.notes_html, replace ) || skipped;
			}
			if ( fill.social ) {
				skipped = ! setField( document.getElementById( 'wtb-social-short' ), r.social_short, replace ) || skipped;
				skipped = ! setField( document.getElementById( 'wtb-social-long' ), r.social_long, replace ) || skipped;
				setField( document.getElementById( 'wtb-social-tags' ), ( r.hashtags || [] ).join( ' ' ), replace );
				// You're looking at it: tick Reviewed so saving puts it in the rotation (untick to hold it back).
				var reviewed = document.querySelector( 'input[name="wtb_social[reviewed]"]' );
				if ( reviewed ) {
					reviewed.checked = true;
				}
			}
			hidden( 'wtb_social[ai_at]', '1' );
			hidden( 'wtb_social[ai_source]', r.read_page ? 'page' : 'item' );

			var msg = t.done + ' ' + ( r.read_page ? t.readPage : t.fromItem );
			if ( skipped && ! replace ) {
				msg += ' ' + t.kept;
			}
			if ( r.comment ) {
				msg += ' — ' + r.comment;
			}
			say( msg, 'ok' );

			var hasPhoto = document.querySelector( '#postimagediv img' );
			if ( r.image_url && ! hasPhoto ) {
				imageBox.querySelector( 'img' ).src = r.image_url;
				imageBox.dataset.url = r.image_url;
				imageBox.hidden = false;
			}
		} ).catch( function ( e ) {
			say( t.failed + ' ' + ( e && e.message ? e.message : '' ), 'error' );
		} ).finally( function () {
			button.disabled = false;
			box.classList.remove( 'wtb-ai--busy' );
		} );
	} );

	var useImage = box.querySelector( '.wtb-ai__use-image' );
	if ( useImage ) {
		useImage.addEventListener( 'click', function () {
			useImage.disabled = true;
			window.wp.apiFetch( { path: ns + '/ai/image', method: 'POST', data: { item: cfg.item, url: imageBox.dataset.url } } ).then( function ( r ) {
				var inside = document.querySelector( '#postimagediv .inside' );
				if ( inside && r.html ) {
					inside.innerHTML = r.html;
				}
				var thumb = document.getElementById( '_thumbnail_id' );
				if ( thumb ) {
					thumb.value = r.id;
				}
				imageBox.hidden = true;
				say( t.imageDone, 'ok' );
			} ).catch( function ( e ) {
				say( t.failed + ' ' + ( e && e.message ? e.message : '' ), 'error' );
			} ).finally( function () {
				useImage.disabled = false;
			} );
		} );
	}
} )();
