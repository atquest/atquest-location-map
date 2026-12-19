// Give immediate feedback when the block editor saves without a page reload.
( function () {
	'use strict';

	const field = document.getElementById( 'atquest-location-map-coordinates' );
	const error = document.getElementById( 'atquest-location-map-error' );
	if ( ! field || ! error ) {
		return;
	}

	field.addEventListener( 'input', function () {
		const value = field.value.trim();
		const pair = value.match( /^([+-]?\d{1,3}(?:\.\d+)?)\s*,\s*([+-]?\d{1,3}(?:\.\d+)?)$/ ) ||
			value.match( /^([+-]?\d{1,3}(?:[.,]\d+)?)(?:\s*;\s*|\s+)([+-]?\d{1,3}(?:[.,]\d+)?)$/ );
		const valid = ! value || ( pair && Math.abs( pair[ 1 ].replace( ',', '.' ) ) <= 90 &&
			Math.abs( pair[ 2 ].replace( ',', '.' ) ) <= 180 );
		error.hidden = !! valid;
		field.setAttribute( 'aria-invalid', valid ? 'false' : 'true' );
	} );

	const status = document.getElementById( 'atquest-location-map-status' );
	if ( ! status?.dataset.route ) {
		return;
	}

	// The separate meta box POST has the final place and manual coordinates.
	wp.apiFetch.use( ( options, next ) => {
		if ( options.path?.split( '?' )[ 0 ] === status.dataset.route &&
			[ 'POST', 'PUT', 'PATCH' ].includes( options.method?.toUpperCase() ) ) {
			return next( {
				...options,
				headers: { ...options.headers, 'X-AtQuest-Location-Box': '1' }
			} );
		}
		return next( options );
	} );

	const message = status.querySelector( 'span' );
	const link = status.querySelector( 'a' );
	const place = document.getElementById( 'atquest-location-map-place' );
	let sequence = 0;
	async function refresh() {
		const current = ++sequence;
		try {
			const result = await wp.apiFetch( { path: status.dataset.path } );
			if ( current !== sequence ) {
				return;
			}
			if ( place ) {
				place.textContent = result.place;
			}
			message.textContent = result.message;
			link.hidden = ! result.url;
			link.href = result.url;
		} catch {
			if ( current === sequence ) {
				message.textContent = wp.i18n.__( 'Could not refresh the map location. Reload the editor.', 'atquest-location-map' );
				link.hidden = true;
			}
		}
	}

	wp.domReady( () => {
		let saving = false;
		wp.data.subscribe( () => {
			const editor = wp.data.select( 'core/editor' );
			const boxes = editor.isSavingMetaBoxes ? editor : wp.data.select( 'core/edit-post' );
			const busy = boxes?.isSavingMetaBoxes?.() || ( editor.isSavingPost() && ! editor.isAutosavingPost() );
			const finished = saving && ! busy;
			saving = busy;
			if ( finished ) {
				refresh();
			}
		} );
	} );
}() );
