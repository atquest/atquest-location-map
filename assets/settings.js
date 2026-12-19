( function () {
	'use strict';

	const provider = document.getElementById( 'atquest-location-map-provider' );
	const loading = document.getElementById( 'atquest-location-map-loading' );
	const panels = document.querySelectorAll( '[data-atquest-provider]' );
	const source = document.getElementById( 'atquest-location-map-source' );

	function showSource() {
		for ( const row of document.querySelectorAll( '[data-atquest-source]' ) ) {
			row.hidden = row.dataset.atquestSource !== source.value;
		}
	}

	source.addEventListener( 'change', showSource );
	showSource();

	function showProvider() {
		loading.options[ 1 ].disabled = provider.selectedOptions[ 0 ].dataset.cache === 'forbidden';
		if ( loading.options[ 1 ].disabled ) {
			loading.value = 'direct';
		}
		for ( const row of document.querySelectorAll( '[data-atquest-loading]' ) ) {
			row.hidden = row.dataset.atquestLoading !== loading.value;
			const checkbox = row.querySelector( 'input[type="checkbox"]' );
			if ( checkbox ) {
				checkbox.disabled = row.hidden;
			}
		}
		for ( const panel of panels ) {
			panel.hidden = panel.dataset.atquestProvider !== provider.value;
		}
	}

	provider.addEventListener( 'change', showProvider );
	loading.addEventListener( 'change', showProvider );
	showProvider();

	for ( const panel of panels ) {
		const permission = panel.querySelector( 'input[type="checkbox"][name^="atquest_location_map_tiles"]' );
		if ( permission ) {
			for ( const field of panel.querySelectorAll( 'input[name$="[url]"], input[name$="[terms_url]"]' ) ) {
				field.addEventListener( 'input', () => { permission.checked = false; } );
			}
		}
		const button = panel.querySelector( 'button' );
		const status = panel.querySelector( '[role="status"]' );
		button.addEventListener( 'click', async function ( event ) {
			event.preventDefault();
			const data = new FormData();
			const nonce = button.form.elements.atquest_location_map_test_nonce;
			const key = panel.querySelector( 'input[type="password"]' );
			data.set( button.name, button.value );
			data.set( nonce.name, nonce.value );
			if ( key ) {
				data.set( key.name, key.value );
			}
			const error = wp.i18n.__( 'Connection test failed. Reload the page and try again.', 'atquest-location-map' );
			button.disabled = true;
			status.textContent = '';
			try {
				const response = await fetch( button.formAction, {
					method: 'POST',
					headers: { Accept: 'application/json' },
					redirect: 'error',
					body: data
				} );
				const message = await response.json();
				status.textContent = typeof message === 'string' ? message : error;
			} catch {
				status.textContent = error;
			} finally {
				button.disabled = false;
			}
		} );
	}
}() );
