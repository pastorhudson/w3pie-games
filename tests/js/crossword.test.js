/**
 * Front-end tests for the crossword, run in Node with jsdom.
 *
 *   npm install --no-save jsdom     (once, anywhere on NODE_PATH)
 *   node --test tests/js/*.test.js
 *
 * Needs PHP on the PATH to render the puzzle markup.
 */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert' );
const path = require( 'node:path' );
const fs = require( 'node:fs' );
const { execFileSync } = require( 'node:child_process' );
const { JSDOM } = require( 'jsdom' );

const root = path.resolve( __dirname, '../..' );
function render( mode ) {
	return execFileSync( 'php', [ path.join( root, 'tests/render-fixture.php' ), mode ], { cwd: root } ).toString();
}
const pages = { past: render( 'past' ), current: render( 'current' ), ending: render( 'ending' ) };
const storeJs = fs.readFileSync( path.join( root, 'assets/js/w3pie-games-store.js' ), 'utf8' );
const viewJs = fs.readFileSync( path.join( root, 'blocks/crossword/view.js' ), 'utf8' );

// mode: "past" (default) for an earlier week's puzzle, "current" for this week's,
// "ending" for this week's with one second left. Pages ask for reduced motion,
// so checks answer at once, unless motion is true.
const windows = [];
test.after( () => windows.forEach( ( w ) => w.close() ) );

function page( storage, mode, motion ) {
	const dom = new JSDOM( '<!doctype html><body>' + pages[ mode || 'past' ] + '</body>', {
		runScripts: 'outside-only',
		url: 'https://w3pie.test/crossword/',
	} );
	const w = dom.window;
	if ( storage ) {
		Object.keys( storage ).forEach( ( k ) => w.localStorage.setItem( k, storage[ k ] ) );
	}
	windows.push( w );
	w.confirm = () => true;
	w.matchMedia = ( q ) => ( { media: q, matches: ! motion && /reduce/.test( q ), addEventListener() {}, removeEventListener() {} } );
	w.eval( storeJs );
	w.eval( viewJs );
	// jsdom is still "loading" here; fire the event the script waits for.
	w.document.dispatchEvent( new w.Event( 'DOMContentLoaded' ) );
	const el = w.document.querySelector( '.w3pie-crossword' );
	return { w, el, cw: el.w3pieCrossword };
}

function key( w, input, k, opts ) {
	input.dispatchEvent( new w.KeyboardEvent( 'keydown', Object.assign( { key: k, bubbles: true, cancelable: true }, opts || {} ) ) );
}

test( 'draws one input per letter cell', () => {
	const { el, cw } = page();
	const inputs = el.querySelectorAll( '.w3pie-crossword__input' );
	const letters = cw.cells.filter( Boolean ).length;
	assert.strictEqual( inputs.length, letters );
	assert.strictEqual( el.querySelectorAll( '.w3pie-crossword__row' ).length, cw.rows );
	assert.strictEqual( cw.entries.length, 20 );
} );

test( 'typing fills the word and moves along it', () => {
	const { w, cw } = page();
	const entry = cw.entries.find( ( e ) => e.direction === 'across' );
	entry.cells[ 0 ].input.focus();
	assert.strictEqual( cw.active, entry.cells[ 0 ] );
	key( w, entry.cells[ 0 ].input, 'x' );
	assert.strictEqual( entry.cells[ 0 ].value, 'X' );
	assert.strictEqual( cw.active, entry.cells[ 1 ] );
	key( w, entry.cells[ 1 ].input, 'Backspace' ); // empty cell: goes back and clears
	assert.strictEqual( cw.active, entry.cells[ 0 ] );
	assert.strictEqual( entry.cells[ 0 ].value, '' );
} );

test( 'phone-style input events keep the last letter only', () => {
	const { w, cw } = page();
	const cell = cw.entries[ 0 ].cells[ 0 ];
	cell.input.focus();
	cell.input.value = 'ab';
	cell.input.dispatchEvent( new w.Event( 'input', { bubbles: true } ) );
	assert.strictEqual( cell.value, 'B' );
} );

test( 'clicking a clue jumps to its word and shows it above the grid', () => {
	const { w, el, cw } = page();
	const down = cw.entries.find( ( e ) => e.direction === 'down' );
	down.li.dispatchEvent( new w.MouseEvent( 'click', { bubbles: true } ) );
	assert.strictEqual( cw.dir, 'down' );
	assert.ok( down.cells.includes( cw.active ) );
	assert.ok( down.li.classList.contains( 'is-active' ) );
	assert.match( el.querySelector( '.w3pie-crossword__current' ).textContent, new RegExp( '^' + down.number + ' Down: ' ) );
} );

test( 'check marks wrong letters and reveal fills the word', () => {
	const { w, el, cw } = page();
	const entry = cw.entries[ 0 ];
	const cell = entry.cells[ 0 ];
	cell.input.focus();
	const wrong = cell.answer === 'Q' ? 'Z' : 'Q';
	key( w, cell.input, wrong );
	cell.input.focus();
	el.querySelector( '[data-action="check-word"]' ).click();
	assert.ok( cell.box.classList.contains( 'is-wrong' ) );
	el.querySelector( '[data-action="reveal-word"]' ).click();
	entry.cells.forEach( ( c ) => assert.strictEqual( c.value, c.answer ) );
	assert.ok( cell.box.classList.contains( 'is-revealed' ) );
	assert.ok( ! cell.box.classList.contains( 'is-wrong' ) );
} );

test( 'progress is saved in the browser and restored', () => {
	const first = page();
	const cell = first.cw.entries[ 2 ].cells[ 1 ];
	cell.input.focus();
	key( first.w, cell.input, 'k' );
	const saved = {};
	for ( let i = 0; i < first.w.localStorage.length; i++ ) {
		const k = first.w.localStorage.key( i );
		saved[ k ] = first.w.localStorage.getItem( k );
	}
	const storageKey = 'w3pie-games:' + first.cw.data.storageKey;
	assert.ok( saved[ storageKey ], 'saved under the puzzle key' );

	const second = page( saved );
	assert.strictEqual( second.cw.cells[ cell.pos ].value, 'K' );
	assert.match( second.el.querySelector( '.w3pie-crossword__status' ).textContent, /Welcome back/ );
} );

test( 'revealing everything completes the puzzle', () => {
	const { w, el, cw } = page();
	let solved = null;
	el.addEventListener( 'w3pie:solved', ( ev ) => ( solved = ev.detail ) );
	el.querySelector( '[data-action="reveal-all"]' ).click();
	assert.ok( el.classList.contains( 'is-solved' ) );
	assert.ok( solved && solved.revealed > 0 );
	el.querySelector( '[data-action="clear"]' ).click();
	assert.ok( ! el.classList.contains( 'is-solved' ) );
	assert.strictEqual( cw.cells.filter( Boolean ).filter( ( c ) => c.value ).length, 0 );
	assert.strictEqual( w.localStorage.getItem( 'w3pie-games:' + cw.data.storageKey ), null );
} );

test( 'arrow keys switch direction at a crossing', () => {
	const { w, cw } = page();
	const crossing = cw.cells.find( ( c ) => c && c.across && c.down );
	crossing.input.focus();
	cw.setDirection( 'across' );
	key( w, crossing.input, 'ArrowDown' );
	assert.strictEqual( cw.dir, 'down' );
} );

test( 'past weeks show the reveal buttons', () => {
	const { el, cw } = page();
	assert.strictEqual( cw.revealLocked, false );
	assert.strictEqual( el.querySelector( '[data-action="reveal-word"]' ).hidden, false );
	assert.strictEqual( el.querySelector( '[data-action="reveal-all"]' ).hidden, false );
} );

test( "this week's puzzle hides the reveal buttons and ignores them", () => {
	const { w, el, cw } = page( null, 'current' );
	assert.strictEqual( cw.revealLocked, true );
	const word = el.querySelector( '[data-action="reveal-word"]' );
	const all = el.querySelector( '[data-action="reveal-all"]' );
	assert.strictEqual( word.hidden, true );
	assert.strictEqual( all.hidden, true );
	assert.strictEqual( w.getComputedStyle( all ).display, 'none' );
	assert.strictEqual( el.querySelector( '[data-action="check-word"]' ).hidden, false );
	assert.strictEqual( el.querySelector( '[data-action="check-all"]' ).hidden, false );
	assert.strictEqual( el.querySelector( '[data-action="clear"]' ).hidden, false );
	all.click();
	assert.strictEqual( el.querySelectorAll( '.is-revealed' ).length, 0 );
	w.clearTimeout( cw.revealTimer );
} );

test( 'the reveal buttons appear on an open page when the week ends', async () => {
	const { el, cw } = page( null, 'ending' );
	const all = el.querySelector( '[data-action="reveal-all"]' );
	assert.strictEqual( all.hidden, true );
	await new Promise( ( r ) => setTimeout( r, 1600 ) );
	assert.strictEqual( cw.revealLocked, false );
	assert.strictEqual( all.hidden, false );
	all.click();
	assert.ok( el.querySelectorAll( '.is-revealed' ).length > 0 );
} );

const wait = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );

function fill( w, cells, letterFor ) {
	cells.forEach( ( c ) => {
		c.input.focus();
		key( w, c.input, letterFor( c ) );
	} );
}

test( 'check word sweeps a highlight along the word, then marks a wrong letter with a red X', async () => {
	const { w, el, cw } = page( null, 'past', true );
	const entry = cw.entries.find( ( e ) => e.direction === 'across' );
	const wrongCell = entry.cells[ 1 ];
	fill( w, entry.cells, ( c ) => ( c === wrongCell ? ( c.answer === 'Q' ? 'Z' : 'Q' ) : c.answer ) );
	entry.cells[ 0 ].input.focus();
	el.querySelector( '[data-action="check-word"]' ).click();
	entry.cells.forEach( ( c, i ) => {
		assert.ok( c.box.classList.contains( 'is-sweep' ), 'every letter is highlighted in turn' );
		assert.strictEqual( c.box.style.getPropertyValue( '--w3pie-sweep-delay' ), ( i * 90 ) + 'ms', 'one after another' );
	} );
	assert.ok( ! wrongCell.box.classList.contains( 'is-wrong' ), 'no answer until the sweep ends' );
	assert.match( el.querySelector( '.w3pie-crossword__status' ).textContent, /Checking the word/ );
	await wait( ( entry.cells.length - 1 ) * 90 + 320 + 40 );
	entry.cells.forEach( ( c ) => assert.ok( ! c.box.classList.contains( 'is-sweep' ) ) );
	assert.ok( wrongCell.box.classList.contains( 'is-wrong' ) );
	assert.ok( wrongCell.box.classList.contains( 'is-x' ), 'red X on the wrong letter' );
	entry.cells.filter( ( c ) => c !== wrongCell ).forEach( ( c ) => assert.ok( ! c.box.classList.contains( 'is-x' ) ) );
	assert.strictEqual( el.querySelector( '.w3pie-crossword__confetti' ), null, 'no confetti for a wrong word' );
	assert.match( el.querySelector( '.w3pie-crossword__status' ).textContent, /1 letter is wrong/ );
	// Typing a new letter takes the X away.
	wrongCell.input.focus();
	key( w, wrongCell.input, wrongCell.answer );
	assert.ok( ! wrongCell.box.classList.contains( 'is-x' ) && ! wrongCell.box.classList.contains( 'is-wrong' ) );
} );

test( 'a correct word gets a green glow and confetti, which clears away', async () => {
	const { w, el, cw } = page( null, 'past', true );
	const entry = cw.entries[ 0 ];
	fill( w, entry.cells, ( c ) => c.answer );
	entry.cells[ 0 ].input.focus();
	if ( cw.dir !== entry.direction ) {
		cw.dir = entry.direction;
	}
	el.querySelector( '[data-action="check-word"]' ).click();
	await wait( ( entry.cells.length - 1 ) * 90 + 320 + 40 );
	assert.match( el.querySelector( '.w3pie-crossword__status' ).textContent, /That word is right/ );
	entry.cells.forEach( ( c ) => assert.ok( c.box.classList.contains( 'is-good' ) ) );
	const burst = el.querySelector( '.w3pie-crossword__confetti' );
	assert.ok( burst, 'confetti' );
	assert.strictEqual( burst.getAttribute( 'aria-hidden' ), 'true' );
	assert.strictEqual( burst.children.length, 30 );
	assert.ok( burst.children[ 0 ].style.getPropertyValue( '--dx' ) );
	await wait( 1700 );
	assert.strictEqual( el.querySelector( '.w3pie-crossword__confetti' ), null, 'removed afterwards' );
	entry.cells.forEach( ( c ) => assert.ok( ! c.box.classList.contains( 'is-good' ) ) );
} );

test( 'check puzzle sweeps the whole grid quickly; right so far gets no confetti', async () => {
	const { w, el, cw } = page( null, 'past', true );
	const entry = cw.entries[ 0 ];
	fill( w, entry.cells, ( c ) => c.answer );
	el.querySelector( '[data-action="check-all"]' ).click();
	const all = cw.allCells();
	assert.ok( all.every( ( c ) => c.box.classList.contains( 'is-sweep' ) ) );
	const last = parseInt( all[ all.length - 1 ].box.style.getPropertyValue( '--w3pie-sweep-delay' ), 10 );
	assert.ok( last <= 1100, 'the sweep stays short on a big grid: ' + last + 'ms' );
	await wait( last + 320 + 40 );
	assert.match( el.querySelector( '.w3pie-crossword__status' ).textContent, /right so far/ );
	assert.strictEqual( el.querySelector( '.w3pie-crossword__confetti' ), null );
	entry.cells.forEach( ( c ) => assert.ok( c.box.classList.contains( 'is-good' ) ) );
} );

test( 'a finished, correct puzzle gets the big confetti burst on check', async () => {
	const { w, el, cw } = page( null, 'past', true );
	fill( w, cw.allCells(), ( c ) => c.answer );
	el.querySelector( '[data-action="check-all"]' ).click();
	await wait( 1100 + 320 + 60 );
	assert.match( el.querySelector( '.w3pie-crossword__status' ).textContent, /All correct/ );
	assert.strictEqual( el.querySelector( '.w3pie-crossword__confetti' ).children.length, 80 );
} );

test( 'with reduced motion, check answers at once with no sweep or confetti', () => {
	const { w, el, cw } = page();
	const entry = cw.entries[ 0 ];
	fill( w, entry.cells, ( c ) => c.answer );
	entry.cells[ 0 ].input.focus();
	cw.dir = entry.direction;
	el.querySelector( '[data-action="check-word"]' ).click();
	assert.ok( entry.cells.every( ( c ) => ! c.box.classList.contains( 'is-sweep' ) ) );
	assert.strictEqual( el.querySelector( '.w3pie-crossword__confetti' ), null );
	assert.match( el.querySelector( '.w3pie-crossword__status' ).textContent, /That word is right/ );
} );

test( 'clear during a check stops it', async () => {
	const { w, el, cw } = page( null, 'past', true );
	const entry = cw.entries[ 0 ];
	fill( w, entry.cells, ( c ) => ( c.answer === 'Q' ? 'Z' : 'Q' ) );
	el.querySelector( '[data-action="check-all"]' ).click();
	el.querySelector( '[data-action="clear"]' ).click();
	assert.ok( cw.allCells().every( ( c ) => ! c.box.classList.contains( 'is-sweep' ) ) );
	await wait( 1500 );
	assert.ok( cw.allCells().every( ( c ) => ! c.box.classList.contains( 'is-x' ) && ! c.box.classList.contains( 'is-wrong' ) ) );
	assert.strictEqual( el.querySelector( '.w3pie-crossword__status' ).textContent, '' );
} );

test( 'choices follow the active clue and the explanation link stays independent', () => {
	const { el, cw } = page( null, 'current' );
	const current = el.querySelector( '.w3pie-crossword__current' );
	const first = cw.entries.find( ( e ) => e.enumeration.includes( ',' ) );
	const next = cw.entries.find( ( e ) => e !== first );
	for ( const entry of [ first, next ] ) {
		entry.li.click();
		const rows = current.querySelectorAll( '.w3pie-crossword__choices > span' );
		assert.strictEqual( rows.length, 4 );
		const data = cw.data.entries[ entry.index ];
		assert.ok( data.choices.includes( data.display ) );
		const blanks = data.display.replace( /[a-z0-9]/gi, '□' ).replace( /[^□ -]/g, '' );
		const clueRows = entry.li.querySelectorAll( '.w3pie-crossword__choices > span' );
		data.choices.forEach( ( text, i ) => {
			const expected = 'ABCD'[ i ] + '. ' + ( text === data.display ? blanks : text );
			assert.strictEqual( rows[ i ].textContent, expected );
			assert.strictEqual( clueRows[ i ].textContent, expected );
		} );
		assert.strictEqual( current.querySelector( 'a' ).href, entry.li.querySelector( 'a' ).href );
	}
	assert.ok( ! first.li.classList.contains( 'is-active' ) );
	const link = first.li.querySelector( 'a' );
	link.addEventListener( 'click', ( event ) => event.preventDefault() );
	link.click();
	assert.ok( next.li.classList.contains( 'is-active' ) );
} );
