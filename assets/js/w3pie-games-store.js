/**
 * W3PIE Games shared progress store.
 *
 * Every game saves its progress through this, in the visitor's browser
 * (localStorage). Nothing is sent to the server. Keys look like
 * "w3pie-games:<game>:<id>". A later scoreboard can read the same records.
 */
( function ( window ) {
	'use strict';

	var PREFIX = 'w3pie-games:';
	var memory = {};

	function storage() {
		try {
			var s = window.localStorage;
			var probe = PREFIX + '__probe';
			s.setItem( probe, '1' );
			s.removeItem( probe );
			return s;
		} catch ( e ) {
			return null; // Private mode or storage turned off: keep progress for this visit only.
		}
	}

	var backend = storage();

	var store = {
		get: function ( key, fallback ) {
			var raw = backend ? backend.getItem( PREFIX + key ) : memory[ key ];
			if ( raw === null || raw === undefined ) {
				return fallback === undefined ? null : fallback;
			}
			try {
				return JSON.parse( raw );
			} catch ( e ) {
				return fallback === undefined ? null : fallback;
			}
		},
		set: function ( key, value ) {
			var raw = JSON.stringify( value );
			if ( backend ) {
				try {
					backend.setItem( PREFIX + key, raw );
					return true;
				} catch ( e ) {
					// Storage full: fall through to memory.
				}
			}
			memory[ key ] = raw;
			return false;
		},
		remove: function ( key ) {
			if ( backend ) {
				backend.removeItem( PREFIX + key );
			}
			delete memory[ key ];
		},
		persistent: !! backend,
	};

	window.W3PIEGames = window.W3PIEGames || {};
	window.W3PIEGames.store = store;
} )( window );
