/* W3PIE Games List block, editor side. Plain JavaScript, no build step. */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var TextareaControl = wp.components.TextareaControl;
	var Placeholder = wp.components.Placeholder;

	wp.blocks.registerBlockType( 'w3pie/games-list', {
		edit: function ( props ) {
			return el(
				wp.element.Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Introduction', 'w3pie-games' ) },
						el( TextareaControl, {
							label: __( 'A line above the games (optional)', 'w3pie-games' ),
							value: props.attributes.intro || '',
							onChange: function ( value ) {
								props.setAttributes( { intro: value } );
							},
						} )
					)
				),
				el(
					'div',
					useBlockProps(),
					el( Placeholder, {
						icon: 'games',
						label: __( 'W3PIE Games List', 'w3pie-games' ),
						instructions: __( 'Lists every W3PIE game set up on this site, with its picture, what it is and a button to play. Preview the page to see it.', 'w3pie-games' ),
					} )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
