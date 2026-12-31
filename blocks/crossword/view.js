/**
 * W3PIE Crossword, front end. Plain JavaScript, no build step.
 *
 * Reads the puzzle from the data-w3pie-crossword attribute, draws the grid,
 * and saves progress in the browser through W3PIEGames.store.
 */
( function ( window, document ) {
	'use strict';

	var STATE_VERSION = 1;

	function store() {
		return ( window.W3PIEGames && window.W3PIEGames.store ) || null;
	}

	function Crossword( root ) {
		this.root = root;
		this.data = JSON.parse( root.getAttribute( 'data-w3pie-crossword' ) );
		this.rows = this.data.rows;
		this.cols = this.data.cols;
		this.dir = 'across';
		this.active = null;
		this.cells = [];
		this.entries = [];
		this.revealed = {};
		this.solved = false;

		this.gridEl = root.querySelector( '.w3pie-crossword__grid' );
		this.currentEl = root.querySelector( '.w3pie-crossword__current' );
		this.statusEl = root.querySelector( '.w3pie-crossword__status' );

		this.buildModel();
		this.buildGrid();
		this.bindClues();
		this.bindControls();
		this.watchReveals();
		this.restore();
	}

	Crossword.prototype.cell = function ( r, c ) {
		if ( r < 0 || c < 0 || r >= this.rows || c >= this.cols ) {
			return null;
		}
		return this.cells[ r * this.cols + c ];
	};

	Crossword.prototype.buildModel = function () {
		var self = this;
		var i;
		for ( i = 0; i < this.rows * this.cols; i++ ) {
			this.cells.push( null );
		}
		this.data.entries.forEach( function ( e, index ) {
			var entry = {
				index: index,
				number: e.number,
				direction: e.direction,
				clue: e.clue,
				enumeration: e.enumeration,
				answer: e.answer,
				cells: [],
				li: null,
			};
			for ( var k = 0; k < e.length; k++ ) {
				var r = e.direction === 'down' ? e.row + k : e.row;
				var c = e.direction === 'across' ? e.col + k : e.col;
				var pos = r * self.cols + c;
				var cell = self.cells[ pos ];
				if ( ! cell ) {
					cell = { r: r, c: c, pos: pos, answer: e.answer.charAt( k ), value: '', across: null, down: null, number: null };
					self.cells[ pos ] = cell;
				}
				cell[ e.direction ] = entry;
				if ( k === 0 ) {
					cell.number = e.number;
				}
				entry.cells.push( cell );
			}
			self.entries.push( entry );
		} );
	};

	Crossword.prototype.buildGrid = function () {
		var self = this;
		var frag = document.createDocumentFragment();
		this.gridEl.style.setProperty( '--w3pie-cols', this.cols );
		this.gridEl.style.setProperty( '--w3pie-rows', this.rows );

		for ( var r = 0; r < this.rows; r++ ) {
			var row = document.createElement( 'div' );
			row.className = 'w3pie-crossword__row';
			row.setAttribute( 'role', 'row' );
			for ( var c = 0; c < this.cols; c++ ) {
				var cell = this.cell( r, c );
				var box = document.createElement( 'div' );
				box.setAttribute( 'role', 'gridcell' );
				if ( ! cell ) {
					box.className = 'w3pie-crossword__cell w3pie-crossword__cell--empty';
					row.appendChild( box );
					continue;
				}
				box.className = 'w3pie-crossword__cell';
				if ( cell.number ) {
					var num = document.createElement( 'span' );
					num.className = 'w3pie-crossword__num';
					num.textContent = cell.number;
					num.setAttribute( 'aria-hidden', 'true' );
					box.appendChild( num );
				}
				var input = document.createElement( 'input' );
				input.type = 'text';
				input.className = 'w3pie-crossword__input';
				input.setAttribute( 'autocomplete', 'off' );
				input.setAttribute( 'autocorrect', 'off' );
				input.setAttribute( 'autocapitalize', 'characters' );
				input.setAttribute( 'spellcheck', 'false' );
				input.setAttribute( 'inputmode', 'text' );
				input.setAttribute( 'aria-label', self.cellLabel( cell ) );
				box.appendChild( input );
				cell.box = box;
				cell.input = input;
				self.bindCell( cell );
				row.appendChild( box );
			}
			frag.appendChild( row );
		}
		this.gridEl.appendChild( frag );
	};

	Crossword.prototype.cellLabel = function ( cell ) {
		var parts = [];
		[ 'across', 'down' ].forEach( function ( d ) {
			var e = cell[ d ];
			if ( e ) {
				parts.push( e.number + ' ' + d + ', letter ' + ( e.cells.indexOf( cell ) + 1 ) + ' of ' + e.cells.length );
			}
		} );
		return parts.join( '; ' );
	};

	Crossword.prototype.bindCell = function ( cell ) {
		var self = this;
		var input = cell.input;
		var wasActive = false;

		input.addEventListener( 'pointerdown', function () {
			wasActive = self.active === cell;
		} );
		input.addEventListener( 'click', function () {
			if ( wasActive && cell.across && cell.down ) {
				self.setDirection( self.dir === 'across' ? 'down' : 'across' );
			}
			wasActive = false;
		} );
		input.addEventListener( 'focus', function () {
			self.active = cell;
			if ( ! cell[ self.dir ] ) {
				self.dir = cell.across ? 'across' : 'down';
			}
			self.highlight();
			// Select so the next letter replaces the old one.
			window.setTimeout( function () {
				try {
					input.setSelectionRange( 0, input.value.length );
				} catch ( e ) {}
			}, 0 );
		} );
		input.addEventListener( 'keydown', function ( ev ) {
			self.onKey( ev, cell );
		} );
		input.addEventListener( 'input', function () {
			// Phones send letters here; keep only the last letter or digit typed.
			var ch = input.value.toUpperCase().replace( /[^A-Z0-9]/g, '' ).slice( -1 );
			self.enter( cell, ch, true );
		} );
	};

	Crossword.prototype.onKey = function ( ev, cell ) {
		if ( ev.ctrlKey || ev.metaKey || ev.altKey ) {
			return;
		}
		var key = ev.key;
		if ( key && key.length === 1 && /[a-z0-9]/i.test( key ) ) {
			ev.preventDefault();
			this.enter( cell, key.toUpperCase(), true );
			return;
		}
		switch ( key ) {
			case 'Backspace':
				ev.preventDefault();
				if ( cell.value ) {
					this.enter( cell, '', false );
				} else {
					var prev = this.step( cell, -1 );
					if ( prev ) {
						this.enter( prev, '', false );
						prev.input.focus();
					}
				}
				break;
			case 'Delete':
				ev.preventDefault();
				this.enter( cell, '', false );
				break;
			case 'ArrowLeft':
			case 'ArrowRight':
			case 'ArrowUp':
			case 'ArrowDown':
				ev.preventDefault();
				this.arrow( cell, key );
				break;
			case ' ':
			case 'Enter':
				ev.preventDefault();
				if ( cell.across && cell.down ) {
					this.setDirection( this.dir === 'across' ? 'down' : 'across' );
				}
				break;
			case 'Tab':
				ev.preventDefault();
				this.jumpEntry( ev.shiftKey ? -1 : 1 );
				break;
		}
	};

	Crossword.prototype.enter = function ( cell, ch, advance ) {
		cell.value = ch;
		cell.input.value = ch;
		cell.box.classList.remove( 'is-wrong', 'is-x' );
		if ( ! ch || ch !== cell.answer ) {
			delete this.revealed[ cell.pos ];
			cell.box.classList.remove( 'is-revealed' );
		}
		if ( advance && ch ) {
			var next = this.step( cell, 1 );
			if ( next ) {
				next.input.focus();
			}
		}
		this.save();
		this.checkSolved();
	};

	/* Next or previous cell in the current word. */
	Crossword.prototype.step = function ( cell, delta ) {
		var entry = cell[ this.dir ];
		if ( ! entry ) {
			return null;
		}
		var i = entry.cells.indexOf( cell ) + delta;
		return i >= 0 && i < entry.cells.length ? entry.cells[ i ] : null;
	};

	Crossword.prototype.arrow = function ( cell, key ) {
		var dir = key === 'ArrowLeft' || key === 'ArrowRight' ? 'across' : 'down';
		if ( this.dir !== dir && cell[ dir ] ) {
			this.setDirection( dir );
			return;
		}
		var dr = key === 'ArrowUp' ? -1 : key === 'ArrowDown' ? 1 : 0;
		var dc = key === 'ArrowLeft' ? -1 : key === 'ArrowRight' ? 1 : 0;
		var r = cell.r + dr;
		var c = cell.c + dc;
		while ( r >= 0 && c >= 0 && r < this.rows && c < this.cols ) {
			var next = this.cell( r, c );
			if ( next ) {
				if ( ! next[ this.dir ] && next[ dir ] ) {
					this.dir = dir;
				}
				next.input.focus();
				return;
			}
			r += dr;
			c += dc;
		}
	};

	Crossword.prototype.setDirection = function ( dir ) {
		this.dir = dir;
		this.highlight();
	};

	Crossword.prototype.ordered = function () {
		return this.entries
			.filter( function ( e ) {
				return e.direction === 'across';
			} )
			.concat(
				this.entries.filter( function ( e ) {
					return e.direction === 'down';
				} )
			);
	};

	Crossword.prototype.jumpEntry = function ( delta ) {
		var list = this.ordered();
		var current = this.active ? this.active[ this.dir ] : null;
		var i = current ? list.indexOf( current ) : -1;
		var next = list[ ( i + delta + list.length ) % list.length ];
		this.focusEntry( next );
	};

	Crossword.prototype.focusEntry = function ( entry ) {
		var target = entry.cells[ 0 ];
		for ( var i = 0; i < entry.cells.length; i++ ) {
			if ( ! entry.cells[ i ].value ) {
				target = entry.cells[ i ];
				break;
			}
		}
		this.dir = entry.direction;
		target.input.focus();
		this.highlight();
	};

	Crossword.prototype.highlight = function () {
		var self = this;
		var entry = this.active ? this.active[ this.dir ] : null;
		this.cells.forEach( function ( cell ) {
			if ( cell ) {
				cell.box.classList.toggle( 'is-word', !! entry && cell[ self.dir ] === entry );
				cell.box.classList.toggle( 'is-active', cell === self.active );
			}
		} );
		this.entries.forEach( function ( e ) {
			if ( e.li ) {
				e.li.classList.toggle( 'is-active', e === entry );
			}
		} );
		if ( entry && entry !== this.currentEntry ) {
			this.currentEntry = entry;
			this.currentEl.textContent = entry.number + ' ' + ( entry.direction === 'across' ? 'Across' : 'Down' ) + ': ' + entry.clue + ' (' + entry.enumeration + ')';
			this.currentEl.classList.add( 'is-visible' );
			if ( entry.li ) {
				var body = entry.li.querySelector( '.w3pie-crossword__clue-body' );
				this.currentEl.appendChild( body.querySelector( 'a' ).cloneNode( true ) );
				var choices = body.querySelector( '.w3pie-crossword__choices' );
				if ( choices ) {
					this.currentEl.appendChild( choices.cloneNode( true ) );
				}
				this.currentEl.scrollTop = 0;
				var list = entry.li.closest( '.w3pie-crossword__clue-list' );
				// Scroll the clue list itself, not the page, when it has its own scroll bar.
				if ( list && list.scrollHeight > list.clientHeight + 4 ) {
					var top = entry.li.offsetTop - list.offsetTop;
					if ( top < list.scrollTop || top > list.scrollTop + list.clientHeight - entry.li.offsetHeight ) {
						list.scrollTop = Math.max( 0, top - 40 );
					}
				}
			}
		}
	};

	Crossword.prototype.bindClues = function () {
		var self = this;
		var items = this.root.querySelectorAll( '.w3pie-crossword__clue' );
		Array.prototype.forEach.call( items, function ( li ) {
			var number = parseInt( li.getAttribute( 'data-number' ), 10 );
			var dir = li.getAttribute( 'data-direction' );
			var entry = null;
			self.entries.forEach( function ( e ) {
				if ( e.number === number && e.direction === dir ) {
					entry = e;
				}
			} );
			if ( ! entry ) {
				return;
			}
			entry.li = li;
			var data = self.data.entries[ entry.index ];
			var options = data.choices;
			if ( options && options.length ) {
				var choices = document.createElement( 'span' );
				choices.className = 'w3pie-crossword__choices';
				options.forEach( function ( option, index ) {
					var row = document.createElement( 'span' );
					if ( option === data.display ) {
						option = entry.enumeration.replace( /[0-9]+/g, function ( length ) {
							return '□'.repeat( Number( length ) );
						} ).replace( /,/g, ' ' );
						row.className = 'w3pie-crossword__blanks';
						row.setAttribute( 'aria-label', String.fromCharCode( 65 + index ) + '. Blank (' + entry.enumeration + ')' );
					}
					row.textContent = String.fromCharCode( 65 + index ) + '. ' + option;
					choices.appendChild( row );
				} );
				li.querySelector( '.w3pie-crossword__clue-body' ).appendChild( choices );
			}
			li.addEventListener( 'click', function ( ev ) {
				if ( ev.target.closest( 'a' ) ) {
					return; // Let the explanation link open.
				}
				self.focusEntry( entry );
			} );
		} );
	};

	/**
	 * Reveal word and Reveal puzzle stay hidden until the puzzle's week is over.
	 * The server says how many seconds are left (revealIn). The wait is counted
	 * from when the page loaded, so a wrong clock on the player's device can't
	 * show the buttons early.
	 */
	Crossword.prototype.watchReveals = function () {
		var self = this;
		var wait = Math.max( 0, Number( this.data.revealIn ) || 0 ) * 1000;
		var loadedAt = Date.now();
		this.revealButtons = Array.prototype.slice.call( this.root.querySelectorAll( 'button[data-action^="reveal-"]' ) );
		this.revealLocked = wait > 0;
		if ( ! this.revealLocked ) {
			this.revealButtons.forEach( function ( b ) {
				b.hidden = false;
			} );
			return;
		}
		function tick() {
			var left = wait - ( Date.now() - loadedAt );
			if ( left <= 0 ) {
				self.unlockReveals();
				document.removeEventListener( 'visibilitychange', tick );
				window.removeEventListener( 'focus', tick );
				return;
			}
			window.clearTimeout( self.revealTimer );
			self.revealTimer = window.setTimeout( tick, Math.min( left + 250, 2147483647 ) );
		}
		// Timers can be slowed in background tabs, so look again when the tab comes back.
		document.addEventListener( 'visibilitychange', tick );
		window.addEventListener( 'focus', tick );
		tick();
	};

	Crossword.prototype.unlockReveals = function () {
		this.revealLocked = false;
		this.revealButtons.forEach( function ( b ) {
			b.hidden = false;
		} );
	};

	Crossword.prototype.bindControls = function () {
		var self = this;
		this.root.querySelector( '.w3pie-crossword__controls' ).addEventListener( 'click', function ( ev ) {
			var btn = ev.target.closest( 'button[data-action]' );
			if ( ! btn ) {
				return;
			}
			var action = btn.getAttribute( 'data-action' );
			if ( self.revealLocked && action.indexOf( 'reveal-' ) === 0 ) {
				return;
			}
			var entry = self.active ? self.active[ self.dir ] : null;
			if ( ( action === 'check-word' || action === 'reveal-word' ) && ! entry ) {
				self.status( 'Pick a word in the grid first.' );
				return;
			}
			if ( action === 'check-word' ) {
				self.check( entry.cells );
			} else if ( action === 'check-all' ) {
				self.check( self.allCells() );
			} else if ( action === 'reveal-word' ) {
				self.reveal( entry.cells );
			} else if ( action === 'reveal-all' ) {
				if ( window.confirm( 'Show every answer in this puzzle?' ) ) {
					self.reveal( self.allCells() );
				}
			} else if ( action === 'clear' ) {
				if ( window.confirm( 'Clear all your letters in this puzzle?' ) ) {
					self.clear();
				}
			}
			if ( self.active ) {
				self.active.input.focus();
			}
		} );
	};

	Crossword.prototype.allCells = function () {
		return this.cells.filter( Boolean );
	};

	/** True when the visitor asked their device for less motion, or can't tell. */
	function lessMotion() {
		if ( ! window.matchMedia ) {
			return true;
		}
		return window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	}

	var SWEEP_MS = 320; // one square's highlight
	var CONFETTI_COLORS = [ '#f5b301', '#2e7d32', '#1f5fa8', '#d84315', '#8e24aa', '#00897b' ];

	/**
	 * Check letters: a highlight runs along them one by one, then wrong letters
	 * get a red X, and a finished, correct word or puzzle gets confetti.
	 */
	Crossword.prototype.check = function ( cells ) {
		var self = this;
		var whole = cells.length > 0 && cells.length === this.allCells().length;
		this.stopCheck();
		if ( ! cells.length ) {
			return;
		}
		if ( lessMotion() ) {
			this.checkResult( cells, whole, false );
			return;
		}
		var step = whole ? Math.max( 8, Math.min( 45, 1100 / cells.length ) ) : 90;
		cells.forEach( function ( cell, i ) {
			var box = cell.box;
			box.classList.remove( 'is-sweep' );
			void box.offsetWidth; // start the animation again on a second press
			box.style.setProperty( '--w3pie-sweep-delay', Math.round( i * step ) + 'ms' );
			box.classList.add( 'is-sweep' );
		} );
		this.checking = true;
		this.status( whole ? 'Checking the puzzle\u2026' : 'Checking the word\u2026' );
		this.checkTimer = window.setTimeout( function () {
			self.checkTimer = null;
			self.checking = false;
			cells.forEach( function ( cell ) {
				cell.box.classList.remove( 'is-sweep' );
				cell.box.style.removeProperty( '--w3pie-sweep-delay' );
			} );
			self.checkResult( cells, whole, true );
		}, Math.round( ( cells.length - 1 ) * step ) + SWEEP_MS );
	};

	Crossword.prototype.stopCheck = function () {
		if ( this.checkTimer ) {
			window.clearTimeout( this.checkTimer );
			this.checkTimer = null;
		}
		this.checking = false;
		this.allCells().forEach( function ( cell ) {
			cell.box.classList.remove( 'is-sweep' );
		} );
	};

	Crossword.prototype.checkResult = function ( cells, whole, animate ) {
		var wrong = [];
		var empty = 0;
		cells.forEach( function ( cell ) {
			if ( ! cell.value ) {
				empty++;
			} else if ( cell.value !== cell.answer ) {
				wrong.push( cell );
			}
		} );
		wrong.forEach( function ( cell ) {
			cell.box.classList.add( 'is-wrong' );
		} );
		if ( animate ) {
			this.flash( wrong.length ? wrong : cells.filter( function ( c ) {
				return !! c.value;
			} ), wrong.length ? 'is-x' : 'is-good' );
		}
		if ( wrong.length ) {
			this.status( wrong.length + ( wrong.length === 1 ? ' letter is' : ' letters are' ) + ' wrong. They are marked in red.' );
		} else if ( empty ) {
			this.status( 'Everything you have filled in is right so far.' );
		} else {
			this.status( whole ? 'All correct.' : 'That word is right!' );
			if ( animate ) {
				this.confetti( cells, whole );
			}
		}
	};

	/** A short mark on some squares: a red X ("is-x") or a green glow ("is-good"). */
	Crossword.prototype.flash = function ( cells, cls ) {
		cells.forEach( function ( cell ) {
			cell.box.classList.remove( 'is-x', 'is-good' );
			void cell.box.offsetWidth;
			cell.box.classList.add( cls );
		} );
		window.setTimeout( function () {
			cells.forEach( function ( cell ) {
				cell.box.classList.remove( cls );
			} );
		}, 'is-x' === cls ? 1900 : 1300 );
	};

	/** A little burst of confetti from the middle of the checked squares. */
	Crossword.prototype.confetti = function ( cells, big ) {
		var root = this.root;
		var base = root.getBoundingClientRect();
		var left = Infinity;
		var top = Infinity;
		var right = -Infinity;
		var bottom = -Infinity;
		cells.forEach( function ( cell ) {
			var r = cell.box.getBoundingClientRect();
			left = Math.min( left, r.left );
			top = Math.min( top, r.top );
			right = Math.max( right, r.right );
			bottom = Math.max( bottom, r.bottom );
		} );
		var layer = document.createElement( 'div' );
		layer.className = 'w3pie-crossword__confetti';
		layer.setAttribute( 'aria-hidden', 'true' );
		layer.style.left = Math.round( ( left + right ) / 2 - base.left ) + 'px';
		layer.style.top = Math.round( ( top + bottom ) / 2 - base.top ) + 'px';
		var count = big ? 80 : 30;
		var spread = big ? 260 : 140;
		for ( var i = 0; i < count; i++ ) {
			var bit = document.createElement( 'span' );
			var angle = Math.random() * Math.PI * 2;
			var dist = spread * ( 0.35 + Math.random() * 0.65 );
			bit.style.setProperty( '--dx', Math.round( Math.cos( angle ) * dist ) + 'px' );
			bit.style.setProperty( '--dy', Math.round( Math.sin( angle ) * dist * 0.7 - spread * 0.35 ) + 'px' );
			bit.style.setProperty( '--rot', Math.round( Math.random() * 720 - 360 ) + 'deg' );
			bit.style.animationDelay = Math.round( Math.random() * 120 ) + 'ms';
			bit.style.background = CONFETTI_COLORS[ i % CONFETTI_COLORS.length ];
			if ( i % 3 === 0 ) {
				bit.style.borderRadius = '50%';
			}
			layer.appendChild( bit );
		}
		root.appendChild( layer );
		window.setTimeout( function () {
			if ( layer.parentNode ) {
				layer.parentNode.removeChild( layer );
			}
		}, 1600 );
	};

	Crossword.prototype.reveal = function ( cells ) {
		var self = this;
		this.stopCheck();
		cells.forEach( function ( cell ) {
			if ( cell.value !== cell.answer ) {
				cell.value = cell.answer;
				cell.input.value = cell.answer;
				self.revealed[ cell.pos ] = true;
				cell.box.classList.add( 'is-revealed' );
			}
			cell.box.classList.remove( 'is-wrong', 'is-x' );
		} );
		this.save();
		this.checkSolved();
	};

	Crossword.prototype.clear = function () {
		this.stopCheck();
		this.allCells().forEach( function ( cell ) {
			cell.value = '';
			cell.input.value = '';
			cell.box.classList.remove( 'is-wrong', 'is-revealed', 'is-x', 'is-good' );
		} );
		this.revealed = {};
		this.solved = false;
		this.root.classList.remove( 'is-solved' );
		this.status( '' );
		var s = store();
		if ( s ) {
			s.remove( this.data.storageKey );
		}
	};

	Crossword.prototype.checkSolved = function () {
		var cells = this.allCells();
		for ( var i = 0; i < cells.length; i++ ) {
			if ( cells[ i ].value !== cells[ i ].answer ) {
				if ( this.solved ) {
					this.solved = false;
					this.root.classList.remove( 'is-solved' );
					this.save();
				}
				return;
			}
		}
		if ( ! this.solved ) {
			this.solved = true;
			this.root.classList.add( 'is-solved' );
			var shown = Object.keys( this.revealed ).length;
			this.status( shown ? 'Puzzle complete, with ' + shown + ' revealed ' + ( shown === 1 ? 'letter' : 'letters' ) + '.' : 'Solved! Nice work. 73!' );
			this.save();
			this.root.dispatchEvent( new window.CustomEvent( 'w3pie:solved', { bubbles: true, detail: { puzzle: this.data.key, revealed: shown } } ) );
		}
	};

	Crossword.prototype.status = function ( text ) {
		this.statusEl.textContent = text;
	};

	Crossword.prototype.save = function () {
		var s = store();
		if ( ! s ) {
			return;
		}
		var letters = this.cells.map( function ( cell ) {
			return cell ? cell.value || '' : '';
		} );
		s.set( this.data.storageKey, {
			v: STATE_VERSION,
			letters: letters,
			revealed: Object.keys( this.revealed ).map( Number ),
			solved: this.solved,
			updated: Date.now(),
		} );
	};

	Crossword.prototype.restore = function () {
		var s = store();
		var state = s ? s.get( this.data.storageKey ) : null;
		if ( ! state || state.v !== STATE_VERSION || ! state.letters || state.letters.length !== this.cells.length ) {
			return;
		}
		var self = this;
		this.cells.forEach( function ( cell, i ) {
			if ( cell && state.letters[ i ] ) {
				cell.value = String( state.letters[ i ] ).toUpperCase().replace( /[^A-Z0-9]/g, '' ).slice( 0, 1 );
				cell.input.value = cell.value;
			}
		} );
		( state.revealed || [] ).forEach( function ( pos ) {
			var cell = self.cells[ pos ];
			if ( cell ) {
				self.revealed[ pos ] = true;
				cell.box.classList.add( 'is-revealed' );
			}
		} );
		this.solved = !! state.solved;
		if ( this.solved ) {
			this.root.classList.add( 'is-solved' );
			this.status( 'You solved this one. Clear it to play again.' );
		} else if ( state.letters.some( Boolean ) ) {
			this.status( 'Welcome back. Your letters were saved in this browser.' );
		}
	};

	function init() {
		var roots = document.querySelectorAll( '.w3pie-crossword[data-w3pie-crossword]' );
		Array.prototype.forEach.call( roots, function ( root ) {
			if ( root.w3pieCrossword ) {
				return;
			}
			try {
				root.w3pieCrossword = new Crossword( root );
			} catch ( e ) {
				if ( window.console ) {
					window.console.error( 'W3PIE crossword failed to start', e );
				}
			}
		} );
	}

	window.W3PIEGames = window.W3PIEGames || {};
	window.W3PIEGames.Crossword = Crossword;

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )( window, document );
