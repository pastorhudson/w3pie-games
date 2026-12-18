/* W3PIE Crossword Archive block, editor side. Plain JavaScript, no build step. */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'w3pie/crossword-archive', {
		edit: function ( props ) {
			var count = props.attributes.count || 10;
			return el(
				wp.element.Fragment,
				null,
				el(
					wp.blockEditor.InspectorControls,
					null,
					el(
						wp.components.PanelBody,
						{ title: __( 'Archive', 'w3pie-games' ) },
						el( wp.components.RangeControl, {
							label: __( 'Puzzles to list', 'w3pie-games' ),
							min: 1,
							max: 100,
							value: count,
							onChange: function ( value ) {
								props.setAttributes( { count: value || 10 } );
							},
						} )
					)
				),
				el(
					'div',
					wp.blockEditor.useBlockProps(),
					el( wp.components.Placeholder, {
						icon: 'list-view',
						label: __( 'W3PIE Crossword Archive', 'w3pie-games' ),
						instructions: __( 'Lists the newest published crosswords:', 'w3pie-games' ) + ' ' + count,
					} )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
