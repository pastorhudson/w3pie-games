/**
 * W3PIE Games embed, inside the frame: tells the page around the frame how
 * tall the cards are, so assets/js/embed.js there can fit the frame to them.
 * The message holds only a height.
 */
( function () {
	'use strict';

	if ( window.parent === window ) {
		return;
	}

	var last = 0;

	function send() {
		var box = document.querySelector( '.w3pie-embed' ) || document.body;
		var h = Math.ceil( box.getBoundingClientRect().height );
		if ( h > 0 && h !== last ) {
			last = h;
			window.parent.postMessage( { type: 'w3pie-games:height', height: h }, '*' );
		}
	}

	function start() {
		send();
		if ( window.ResizeObserver ) {
			new window.ResizeObserver( send ).observe( document.querySelector( '.w3pie-embed' ) || document.body );
		}
		window.addEventListener( 'resize', send );
		window.addEventListener( 'load', send );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
