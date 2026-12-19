/**
 * W3PIE Games embed, on the other website: fits each
 * <iframe data-w3pie-games> to the height of the cards inside it. It only
 * listens for the height message from those frames and changes nothing else.
 */
( function () {
	'use strict';

	if ( window.W3PIEGamesEmbed ) {
		return;
	}
	window.W3PIEGamesEmbed = true;

	window.addEventListener( 'message', function ( ev ) {
		var d = ev.data;
		if ( ! d || d.type !== 'w3pie-games:height' ) {
			return;
		}
		var h = parseInt( d.height, 10 );
		if ( ! ( h > 40 && h < 4000 ) ) {
			return;
		}
		var frames = document.querySelectorAll( 'iframe[data-w3pie-games]' );
		for ( var i = 0; i < frames.length; i++ ) {
			if ( frames[ i ].contentWindow === ev.source ) {
				frames[ i ].style.height = h + 'px';
			}
		}
	} );
} )();
