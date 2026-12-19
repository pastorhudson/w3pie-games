/**
 * W3PIE Call Sign of the Day, front end. Plain JavaScript, no build step.
 *
 * Shows a club member's name; the player has a few tries to type that
 * member's call sign. Each try colours its tiles: green for the right
 * character in the right place, yellow for a character that's in the call
 * sign somewhere else, grey for one that isn't. Progress and stats are saved
 * in the browser through W3PIEGames.store.
 */
( function ( window, document ) {
	'use strict';

	var RIGHT = 'right';
	var PLACE = 'place';
	var NONE = 'none';
	var STATS_KEY = 'callsign:stats';
	var KEY_ROWS = [ '1234567890', 'QWERTYUIOP', 'ASDFGHJKL', '+ZXCVBNM-' ]; // + is Enter, - is Delete.

	function store() {
		return ( window.W3PIEGames && window.W3PIEGames.store ) || null;
	}

	/* ------------------------------------------------------------------ */
	/* Pure helpers (also used by tests)                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Score a guess: right place first, then characters found elsewhere,
	 * each one used only as often as it appears in the answer. Same rules
	 * as Daily::score() in PHP.
	 */
	function score( guess, answer ) {
		var out = [];
		var left = {};
		var i;
		guess = String( guess ).toUpperCase();
		answer = String( answer ).toUpperCase();
		for ( i = 0; i < answer.length; i++ ) {
			if ( guess.charAt( i ) === answer.charAt( i ) ) {
				out[ i ] = RIGHT;
			} else {
				out[ i ] = NONE;
				left[ answer.charAt( i ) ] = ( left[ answer.charAt( i ) ] || 0 ) + 1;
			}
		}
		for ( i = 0; i < answer.length; i++ ) {
			var ch = guess.charAt( i );
			if ( out[ i ] !== RIGHT && left[ ch ] ) {
				out[ i ] = PLACE;
				left[ ch ]--;
			}
		}
		return out;
	}

	/** Undo Daily::encode(). */
	function decode( code, date ) {
		var raw = window.atob( code );
		var out = '';
		for ( var i = 0; i < raw.length; i++ ) {
			out += String.fromCharCode( raw.charCodeAt( i ) ^ date.charCodeAt( i % date.length ) );
		}
		return out;
	}

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	/** Offset in seconds from a time zone written like "+05:00" or "UTC-4", or null. */
	function parseOffset( tz ) {
		var m = /^(?:UTC)?([+-])(\d{1,2})(?::?(\d{2}))?$/.exec( String( tz || '' ) );
		if ( ! m ) {
			return null;
		}
		var secs = parseInt( m[ 2 ], 10 ) * 3600 + parseInt( m[ 3 ] || '0', 10 ) * 60;
		return m[ 1 ] === '-' ? -secs : secs;
	}

	/**
	 * The site's date now, and seconds until its next midnight.
	 *
	 * @param {string} timezone Site time zone: a name like America/New_York, or an offset.
	 * @param {number} offset   Site's offset in seconds when the page was made (fallback).
	 * @param {Date}   [now]
	 * @return {{date: string, secondsLeft: number}}
	 */
	function siteToday( timezone, offset, now ) {
		now = now || new Date();
		var parts = null;
		var fixed = parseOffset( timezone );
		if ( fixed === null && timezone && window.Intl && window.Intl.DateTimeFormat ) {
			try {
				parts = {};
				new window.Intl.DateTimeFormat( 'en-US', {
					timeZone: timezone,
					year: 'numeric',
					month: '2-digit',
					day: '2-digit',
					hour: '2-digit',
					minute: '2-digit',
					second: '2-digit',
					hourCycle: 'h23',
				} )
					.formatToParts( now )
					.forEach( function ( p ) {
						parts[ p.type ] = parseInt( p.value, 10 );
					} );
				parts.hour = parts.hour % 24;
			} catch ( e ) {
				parts = null;
			}
		}
		if ( ! parts ) {
			var shifted = new Date( now.getTime() + ( fixed !== null ? fixed : offset || 0 ) * 1000 );
			parts = {
				year: shifted.getUTCFullYear(),
				month: shifted.getUTCMonth() + 1,
				day: shifted.getUTCDate(),
				hour: shifted.getUTCHours(),
				minute: shifted.getUTCMinutes(),
				second: shifted.getUTCSeconds(),
			};
		}
		return {
			date: parts.year + '-' + pad( parts.month ) + '-' + pad( parts.day ),
			secondsLeft: 86400 - ( parts.hour * 3600 + parts.minute * 60 + parts.second ),
		};
	}

	/** The day before a Y-m-d date. */
	function dayBefore( date ) {
		var d = new Date( date + 'T12:00:00Z' );
		d.setUTCDate( d.getUTCDate() - 1 );
		return d.getUTCFullYear() + '-' + pad( d.getUTCMonth() + 1 ) + '-' + pad( d.getUTCDate() );
	}

	/**
	 * Stats after finishing a day's game. Returns the old stats when that day
	 * was already counted.
	 */
	function updateStats( stats, date, won, tries ) {
		stats = stats || {};
		var next = {
			played: stats.played || 0,
			won: stats.won || 0,
			streak: stats.streak || 0,
			best: stats.best || 0,
			last: stats.last || '',
			lastWon: stats.lastWon || '',
			tries: stats.tries || {},
		};
		if ( next.last && next.last >= date ) {
			return next;
		}
		next.played++;
		next.last = date;
		if ( won ) {
			next.won++;
			next.streak = next.lastWon === dayBefore( date ) ? next.streak + 1 : 1;
			next.lastWon = date;
			next.tries[ tries ] = ( next.tries[ tries ] || 0 ) + 1;
		} else {
			next.streak = 0;
		}
		next.best = Math.max( next.best, next.streak );
		return next;
	}

	/** Streak as of a date: it ends once a day is missed. */
	function currentStreak( stats, today ) {
		if ( ! stats || ! stats.lastWon ) {
			return 0;
		}
		return stats.lastWon === today || stats.lastWon === dayBefore( today ) ? stats.streak || 0 : 0;
	}

	/**
	 * The page's own address, without anything after ? or #, for sharing.
	 */
	function pageUrl() {
		var loc = window.location;
		return loc && /^https?:$/.test( loc.protocol ) ? loc.origin + loc.pathname : '';
	}

	function shareText( data, guesses, won, url ) {
		var marks = {};
		marks[ RIGHT ] = '\uD83D\uDFE9';
		marks[ PLACE ] = '\uD83D\uDFE8';
		marks[ NONE ] = '\u2B1C';
		var lines = [ 'W3PIE Call Sign ' + data.date + ' ' + ( won ? guesses.length : 'X' ) + '/' + data.guesses ];
		guesses.forEach( function ( g ) {
			lines.push(
				g.result
					.map( function ( r ) {
						return marks[ r ];
					} )
					.join( '' )
			);
		} );
		if ( url ) {
			lines.push( 'Play at ' + url );
		}
		return lines.join( '\n' );
	}

	/* ------------------------------------------------------------------ */
	/* The game                                                             */
	/* ------------------------------------------------------------------ */

	function Game( root ) {
		this.root = root;
		this.boardEl = root.querySelector( '.w3pie-callsign__board' );
		this.keyboardEl = root.querySelector( '.w3pie-callsign__keyboard' );
		this.statusEl = root.querySelector( '.w3pie-callsign__status' );
		this.resultEl = root.querySelector( '.w3pie-callsign__result' );
		this.nameEl = root.querySelector( '.w3pie-callsign__name' );
		this.dateEl = root.querySelector( '.w3pie-callsign__date' );
		this.hintEl = root.querySelector( '.w3pie-callsign__hint' );
		this.timer = null;

		this.buildKeyboard();
		this.bindKeys();
		this.load( JSON.parse( root.getAttribute( 'data-w3pie-callsign' ) ) );
		this.checkDay();
	}

	Game.prototype.load = function ( data ) {
		this.data = data;
		this.answer = decode( data.code, data.date );
		this.guesses = [];
		this.typed = '';
		this.done = false;
		this.won = false;
		this.root.style.setProperty( '--w3pie-len', String( data.length ) );
		this.root.style.setProperty( '--w3pie-rows', String( data.guesses ) );
		if ( this.nameEl ) {
			this.nameEl.textContent = data.name;
		}
		this.buildBoard();
		this.resetKeys();
		this.resultEl.hidden = true;
		this.status( '' );
		this.restore();
	};

	Game.prototype.buildBoard = function () {
		this.boardEl.innerHTML = '';
		this.rows = [];
		for ( var r = 0; r < this.data.guesses; r++ ) {
			var row = document.createElement( 'div' );
			row.className = 'w3pie-callsign__row';
			var tiles = [];
			for ( var c = 0; c < this.data.length; c++ ) {
				var tile = document.createElement( 'div' );
				tile.className = 'w3pie-callsign__tile';
				row.appendChild( tile );
				tiles.push( tile );
			}
			this.boardEl.appendChild( row );
			this.rows.push( { el: row, tiles: tiles } );
		}
	};

	Game.prototype.buildKeyboard = function () {
		var self = this;
		this.keys = {};
		this.keyboardEl.innerHTML = '';
		KEY_ROWS.forEach( function ( chars ) {
			var row = document.createElement( 'div' );
			row.className = 'w3pie-callsign__keyrow';
			chars.split( '' ).forEach( function ( ch ) {
				var b = document.createElement( 'button' );
				b.type = 'button';
				b.className = 'w3pie-callsign__key';
				if ( ch === '+' ) {
					b.setAttribute( 'data-key', 'Enter' );
					b.textContent = 'Enter';
					b.className += ' w3pie-callsign__key--wide';
				} else if ( ch === '-' ) {
					b.setAttribute( 'data-key', 'Backspace' );
					b.setAttribute( 'aria-label', 'Delete' );
					b.textContent = '\u232B';
					b.className += ' w3pie-callsign__key--wide';
				} else {
					b.setAttribute( 'data-key', ch );
					b.textContent = ch;
					self.keys[ ch ] = b;
				}
				row.appendChild( b );
			} );
			self.keyboardEl.appendChild( row );
		} );
		this.keyboardEl.addEventListener( 'click', function ( e ) {
			var b = e.target.closest ? e.target.closest( '[data-key]' ) : null;
			if ( b ) {
				self.press( b.getAttribute( 'data-key' ) );
				b.blur(); // So a later Enter on the keyboard doesn't press this key again.
			}
		} );
	};

	Game.prototype.resetKeys = function () {
		var self = this;
		Object.keys( this.keys ).forEach( function ( k ) {
			self.keys[ k ].removeAttribute( 'data-state' );
		} );
	};

	Game.prototype.bindKeys = function () {
		var self = this;
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.ctrlKey || e.metaKey || e.altKey || e.defaultPrevented ) {
				return;
			}
			var t = e.target;
			if ( t && ( /^(INPUT|TEXTAREA|SELECT)$/.test( t.tagName ) || t.isContentEditable ) ) {
				return; // Typing in a search box or a comment form.
			}
			if ( t && t.tagName === 'BUTTON' && ! self.root.contains( t ) && e.key === 'Enter' ) {
				return; // Enter on some other button on the page.
			}
			var key = e.key;
			if ( key === 'Enter' || key === 'Backspace' || /^[a-zA-Z0-9]$/.test( key ) ) {
				if ( self.press( key ) ) {
					e.preventDefault();
				}
			}
		} );
		this.root.addEventListener( 'click', function ( e ) {
			var b = e.target.closest ? e.target.closest( '[data-action="share"]' ) : null;
			if ( b ) {
				self.share();
			}
		} );
		document.addEventListener( 'visibilitychange', function () {
			if ( document.visibilityState === 'visible' ) {
				self.checkDay();
			}
		} );
	};

	/** Handle one key. Returns true when the game used it. */
	Game.prototype.press = function ( key ) {
		if ( this.done ) {
			return false;
		}
		if ( key === 'Enter' ) {
			this.submit();
			return true;
		}
		if ( key === 'Backspace' ) {
			this.typed = this.typed.slice( 0, -1 );
			this.drawTyped();
			return true;
		}
		if ( /^[a-zA-Z0-9]$/.test( key ) && this.typed.length < this.data.length ) {
			this.typed += key.toUpperCase();
			this.drawTyped();
			return true;
		}
		return /^[a-zA-Z0-9]$/.test( key );
	};

	Game.prototype.drawTyped = function () {
		var row = this.rows[ this.guesses.length ];
		if ( ! row ) {
			return;
		}
		for ( var i = 0; i < row.tiles.length; i++ ) {
			var ch = this.typed.charAt( i );
			row.tiles[ i ].textContent = ch;
			row.tiles[ i ].classList.toggle( 'is-filled', !! ch );
		}
		row.el.classList.remove( 'is-shaking' );
	};

	Game.prototype.shake = function ( message ) {
		var row = this.rows[ this.guesses.length ];
		this.status( message );
		if ( row ) {
			row.el.classList.remove( 'is-shaking' );
			void row.el.offsetWidth; // Restart the animation.
			row.el.classList.add( 'is-shaking' );
		}
	};

	Game.prototype.submit = function () {
		var guess = this.typed;
		if ( guess.length < this.data.length ) {
			this.shake( 'Type all ' + this.data.length + ' characters first.' );
			return;
		}
		if ( ! /[0-9]/.test( guess ) || ! /[A-Z]/.test( guess ) ) {
			this.shake( 'A call sign has letters and at least one digit.' );
			return;
		}
		var result = score( guess, this.answer );
		this.guesses.push( { guess: guess, result: result } );
		this.typed = '';
		this.paintRow( this.guesses.length - 1 );
		this.won = guess === this.answer;
		this.done = this.won || this.guesses.length >= this.data.guesses;
		this.save();
		if ( this.done ) {
			this.finish( true );
		} else {
			this.status( this.describe( guess, result ) + ' ' + ( this.data.guesses - this.guesses.length ) + ' tries left.' );
		}
	};

	Game.prototype.describe = function ( guess, result ) {
		var words = { right: 'right', place: 'somewhere else', none: 'not in it' };
		return result
			.map( function ( r, i ) {
				return guess.charAt( i ) + ' ' + words[ r ];
			} )
			.join( ', ' ) + '.';
	};

	Game.prototype.paintRow = function ( index ) {
		var g = this.guesses[ index ];
		var row = this.rows[ index ];
		var rank = { none: 1, place: 2, right: 3 };
		var self = this;
		g.result.forEach( function ( r, i ) {
			var tile = row.tiles[ i ];
			var ch = g.guess.charAt( i );
			tile.textContent = ch;
			tile.classList.add( 'is-filled' );
			tile.setAttribute( 'data-state', r );
			tile.setAttribute( 'aria-label', ch + ', ' + ( r === RIGHT ? 'right place' : r === PLACE ? 'in the call sign, another place' : 'not in the call sign' ) );
			var key = self.keys[ ch ];
			if ( key && ( rank[ r ] || 0 ) > ( rank[ key.getAttribute( 'data-state' ) ] || 0 ) ) {
				key.setAttribute( 'data-state', r );
			}
		} );
		row.el.setAttribute( 'aria-label', 'Try ' + ( index + 1 ) + ': ' + g.guess );
	};

	Game.prototype.finish = function ( fresh ) {
		var s = store();
		var stats = s ? s.get( STATS_KEY, {} ) : {};
		if ( fresh && s ) {
			stats = updateStats( stats, this.data.date, this.won, this.guesses.length );
			s.set( STATS_KEY, stats );
		}
		this.root.classList.toggle( 'is-won', this.won );
		this.root.classList.toggle( 'is-lost', ! this.won );
		this.resultEl.querySelector( '.w3pie-callsign__answer' ).textContent =
			( this.won ? 'You got it! ' : 'Out of tries. ' ) + this.data.name + ' is ' + this.answer + '.';
		this.status( this.won ? 'Solved in ' + this.guesses.length + ( this.guesses.length === 1 ? ' try.' : ' tries.' ) : 'The call sign was ' + this.answer + '.' );
		var played = stats.played || 0;
		this.resultEl.querySelector( '.w3pie-callsign__stats' ).textContent = played
			? 'Played ' + played + ', won ' + Math.round( ( 100 * ( stats.won || 0 ) ) / played ) + '%, streak ' + currentStreak( stats, this.data.date ) + ', best streak ' + ( stats.best || 0 ) + '.'
			: '';
		this.resultEl.hidden = false;
		this.tick();
	};

	/** Countdown to the next member. */
	Game.prototype.tick = function () {
		var self = this;
		var el = this.resultEl.querySelector( '.w3pie-callsign__next' );
		window.clearTimeout( this.timer );
		var now = siteToday( this.data.timezone, this.data.offset );
		if ( now.date > this.data.date ) {
			el.textContent = 'A new member is ready.';
			this.checkDay();
			return;
		}
		var left = now.secondsLeft;
		el.textContent =
			'Next member in ' + Math.floor( left / 3600 ) + 'h ' + pad( Math.floor( ( left % 3600 ) / 60 ) ) + 'm.';
		this.timer = window.setTimeout( function () {
			self.tick();
		}, 30000 );
	};

	Game.prototype.save = function () {
		var s = store();
		if ( s ) {
			s.set( this.data.storageKey, {
				v: 1,
				length: this.data.length,
				guesses: this.guesses.map( function ( g ) {
					return g.guess;
				} ),
			} );
		}
	};

	Game.prototype.restore = function () {
		var s = store();
		var state = s ? s.get( this.data.storageKey ) : null;
		var self = this;
		if ( ! state || ! state.guesses || state.length !== this.data.length ) {
			return; // Nothing saved, or the day's member changed.
		}
		state.guesses.slice( 0, this.data.guesses ).forEach( function ( guess ) {
			if ( typeof guess === 'string' && guess.length === self.data.length ) {
				self.guesses.push( { guess: guess, result: score( guess, self.answer ) } );
				self.paintRow( self.guesses.length - 1 );
			}
		} );
		var last = this.guesses[ this.guesses.length - 1 ];
		this.won = !! last && last.guess === this.answer;
		this.done = this.won || this.guesses.length >= this.data.guesses;
		if ( this.done ) {
			this.finish( false );
		} else if ( this.guesses.length ) {
			this.status( 'Welcome back. Your tries were saved in this browser.' );
		}
	};

	/**
	 * A page cache can keep an earlier day's page. If the site's date has
	 * moved on, load today's member.
	 */
	Game.prototype.checkDay = function () {
		var self = this;
		var today = siteToday( this.data.timezone, this.data.offset ).date;
		if ( today <= this.data.date || this.loading || ! this.data.rest || ! window.fetch ) {
			return;
		}
		this.loading = true;
		var url = this.data.rest + ( this.data.rest.indexOf( '?' ) === -1 ? '?' : '&' ) + 'date=' + today;
		window
			.fetch( url, { credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.ok ? r.json() : null;
			} )
			.then( function ( data ) {
				self.loading = false;
				if ( data && data.code && data.date > self.data.date ) {
					window.clearTimeout( self.timer );
					self.root.classList.remove( 'is-won', 'is-lost' );
					self.load( data );
					if ( self.dateEl ) {
						self.dateEl.textContent = new Date( data.date + 'T12:00:00Z' ).toLocaleDateString( undefined, {
							year: 'numeric',
							month: 'long',
							day: 'numeric',
							timeZone: 'UTC',
						} );
					}
					if ( self.hintEl ) {
						self.hintEl.textContent = data.length + ' letters and digits. You have ' + data.guesses + ' tries.';
					}
				}
			} )
			.catch( function () {
				self.loading = false;
			} );
	};

	Game.prototype.share = function () {
		var text = shareText( this.data, this.guesses, this.won, pageUrl() );
		var self = this;
		var done = function () {
			self.status( 'Result copied. Paste it anywhere.' );
		};
		if ( window.navigator && window.navigator.clipboard && window.navigator.clipboard.writeText ) {
			window.navigator.clipboard.writeText( text ).then( done, function () {
				self.status( text );
			} );
		} else {
			this.status( text );
		}
	};

	Game.prototype.status = function ( text ) {
		if ( this.statusEl ) {
			this.statusEl.textContent = text;
		}
	};

	function init() {
		var roots = document.querySelectorAll( '.w3pie-callsign[data-w3pie-callsign]' );
		Array.prototype.forEach.call( roots, function ( root ) {
			if ( root.w3pieCallsign ) {
				return;
			}
			try {
				root.w3pieCallsign = new Game( root );
			} catch ( e ) {
				if ( window.console ) {
					window.console.error( 'W3PIE call sign game failed to start', e );
				}
			}
		} );
	}

	window.W3PIEGames = window.W3PIEGames || {};
	window.W3PIEGames.Callsign = {
		Game: Game,
		score: score,
		decode: decode,
		siteToday: siteToday,
		dayBefore: dayBefore,
		updateStats: updateStats,
		currentStreak: currentStreak,
		shareText: shareText,
		pageUrl: pageUrl,
	};

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )( window, document );
