/**
 * W3PIE Games Preview, front end. Plain JavaScript, no build step.
 *
 * Fills each card with the visitor's saved progress from this browser
 * (W3PIEGames.store): coloured squares for the call sign tries (never the
 * letters), and how much of the crossword is filled in. If a page cache kept
 * an earlier day's page, it loads today's member, like the game does.
 */
( function ( window, document ) {
	'use strict';

	function api() {
		return ( window.W3PIEGames && window.W3PIEGames.Callsign ) || null;
	}

	function store() {
		return ( window.W3PIEGames && window.W3PIEGames.store ) || null;
	}

	function set( card, cls, text ) {
		var el = card.querySelector( '.w3pie-preview__' + cls );
		if ( el ) {
			el.textContent = text;
		}
		return el;
	}

	/* ------------------------------------------------------------------ */
	/* Call sign card                                                       */
	/* ------------------------------------------------------------------ */

	/** Progress for a day: null, or { tries, max, won, done, results }. */
	function callsignProgress( day ) {
		var s = store();
		var cs = api();
		if ( ! s || ! cs || ! day ) {
			return null;
		}
		var state = s.get( day.storageKey );
		if ( ! state || ! state.guesses || state.length !== day.length || ! state.guesses.length ) {
			return null;
		}
		var answer = cs.decode( day.code, day.date );
		var guesses = state.guesses.slice( 0, day.guesses );
		var won = guesses[ guesses.length - 1 ] === answer;
		return {
			tries: guesses.length,
			max: day.guesses,
			won: won,
			done: won || guesses.length >= day.guesses,
			results: guesses.map( function ( g ) {
				return cs.score( g, answer );
			} ),
		};
	}

	function drawCallsign( card, day ) {
		var p = callsignProgress( day );
		var cs = api();
		set( card, 'name', day.name );
		var art = card.querySelector( '.w3pie-preview__art' );
		art.innerHTML = '';
		// The whole board: played rows in colour, the tries left as outlines.
		var rows = p ? p.results.slice() : [];
		while ( rows.length < day.guesses ) {
			rows.push( null );
		}
		rows.forEach( function ( result ) {
			var row = document.createElement( 'span' );
			row.className = 'w3pie-preview__row';
			for ( var i = 0; i < day.length; i++ ) {
				var tile = document.createElement( 'span' );
				tile.className = 'w3pie-preview__tile';
				if ( result ) {
					tile.setAttribute( 'data-state', result[ i ] );
				}
				row.appendChild( tile );
			}
			art.appendChild( row );
		} );
		card.classList.toggle( 'is-won', !! ( p && p.won ) );
		card.classList.toggle( 'is-lost', !! ( p && p.done && ! p.won ) );
		card.classList.toggle( 'is-started', !! p );

		var streak = 0;
		var s = store();
		if ( s && cs ) {
			streak = cs.currentStreak( s.get( 'callsign:stats', {} ), day.date );
		}
		var streakText = streak > 1 ? ' Your streak: ' + streak + ' days.' : '';
		if ( ! p ) {
			set( card, 'status', day.guesses + ' tries to name a club member\u2019s call sign. A new member every day.' + streakText );
			set( card, 'cta', 'Play today\u2019s game' );
		} else if ( p.won ) {
			set( card, 'status', 'You solved today\u2019s in ' + p.tries + ( p.tries === 1 ? ' try.' : ' tries.' ) + streakText + ' Practice the rest of the club anytime.' );
			set( card, 'cta', 'See your result' );
		} else if ( p.done ) {
			set( card, 'status', 'Out of tries today. See who it was, then practice with the rest of the club.' );
			set( card, 'cta', 'See the answer' );
		} else {
			set( card, 'status', p.tries + ' of ' + p.max + ' tries used. You can still get it!' );
			set( card, 'cta', 'Keep playing' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Crossword card                                                       */
	/* ------------------------------------------------------------------ */

	function drawCrossword( card, week ) {
		var s = store();
		var state = s ? s.get( week.storageKey ) : null;
		var filled = 0;
		if ( state && state.letters ) {
			state.letters.forEach( function ( l ) {
				if ( l ) {
					filled++;
				}
			} );
		}
		var pct = week.cells ? Math.min( 100, Math.round( ( 100 * filled ) / week.cells ) ) : 0;
		var solved = !! ( state && state.solved );
		var size = ( week.rows || 0 ) * ( week.cols || 0 );
		var saved = state && state.letters && state.letters.length === size ? state.letters : null;
		Array.prototype.forEach.call( card.querySelectorAll( '.w3pie-preview__sq[data-i]' ), function ( sq ) {
			var l = saved ? String( saved[ Number( sq.getAttribute( 'data-i' ) ) ] || '' ) : '';
			sq.textContent = l.toUpperCase().replace( /[^A-Z0-9]/g, '' ).slice( 0, 1 );
		} );
		var fill = card.querySelector( '.w3pie-preview__fill' );
		if ( fill ) {
			fill.style.width = ( solved ? 100 : pct ) + '%';
		}
		card.classList.toggle( 'is-won', solved );
		card.classList.toggle( 'is-started', filled > 0 );
		if ( solved ) {
			set( card, 'status', 'You solved this week\u2019s puzzle. A new one comes Monday.' );
			set( card, 'cta', 'See your puzzle' );
		} else if ( filled > 0 ) {
			set( card, 'status', pct + '% filled in. Pick up where you left off.' );
			set( card, 'cta', 'Keep solving' );
		}
	}

	/* ------------------------------------------------------------------ */

	function Preview( root ) {
		this.root = root;
		this.data = JSON.parse( root.getAttribute( 'data-w3pie-preview' ) );
		this.draw();
		this.checkDay();
		var self = this;
		// Progress may change in another tab, or when coming back from a game.
		window.addEventListener( 'pageshow', function () {
			self.draw();
		} );
		document.addEventListener( 'visibilitychange', function () {
			if ( document.visibilityState === 'visible' ) {
				self.draw();
				self.checkDay();
			}
		} );
	}

	Preview.prototype.draw = function () {
		var c = this.root.querySelector( '.w3pie-preview__card--callsign' );
		var x = this.root.querySelector( '.w3pie-preview__card--crossword' );
		if ( c && this.data.callsign ) {
			drawCallsign( c, this.data.callsign );
		}
		if ( x && this.data.crossword ) {
			drawCrossword( x, this.data.crossword );
		}
	};

	/** A cached page from an earlier day: load today's member. */
	Preview.prototype.checkDay = function () {
		var day = this.data.callsign;
		var cs = api();
		var self = this;
		if ( ! day || ! cs || ! day.rest || ! window.fetch || this.loading ) {
			return;
		}
		var today = cs.siteToday( day.timezone, day.offset ).date;
		if ( today <= day.date ) {
			return;
		}
		this.loading = true;
		window
			.fetch( day.rest + ( day.rest.indexOf( '?' ) === -1 ? '?' : '&' ) + 'date=' + today, { credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.ok ? r.json() : null;
			} )
			.then( function ( fresh ) {
				self.loading = false;
				if ( fresh && fresh.code && fresh.date > day.date ) {
					fresh.url = day.url;
					self.data.callsign = fresh;
					self.draw();
				}
			} )
			.catch( function () {
				self.loading = false;
			} );
	};

	function init() {
		var roots = document.querySelectorAll( '.w3pie-preview[data-w3pie-preview]' );
		Array.prototype.forEach.call( roots, function ( root ) {
			if ( root.w3piePreview ) {
				return;
			}
			try {
				root.w3piePreview = new Preview( root );
			} catch ( e ) {
				if ( window.console ) {
					window.console.error( 'W3PIE games preview failed to start', e );
				}
			}
		} );
	}

	window.W3PIEGames = window.W3PIEGames || {};
	window.W3PIEGames.Preview = Preview;

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )( window, document );
