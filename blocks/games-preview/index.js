/* W3PIE Games Preview block, editor side. Plain JavaScript, no build step. */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var Placeholder = wp.components.Placeholder;

	wp.blocks.registerBlockType( 'w3pie/games-preview', {
		edit: function ( props ) {
			return el(
				wp.element.Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Heading', 'w3pie-games' ) },
						el( TextControl, {
							label: __( 'Heading above the cards (optional)', 'w3pie-games' ),
							value: props.attributes.title || '',
							onChange: function ( value ) {
								props.setAttributes( { title: value } );
							},
						} )
					)
				),
				el(
					'div',
					useBlockProps(),
					el( Placeholder, {
						icon: 'games',
						label: __( 'W3PIE Games Preview', 'w3pie-games' ),
						instructions: __( 'Shows cards for today\'s call sign game and this week\'s crossword, with each visitor\'s progress. Each card links to its game. Preview the page to see them.', 'w3pie-games' ),
					} )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
