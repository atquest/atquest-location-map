( function ( wp, preview ) {
	'use strict';

	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, RangeControl, ToggleControl } = wp.components;
	const { __, sprintf } = wp.i18n;

	wp.blocks.registerBlockType( 'atquest/location-map', {
		edit( { attributes, setAttributes } ) {
			const title = __( 'atQuest Location Map', 'atquest-location-map' );
			return el( Fragment, null,
				el( InspectorControls, null,
					el( PanelBody, { title },
						el( RangeControl, {
							label: __( 'Height in pixels', 'atquest-location-map' ),
							min: 250, max: 1200, value: attributes.height,
							onChange: ( height ) => setAttributes( { height } )
						} ),
						el( RangeControl, {
							label: __( 'Maximum initial zoom', 'atquest-location-map' ),
							min: 0, max: 30, value: attributes.zoom,
							onChange: ( zoom ) => setAttributes( { zoom } )
						} ),
						el( ToggleControl, {
							label: __( 'Show location list', 'atquest-location-map' ),
							checked: attributes.list,
							onChange: ( list ) => setAttributes( { list } )
						} )
					)
				),
				el( 'div', useBlockProps( { style: { padding: '1em', border: '1px solid currentColor' } } ),
					el( 'strong', null, title ),
					// translators: %d: number of public locations.
					el( 'p', null, sprintf( __( 'Locations on the map: %d', 'atquest-location-map' ), preview.count ) ),
					preview.settings && el( 'a', { href: preview.settings, target: '_blank', rel: 'noopener' },
						__( 'Map settings', 'atquest-location-map' ) )
				)
			);
		},
		save: () => null
	} );
}( window.wp, window.atquestLocationMapPreview ) );
