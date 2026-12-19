( function () {
	'use strict';

	// A private copy, so another map plugin on the page cannot replace or extend it.
	let L;

	function popup( group ) {
		const list = document.createElement( 'div' );
		list.className = 'atquest-location-map-popup';
		for ( const location of group ) {
			const row = document.createElement( 'p' );
			const link = document.createElement( 'a' );
			if ( /^https?:\/\//i.test( location.url ) ) {
				link.href = location.url;
			}
			link.textContent = location.name;
			row.append( link );
			if ( location.place && location.place !== location.name ) {
				row.append( document.createElement( 'br' ), location.place );
			}
			list.append( row );
		}
		return list;
	}

	function addPins( map, config ) {
		const icon = new L.Icon.Default( { imagePath: config.icons } );
		const groups = new Map();
		const pins = L.latLngBounds();
		for ( const location of config.locations ) {
			pins.extend( [ location.lat, location.lng ] );
			const key = location.lat.toFixed( 5 ) + ',' + location.lng.toFixed( 5 );
			if ( ! groups.has( key ) ) {
				groups.set( key, [] );
			}
			groups.get( key ).push( location );
		}
		map.fitBounds( pins, { padding: [ 45, 45 ], maxZoom: Math.max( config.tiles.minZoom, config.zoom ) } );

		let active;
		for ( const group of groups.values() ) {
			const title = group.map( ( location ) => location.name ).join( ', ' );
			const marker = L.marker( [ group[ 0 ].lat, group[ 0 ].lng ], { title, alt: title, icon } )
				.bindPopup( popup( group ), { minWidth: 160, maxHeight: 140 } ).addTo( map );
			const pin = marker.getElement();
			pin.addEventListener( 'keydown', ( event ) => {
				if ( event.key === 'Enter' || event.key === ' ' ) {
					event.preventDefault();
					marker.openPopup();
				}
			} );
			marker.on( 'popupopen', () => {
				active = marker;
				const panel = marker.getPopup().getElement();
				panel.querySelector( '.leaflet-popup-close-button' )?.setAttribute( 'aria-label', config.close );
				panel.querySelector( 'a[href]' )?.focus( { preventScroll: true } );
			} );
			marker.on( 'popupclose', () => { active = null; } );
		}
		map.getContainer().addEventListener( 'keydown', ( event ) => {
			if ( active && event.key === 'Escape' ) {
				event.preventDefault();
				event.stopPropagation();
				const pin = active.getElement();
				map.closePopup();
				pin.focus( { preventScroll: true } );
			}
		}, true );
		return pins;
	}

	// Project the signed pin rectangle at the requested zoom, in pixels.
	function extent( map, pins, zoom, padding ) {
		return L.bounds(
			map.project( pins.getNorthWest(), zoom ).subtract( padding ),
			map.project( pins.getSouthEast(), zoom ).add( padding )
		);
	}

	// Load stored tiles as plain image files. Ask WordPress for all missing tiles together,
	// because its start takes much longer than sending one image.
	function tileStore( tiles, single ) {
		const referrerPolicy = 'strict-origin-when-cross-origin';
		const entries = new Map();
		const queue = [];
		let index, timer, refreshTimer;
		let stale = [];
		let running = 0;
		let filesWork;

		// A tile that left the map, or a map that was turned off, must not cause a request.
		function show( item, url, failed ) {
			if ( ! item.tile.isConnected ) {
				return;
			}
			item.tile.onload = () => {
				if ( failed ) {
					filesWork = true;
					refreshLater( item );
				}
				item.done( null, item.tile );
			};
			item.tile.onerror = failed || ( ( error ) => item.done( error, item.tile ) );
			item.tile.src = url;
		}

		function showFile( item ) {
			const name = item.name.replaceAll( '/', '-' );
			show( item, tiles.files + '-' + name + '.' + entries.get( item.name )[ 2 ], () => {
				// One missing file can be a tile that was just removed. If none works, stop trying.
				filesWork ??= false;
				entries.delete( item.name );
				show( item, single( item.name ) );
			} );
		}

		async function request( names ) {
			const response = await fetch( tiles.batch, { method: 'POST', body: new URLSearchParams( { tiles: names.join() } ), referrerPolicy } );
			if ( ! response.ok ) {
				throw new Error( 'HTTP ' + response.status );
			}
			const result = ( await response.json() ).tiles;
			for ( const name of names ) {
				if ( result[ name ] ) {
					entries.set( name, result[ name ] );
				} else {
					entries.delete( name );
				}
			}
			return result;
		}

		async function fetchItems( items ) {
			let result = {};
			running++;
			try {
				result = await request( items.map( ( item ) => item.name ) );
			} catch {
				// Load these tiles one by one.
			}
			running--;
			for ( const item of items ) {
				if ( result[ item.name ] ) {
					item.fresh = true;
					showFile( item );
				} else if ( result[ item.name ] === null ) {
					item.done( new Error( 'Tile refused' ), item.tile );
				} else {
					show( item, single( item.name ) );
				}
			}
			flush();
		}

		function flush() {
			const items = queue.splice( 0 ).filter( ( item ) => item.tile.isConnected );
			// At most four requests at a time, and none for just a few of many tiles.
			const size = Math.min( 30, Math.max( 4, Math.ceil( items.length / Math.max( 1, 4 - running ) ) ) );
			while ( items.length && running < 4 ) {
				fetchItems( items.splice( 0, size ) );
			}
			queue.push( ...items );
		}

		// The provider allows an old tile during a refresh. Refresh only tiles that are still on the map.
		async function refresh() {
			while ( stale.length ) {
				const names = stale.splice( 0, 30 ).filter( ( item ) => item.tile.isConnected ).map( ( item ) => item.name );
				try {
					await ( names.length && request( names ) );
				} catch {
					stale = [];
				}
			}
		}

		function refreshLater( item ) {
			if ( entries.get( item.name )?.[ 0 ] <= Date.now() / 1000 && ! item.fresh ) {
				stale.push( item );
				clearTimeout( refreshTimer );
				refreshTimer = setTimeout( refresh, 1000 );
			}
		}

		async function readIndex() {
			try {
				const signal = window.AbortSignal?.timeout?.( 3000 );
				const response = await fetch( tiles.files + '.json', { cache: 'no-cache', signal, referrerPolicy } );
				for ( const [ name, entry ] of Object.entries( response.ok ? await response.json() : {} ) ) {
					entries.set( name, entry );
				}
			} catch {
				// Without an index every tile is requested from WordPress, which also restores the file.
			}
		}

		return async function load( item ) {
			await ( index ??= readIndex() );
			if ( filesWork === false ) {
				show( item, single( item.name ) );
				return;
			}
			if ( entries.get( item.name )?.[ 1 ] > Date.now() / 1000 ) {
				showFile( item );
				return;
			}
			queue.push( item );
			clearTimeout( timer );
			timer = setTimeout( flush, 10 );
		};
	}

	function serverLayer( map, pins, tiles, options ) {
		const size = 256;
		const limit = tiles.margin * size;
		function constrain() {
			const half = map.getSize().divideBy( 2 );
			const padding = [ half.x, half.y ].map( ( value ) => Math.min( limit - 2, value + 128 ) );
			const area = extent( map, pins, map.getZoom(), padding );
			const bounds = L.latLngBounds( map.unproject( area.min ), map.unproject( area.max ) );
			map.panInsideBounds( bounds, { animate: false } );
			map.setMaxBounds( bounds );
		}
		// Avoid zooming out past a single world unless needed to fit the pins.
		const worldZoom = Math.ceil( Math.log2( map.getSize().x / size ) );
		map.setMinZoom( Math.max( tiles.minZoom, Math.min( map.getZoom(), worldZoom ) ) );
		map.on( 'zoomend resize', constrain );
		constrain();

		// Leaflet can request tiles during a pinch or resize before maxBounds settles.
		// Check the actual tile, including the world edges, before creating an image.
		const load = tiles.files && tileStore( tiles, ( name ) => {
			const [ z, x, y ] = name.split( '/' );
			return L.Util.template( tiles.url, { z, x, y } );
		} );
		const ServerTiles = L.TileLayer.extend( {
			createTile( coords, done ) {
				if ( ! load ) {
					return L.TileLayer.prototype.createTile.call( this, coords, done );
				}
				const tile = document.createElement( 'img' );
				tile.alt = '';
				tile.referrerPolicy = this.options.referrerPolicy;
				load( { tile, done, name: [ coords.z, coords.x, coords.y ].join( '/' ) } );
				return tile;
			},
			_isValidTile( coords ) {
				if ( coords.x < 0 || coords.x >= 2 ** coords.z || ! L.TileLayer.prototype._isValidTile.call( this, coords ) ) {
					return false;
				}
				const area = extent( map, pins, coords.z, [ limit, limit ] );
				const corner = coords.multiplyBy( size );
				return area.overlaps( L.bounds( corner, corner.add( [ size, size ] ) ) );
			}
		} );
		return new ServerTiles( tiles.url, { ...options, noWrap: true, updateWhenZooming: false } );
	}

	function addLogo( map ) {
		const logo = L.control( { position: 'bottomleft' } );
		logo.onAdd = () => {
			const link = document.createElement( 'a' );
			link.href = 'https://www.maptiler.com/';
			link.className = 'atquest-location-map-logo';
			const image = document.createElement( 'img' );
			image.alt = 'MapTiler';
			image.referrerPolicy = 'strict-origin-when-cross-origin';
			image.src = 'https://api.maptiler.com/resources/logo.svg';
			link.append( image );
			return link;
		};
		return logo.addTo( map );
	}

	function createMap( canvas, config ) {
		const tiles = config.tiles;
		const reduced = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		const MapView = L.Map.extend( {
			_initEvents( remove ) {
				// All copies of Leaflet share one listener list on window. Their own numbers can collide.
				this._onResize._leaflet_id = 'atquest-location-map-' + L.stamp( this );
				L.Map.prototype._initEvents.call( this, remove );
			},
			panBy( offset, options ) {
				return L.Map.prototype.panBy.call( this, offset, reduced ? { ...options, animate: false } : options );
			}
		} );
		const map = new MapView( canvas, {
			dragging: ! L.Browser.mobile,
			scrollWheelZoom: false,
			zoomControl: false,
			maxBoundsViscosity: 1,
			minZoom: tiles.minZoom,
			maxZoom: tiles.maxZoom,
			zoomAnimation: ! reduced && ! tiles.server,
			fadeAnimation: ! reduced,
			markerZoomAnimation: ! reduced,
			inertia: ! reduced
		} );
		map.attributionControl.setPrefix( false );
		L.control.zoom( { zoomInTitle: config.zoomIn, zoomOutTitle: config.zoomOut } ).addTo( map );
		const pins = addPins( map, config );
		map.on( 'click', () => map.scrollWheelZoom.enable() );
		canvas.addEventListener( 'mouseleave', () => map.scrollWheelZoom.disable() );
		const options = {
			attribution: tiles.attribution,
			minZoom: tiles.minZoom,
			maxZoom: tiles.maxZoom,
			bounds: tiles.bounds,
			// Providers identify a site by its origin. A stricter site policy would get every tile refused.
			referrerPolicy: 'strict-origin-when-cross-origin'
		};
		const layer = tiles.server ? serverLayer( map, pins, tiles, options ) : L.tileLayer( tiles.url, options );
		return { map, layer };
	}

	// Clamp to the last day of the target month, including February.
	function expiry() {
		const date = new Date();
		const day = date.getUTCDate();
		date.setUTCMonth( date.getUTCMonth() + 7, 0 );
		return date.setUTCDate( Math.min( day, date.getUTCDate() ) );
	}

	function choice( { site, tiles } ) {
		const key = 'atquest-location-map:' + site;
		const provider = tiles.id === 'custom' ? 'custom:' + tiles.provider : tiles.id;

		function clear() {
			try {
				window.localStorage.removeItem( key );
			} catch {
				// Storage can be blocked even when reading the property.
			}
		}

		function read() {
			try {
				const raw = window.localStorage.getItem( key );
				if ( raw === null ) {
					return false;
				}
				const saved = JSON.parse( raw );
				if ( tiles.remember && saved?.provider === provider && Object.keys( saved ).length === 2 &&
					Number.isSafeInteger( saved.expires ) && saved.expires > Date.now() && saved.expires <= expiry() ) {
					return true;
				}
			} catch {
				// Treat malformed or inaccessible data as no choice.
			}
			clear();
			return false;
		}

		function save() {
			try {
				window.localStorage.setItem( key, JSON.stringify( { provider, expires: expiry() } ) );
			} catch {
				// A full or disabled store must not prevent a manual load.
			}
		}
		return { read, save, clear };
	}

	function complianzDecision( { category, tiles } ) {
		if ( ! window.cmplz_get_cookie || ! window.cmplz_has_consent || ! window.complianz ) {
			return 'pending';
		}
		const value = window.cmplz_get_cookie( category );
		if ( tiles.id === 'osm' && window.cmplz_has_service_consent ) {
			// The service API falls back to the category for absent keys. Only
			// consult an explicit service override (7.5.9 registers the plural).
			let services;
			try {
				services = JSON.parse( window.cmplz_get_cookie( 'consented_services' ) || '{}' );
			} catch {
				// Complianz falls back to the category for an unreadable service cookie.
			}
			for ( const id of [ 'openstreetmaps', 'openstreetmap' ] ) {
				if ( typeof services?.[ id ] === 'boolean' ) {
					return window.cmplz_has_service_consent( id, category ) ? 'allow' : 'deny';
				}
			}
		}
		if ( value === 'deny' ) {
			return 'deny';
		}
		return value === 'allow' && window.cmplz_has_consent( category ) ? 'allow' : 'unset';
	}

	function wpDecision( { category } ) {
		if ( ! window.wp_has_consent || ! window.consent_api_get_cookie || ! window.consent_api ) {
			return 'pending';
		}
		const value = window.consent_api_get_cookie( window.consent_api.cookie_prefix + '_' + category );
		if ( value === 'deny' ) {
			return 'deny';
		}
		// The API also returns true without a type and for opt-out by default.
		const dynamic = typeof window.wp_consent_type !== 'undefined';
		if ( window.waitfor_consent_hook && ! dynamic ) {
			return 'pending';
		}
		const type = dynamic ? window.wp_consent_type : window.wp_fallback_consent_type;
		return type && value === 'allow' && window.wp_has_consent( category ) ? 'allow' : 'unset';
	}

	function watchConsent( config, change ) {
		const complianz = config.consent === 'complianz';
		const events = complianz ?
			[ 'cmplz_status_change', 'cmplz_status_change_service', 'cmplz_fire_categories', 'cmplz_revoke' ] :
			[ 'wp_listen_for_consent_change', 'wp_consent_type_defined' ];
		let previous = 'pending';

		function sync( event ) {
			const withdrawn = event?.type === 'cmplz_revoke' ||
				( event?.type === 'wp_listen_for_consent_change' && event.detail?.[ config.category ] === 'deny' );
			let decision = 'deny';
			if ( ! withdrawn ) {
				try {
					decision = complianz ? complianzDecision( config ) : wpDecision( config );
				} catch {
					// Cookie access failed. Keep the manual button available.
					return;
				}
			}
			if ( decision === 'pending' ) {
				return;
			}
			document.removeEventListener( 'load', sync, true );
			if ( decision !== previous || withdrawn ) {
				change( decision, previous );
				previous = decision;
			}
		}

		for ( const event of events ) {
			document.addEventListener( event, sync );
		}
		// A deferred API can arrive without announcing a consent change.
		document.addEventListener( 'load', sync, true );
		document.addEventListener( 'DOMContentLoaded', sync, { once: true } );
		sync();
	}

	function render( canvas ) {
		const config = JSON.parse( canvas.dataset.atquestLocationMap );
		const container = canvas.parentElement;
		const prompt = container.querySelector( '.atquest-location-map-prompt' );
		const button = prompt.querySelector( 'button' );
		const status = container.querySelector( '[role="status"]' );
		const off = container.querySelector( '.atquest-location-map-off' );
		const remember = prompt.querySelector( 'input' );
		const storage = choice( config );
		let remembered = storage.read();
		let stopped = false;
		let decision = config.consent === 'none' ? 'unset' : 'pending';
		let view;
		let logo;
		let errors;

		function allow( focus = true ) {
			if ( ! canvas.hidden ) {
				return;
			}
			prompt.hidden = true;
			canvas.hidden = false;
			off.hidden = false;
			errors = 0;
			if ( ! view ) {
				view = createMap( canvas, config );
				view.layer.on( 'tileerror', () => {
					if ( ! canvas.hidden && ++errors === 3 ) {
						status.textContent = config.error;
					}
				} );
			}
			view.map.invalidateSize( { animate: false } );
			view.layer.addTo( view.map );
			if ( config.tiles.maptiler ) {
				logo = addLogo( view.map );
			}
			if ( focus ) {
				canvas.focus();
			}
		}

		function revoke() {
			remembered = false;
			storage.clear();
			if ( remember ) {
				remember.checked = false;
			}
			const focused = canvas.contains( document.activeElement ) || document.activeElement === off;
			off.hidden = true;
			canvas.hidden = true;
			view?.map.closePopup();
			view?.layer.remove();
			logo?.remove();
			status.textContent = '';
			prompt.hidden = false;
			if ( focused ) {
				button.focus();
			}
		}

		if ( L.Browser.mobile ) {
			const hint = canvas.querySelector( '.atquest-location-map-hint' );
			let timer;
			canvas.addEventListener( 'touchstart', ( event ) => {
				clearTimeout( timer );
				hint.classList.toggle( 'atquest-location-map-visible', event.touches.length === 1 );
				timer = setTimeout( () => hint.classList.remove( 'atquest-location-map-visible' ), 1200 );
			}, { passive: true } );
		}
		container.atquestLocationMap = { allow, revoke };
		container.querySelector( '.atquest-location-map-list' ).hidden = ! config.list;
		button.addEventListener( 'click', () => {
			if ( remember?.checked && decision !== 'deny' ) {
				storage.save();
			}
			allow();
		} );
		off.addEventListener( 'click', () => {
			stopped = true;
			revoke();
			button.focus();
		} );
		prompt.hidden = false;
		if ( config.consent === 'none' ) {
			if ( config.tiles.autoload || remembered ) {
				allow( false );
			}
			return;
		}
		watchConsent( config, ( current, previous ) => {
			decision = current;
			if ( current === 'deny' || ( previous === 'allow' && current === 'unset' ) ) {
				revoke();
			} else if ( ! stopped && ( current === 'allow' || remembered ) ) {
				allow( false );
			}
		} );
	}

	function start() {
		L = window.atquestLocationMapLeaflet;
		if ( ! L || document.readyState === 'loading' ) {
			return;
		}
		document.removeEventListener( 'load', start, true );
		document.removeEventListener( 'DOMContentLoaded', start );
		document.querySelectorAll( '.atquest-location-map-canvas[data-atquest-location-map]' ).forEach( render );
	}
	document.addEventListener( 'DOMContentLoaded', start );
	document.addEventListener( 'load', start, true );
	start();
}() );
