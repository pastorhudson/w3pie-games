/* W3PIE Call Sign of the Day block, editor side. Plain JavaScript, no build step. */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var Placeholder = wp.components.Placeholder;

	wp.blocks.registerBlockType( 'w3pie/callsign', {
		edit: function () {
			return el(
				'div',
				useBlockProps(),
				el( Placeholder, {
					icon: 'games',
					label: __( 'W3PIE Call Sign of the Day', 'w3pie-games' ),
					instructions: __( 'Shows today\'s member. Preview the page to play it. The members are set under W3PIE Games > Settings.', 'w3pie-games' ),
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
