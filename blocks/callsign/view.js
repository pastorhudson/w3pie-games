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

	/** Put text in an element, with the call sign in it (if any) in its own bold span. */
	function setText( el, text, call ) {
		el.textContent = '';
		var at = call ? text.indexOf( call ) : -1;
		if ( at === -1 ) {
			el.textContent = text;
			return;
		}
		var strong = document.createElement( 'strong' );
		strong.className = 'w3pie-callsign__call';
		strong.textContent = call;
		el.appendChild( document.createTextNode( text.slice( 0, at ) ) );
		el.appendChild( strong );
		el.appendChild( document.createTextNode( text.slice( at + call.length ) ) );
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
		// "12.19.26" from "2026-12-19".
		var d = String( data.date ).split( '-' );
		var lines = [
			'W3PIE Call Sign Wordle ' + d[ 1 ] + '.' + d[ 2 ] + '.' + d[ 0 ].slice( 2 ),
			data.name + ' ' + ( won ? guesses.length : 'X' ) + '/' + data.guesses,
		];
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
			lines.push( url );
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
		this.badgeEl = root.querySelector( '.w3pie-callsign__badge' );
		this.practiceEl = root.querySelector( '.w3pie-callsign__practice' );
		this.tallyEl = root.querySelector( '.w3pie-callsign__tally' );
		this.timer = null;
		this.mode = 'daily';
		this.practiceList = null;
		this.queue = [];
		this.tally = { solved: 0, missed: 0, skipped: 0 };
		this.labels = {
			badge: this.badgeEl ? this.badgeEl.textContent : '',
			hint: this.hintEl ? this.hintEl.textContent : '',
		};

		this.buildKeyboard();
		this.bindKeys();
		this.daily = JSON.parse( root.getAttribute( 'data-w3pie-callsign' ) );
		this.load( this.daily );
		this.checkDay();
		this.watchSize();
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
		this.fit();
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
			var b = e.target.closest ? e.target.closest( '[data-action]' ) : null;
			var action = b ? b.getAttribute( 'data-action' ) : '';
			if ( action === 'share' ) {
				self.share();
			} else if ( action === 'practice' ) {
				self.startPractice();
			} else if ( action === 'skip' ) {
				self.skip();
			} else if ( action === 'next' ) {
				self.nextPractice();
			} else if ( action === 'back' ) {
				self.backToDaily();
			}
			if ( b && action ) {
				b.blur();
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
			if ( this.mode === 'practice' && key === 'Enter' ) {
				this.nextPractice();
				return true;
			}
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
		if ( this.mode === 'practice' ) {
			this.finishPractice();
			return;
		}
		var s = store();
		var stats = s ? s.get( STATS_KEY, {} ) : {};
		if ( fresh && s ) {
			stats = updateStats( stats, this.data.date, this.won, this.guesses.length );
			s.set( STATS_KEY, stats );
		}
		this.root.classList.toggle( 'is-won', this.won );
		this.root.classList.toggle( 'is-lost', ! this.won );
		setText(
			this.resultEl.querySelector( '.w3pie-callsign__answer' ),
			( this.won ? 'You got it! ' : 'Out of tries. ' ) + this.data.name + ' is ' + this.answer + '.',
			this.answer
		);
		// The answer line above says it all when the day is lost.
		this.status( this.won ? 'Solved in ' + this.guesses.length + ( this.guesses.length === 1 ? ' try.' : ' tries.' ) : '' );
		var played = stats.played || 0;
		this.resultEl.querySelector( '.w3pie-callsign__stats' ).textContent = played
			? 'Played ' + played + ', won ' + Math.round( ( 100 * ( stats.won || 0 ) ) / played ) + '%, streak ' + currentStreak( stats, this.data.date ) + ', best streak ' + ( stats.best || 0 ) + '.'
			: '';
		this.resultEl.hidden = false;
		this.fit();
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
		if ( s && this.mode === 'daily' ) {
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
		var state = s && this.mode === 'daily' ? s.get( this.data.storageKey ) : null;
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
		if ( this.mode !== 'daily' ) {
			return; // Checked again when the player goes back to the day's game.
		}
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
				if ( data && data.code && data.date > self.data.date && self.mode === 'daily' ) {
					window.clearTimeout( self.timer );
					self.daily = data;
					self.practiceList = null;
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
					self.labels.hint = data.length + ' letters and digits. You have ' + data.guesses + ' tries.';
					if ( self.hintEl ) {
						self.hintEl.textContent = self.labels.hint;
					}
				}
			} )
			.catch( function () {
				self.loading = false;
			} );
	};

	/* ------------------------------------------------------------------ */
	/* Fit the whole game, keyboard included, on the screen                 */
	/* ------------------------------------------------------------------ */

	var GAP = 6; // Between tiles, as in the CSS.
	var KEY_GAP = 8; // Between keyboard rows, as in the CSS.
	var MAX_TILE = 80;
	var MIN_TILE = 26;

	/** Key height that goes with a tile size. */
	function keyFor( tile ) {
		return Math.max( 34, Math.min( 58, Math.round( tile * 0.9 ) ) );
	}

	/** Height of the screen that the page can use. */
	function viewHeight() {
		var vv = window.visualViewport;
		return ( vv && vv.height ) || window.innerHeight || 0;
	}

	/**
	 * How far down a fixed or sticky bar (like the theme's menu bar once the
	 * page is scrolled) covers the top of the screen.
	 */
	function topCover() {
		if ( typeof document.elementFromPoint !== 'function' ) {
			return 0;
		}
		var cover = 0;
		[ 0.1, 0.5, 0.9 ].forEach( function ( x ) {
			var el = document.elementFromPoint( window.innerWidth * x, 2 );
			while ( el && el !== document.body && el !== document.documentElement ) {
				var pos = window.getComputedStyle( el ).position;
				if ( pos === 'fixed' || pos === 'sticky' ) {
					var r = el.getBoundingClientRect();
					if ( r.top <= 2 && r.bottom < viewHeight() / 3 ) {
						cover = Math.max( cover, r.bottom );
					}
					break;
				}
				el = el.parentElement;
			}
		} );
		return cover;
	}

	/**
	 * Pick the tile and key sizes that make the whole game fit between the
	 * top bar (if any) and the bottom of the screen, as big as the column's
	 * width allows. Everything else in the game keeps its size.
	 */
	Game.prototype.fit = function () {
		var root = this.root;
		var width = root.clientWidth;
		var view = viewHeight();
		var tileEl = this.rows && this.rows[ 0 ] && this.rows[ 0 ].tiles[ 0 ];
		if ( ! width || ! view || ! tileEl ) {
			return; // Not laid out (hidden, or a test without layout).
		}
		var len = this.data.length;
		var rows = this.data.guesses;
		var avail = view - ( this.cover || 0 ) - 12;
		var tile = tileEl.getBoundingClientRect().height;
		var kbHeight = this.keyboardEl.getBoundingClientRect().height;
		var keyRows = kbHeight > 0 ? this.keyboardEl.children.length : 0;
		var keyEl = this.keyboardEl.querySelector( 'button' );
		var key = keyRows && keyEl ? keyEl.getBoundingClientRect().height : 0;
		var boardHeight = rows * tile + ( rows - 1 ) * GAP;
		var keysHeight = keyRows ? keyRows * key + ( keyRows - 1 ) * KEY_GAP : 0;
		var other = root.getBoundingClientRect().height - boardHeight - keysHeight;

		var widest = Math.floor( ( width - ( len - 1 ) * GAP ) / len );
		var t = Math.max( MIN_TILE, Math.min( MAX_TILE, widest ) );
		for ( ; t > MIN_TILE; t-- ) {
			var k = keyFor( t );
			var need = other + rows * t + ( rows - 1 ) * GAP + ( keyRows ? keyRows * k + ( keyRows - 1 ) * KEY_GAP : 0 );
			if ( need <= avail ) {
				break;
			}
		}
		root.style.setProperty( '--w3pie-tile-fit', t + 'px' );
		root.style.setProperty( '--w3pie-key-h', keyFor( t ) + 'px' );
	};

	/**
	 * Fit now, and again when the screen changes size or turns. On first
	 * load, if the game runs off the screen, scroll so all of it shows,
	 * just under the theme's top bar.
	 */
	Game.prototype.watchSize = function () {
		var self = this;
		var pending = null;
		function refit() {
			window.clearTimeout( pending );
			pending = window.setTimeout( function () {
				self.fit();
			}, 100 );
		}
		window.addEventListener( 'resize', refit );
		window.addEventListener( 'orientationchange', refit );
		if ( window.visualViewport ) {
			window.visualViewport.addEventListener( 'resize', refit );
		}
		function settle() {
			self.fit();
			self.scrollIntoPlace();
		}
		if ( document.readyState === 'complete' ) {
			window.setTimeout( settle, 0 );
		} else {
			window.addEventListener( 'load', settle );
		}
	};

	Game.prototype.scrollIntoPlace = function () {
		if ( ! this.root.getBoundingClientRect || typeof window.scrollBy !== 'function' ) {
			return;
		}
		var r = this.root.getBoundingClientRect();
		if ( ! r.height || ( r.top >= 0 && r.bottom <= viewHeight() ) ) {
			return; // Already all on screen.
		}
		// Bring the game's top to the top of the screen, then see whether a
		// sticky menu bar now covers it, and make room for that bar.
		window.scrollBy( 0, r.top - 4 );
		this.cover = topCover();
		if ( this.cover ) {
			this.fit();
			window.scrollBy( 0, this.root.getBoundingClientRect().top - this.cover - 4 );
		}
	};

	/* ------------------------------------------------------------------ */
	/* Practice: every other member, in random order, after the day's game */
	/* ------------------------------------------------------------------ */

	Game.prototype.startPractice = function () {
		var self = this;
		if ( this.practiceList ) {
			this.enterPractice();
			return;
		}
		if ( ! this.data.rest || ! window.fetch ) {
			this.status( 'Practice isn\'t available right now.' );
			return;
		}
		this.status( 'Loading practice\u2026' );
		window
			.fetch( this.data.rest + '/practice' + ( this.data.rest.indexOf( '?' ) === -1 ? '?' : '&' ) + 'date=' + this.daily.date, { credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.ok ? r.json() : null;
			} )
			.then( function ( list ) {
				if ( ! list || ! list.members || ! list.members.length ) {
					self.status( 'Practice isn\'t available right now.' );
					return;
				}
				self.practiceList = list;
				self.enterPractice();
			} )
			.catch( function () {
				self.status( 'Practice isn\'t available right now.' );
			} );
	};

	Game.prototype.enterPractice = function () {
		window.clearTimeout( this.timer );
		this.mode = 'practice';
		this.root.classList.add( 'is-practice' );
		this.queue = [];
		this.tally = { solved: 0, missed: 0, skipped: 0 };
		if ( this.badgeEl ) {
			this.badgeEl.textContent = 'Practice';
		}
		if ( this.dateEl ) {
			this.dateEl.hidden = true;
		}
		this.practiceEl.hidden = false;
		this.nextPractice();
	};

	/** Shuffled copy of the practice list (a fresh round each time it runs out). */
	function shuffled( items ) {
		var out = items.slice();
		for ( var i = out.length - 1; i > 0; i-- ) {
			var j = Math.floor( Math.random() * ( i + 1 ) );
			var t = out[ i ];
			out[ i ] = out[ j ];
			out[ j ] = t;
		}
		return out;
	}

	Game.prototype.nextPractice = function () {
		if ( this.mode !== 'practice' ) {
			return;
		}
		if ( ! this.queue.length ) {
			var round = shuffled( this.practiceList.members );
			// Don't start a new round with the member just played.
			if ( round.length > 1 && this.practiceMember && round[ round.length - 1 ].code === this.practiceMember.code ) {
				round.unshift( round.pop() );
			}
			this.queue = round;
		}
		var m = this.queue.pop();
		this.practiceMember = m;
		this.root.classList.remove( 'is-won', 'is-lost' );
		this.load( {
			date: this.practiceList.date,
			name: m.name,
			code: m.code,
			length: m.length,
			guesses: this.daily.guesses,
			practice: true,
		} );
		if ( this.hintEl ) {
			this.hintEl.textContent = m.length + ' letters and digits. You have ' + this.daily.guesses + ' tries.';
		}
		this.practiceEl.querySelector( '[data-action="skip"]' ).hidden = false;
		this.practiceEl.querySelector( '[data-action="next"]' ).hidden = true;
		this.showTally();
	};

	Game.prototype.skip = function () {
		if ( this.mode !== 'practice' || this.done ) {
			return;
		}
		var said = 'Skipped: ' + this.data.name + ' is ' + this.answer + '.';
		var skippedCall = this.answer;
		this.tally.skipped++;
		this.nextPractice();
		this.status( said, skippedCall );
	};

	Game.prototype.finishPractice = function () {
		if ( this.won ) {
			this.tally.solved++;
		} else {
			this.tally.missed++;
		}
		this.root.classList.toggle( 'is-won', this.won );
		this.root.classList.toggle( 'is-lost', ! this.won );
		this.status( ( this.won ? 'You got it! ' : 'Out of tries. ' ) + this.data.name + ' is ' + this.answer + '.', this.answer );
		this.practiceEl.querySelector( '[data-action="skip"]' ).hidden = true;
		this.practiceEl.querySelector( '[data-action="next"]' ).hidden = false;
		this.showTally();
	};

	Game.prototype.showTally = function () {
		var t = this.tally;
		this.tallyEl.textContent = 'Practice: ' + t.solved + ' solved, ' + t.missed + ' missed, ' + t.skipped + ' skipped. It doesn\'t count toward your daily stats.';
	};

	Game.prototype.backToDaily = function () {
		this.mode = 'daily';
		this.root.classList.remove( 'is-practice', 'is-won', 'is-lost' );
		this.practiceEl.hidden = true;
		if ( this.badgeEl ) {
			this.badgeEl.textContent = this.labels.badge;
		}
		if ( this.dateEl ) {
			this.dateEl.hidden = false;
		}
		this.load( this.daily );
		if ( this.hintEl ) {
			this.hintEl.textContent = this.labels.hint;
		}
		this.checkDay();
	};

	Game.prototype.share = function () {
		// The game's link goes on the end only when the "Copied result" setting is on.
		var text = shareText( this.data, this.guesses, this.won, this.daily.shareLink ? pageUrl() : '' );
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

	/**
	 * Status line. With a call sign, the line is a result ("... is N3XYZ.")
	 * and shows large, with the call sign picked out.
	 */
	Game.prototype.status = function ( text, call ) {
		if ( this.statusEl ) {
			setText( this.statusEl, text, call );
			this.statusEl.classList.toggle( 'is-result', !! call );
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
