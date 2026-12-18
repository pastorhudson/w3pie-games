/* W3PIE Crossword block, editor side. Plain JavaScript, no build step. */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var Placeholder = wp.components.Placeholder;

	wp.blocks.registerBlockType( 'w3pie/crossword', {
		edit: function ( props ) {
			var id = props.attributes.puzzleId || 0;
			return el(
				wp.element.Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Puzzle', 'w3pie-games' ) },
						el( TextControl, {
							label: __( 'Puzzle ID', 'w3pie-games' ),
							help: __( 'Leave at 0 to show the newest published puzzle, or the puzzle this page belongs to.', 'w3pie-games' ),
							type: 'number',
							min: 0,
							value: String( id ),
							onChange: function ( value ) {
								props.setAttributes( { puzzleId: parseInt( value, 10 ) || 0 } );
							},
						} )
					)
				),
				el(
					'div',
					useBlockProps(),
					el( Placeholder, {
						icon: 'games',
						label: __( 'W3PIE Crossword', 'w3pie-games' ),
						instructions: id
							? __( 'Shows crossword #', 'w3pie-games' ) + id + '. ' + __( 'Preview the page to play it.', 'w3pie-games' )
							: __( 'Shows the newest published weekly crossword. Preview the page to play it.', 'w3pie-games' ),
					} )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
