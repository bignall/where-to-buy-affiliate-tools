/* Where to Buy Affiliate Tools: the Image roles table on the settings page. */
( function () {
	const form = document.querySelector( '.wtbp-roles' );
	if ( ! form ) {
		return;
	}
	const rows = form.querySelector( '.wtbp-roles__rows' );
	const template = form.querySelector( '.wtbp-roles__template' );

	// Width and height only matter when a size is chosen. "At least" may leave one side blank.
	function sync( row ) {
		const rule = row.querySelector( '.wtbp-roles__rule' ).value;
		row.querySelectorAll( '.wtbp-roles__size input' ).forEach( ( input ) => {
			input.disabled = 'any' === rule;
			input.required = 'exact' === rule;
		} );
	}

	rows.querySelectorAll( '.wtbp-roles__row' ).forEach( sync );

	form.addEventListener( 'change', ( event ) => {
		if ( event.target.matches( '.wtbp-roles__rule' ) ) {
			sync( event.target.closest( '.wtbp-roles__row' ) );
		}
	} );

	form.addEventListener( 'click', ( event ) => {
		if ( event.target.matches( '.wtbp-roles__delete' ) ) {
			event.target.closest( '.wtbp-roles__row' ).remove();
		}
	} );

	form.querySelector( '.wtbp-roles__add' ).addEventListener( 'click', () => {
		const index = Date.now();
		const html = template.innerHTML.replace( /__i__/g, String( index ) );
		rows.insertAdjacentHTML( 'beforeend', html );
		const row = rows.lastElementChild;
		sync( row );
		row.querySelector( 'input[type="text"]' ).focus();
	} );
} )();
