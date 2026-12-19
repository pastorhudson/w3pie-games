/**
 * Front-end tests for the games preview, run in Node with jsdom.
 *
 *   npm install --no-save jsdom     (once, anywhere on NODE_PATH)
 *   node --test tests/js/*.test.js
 *
 * Needs PHP on the PATH. The members are made up.
 */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert' );
const path = require( 'node:path' );
const fs = require( 'node:fs' );
const { execFileSync } = require( 'node:child_process' );
const { JSDOM } = require( 'jsdom' );

const root = path.resolve( __dirname, '../..' );
const fixture = path.join( root, 'tests/render-preview-fixture.php' );
const php = ( ...args ) => execFileSync( 'php', [ fixture, ...args ], { cwd: root } ).toString();
const DAY = '2099-06-15';
const pages = { day: php( DAY ), old: php( '2018-01-01' ) };
const data = JSON.parse( php( DAY, 'json' ) );
const read = ( f ) => fs.readFileSync( path.join( root, f ), 'utf8' );
const scripts = [ read( 'assets/js/w3pie-games-store.js' ), read( 'blocks/callsign/view.js' ), read( 'blocks/games-preview/view.js' ) ];
const css = read( 'blocks/games-preview/style.css' );

const windows = [];
test.after( () => windows.forEach( ( w ) => w.close() ) );

function page( opts ) {
	opts = opts || {};
	const dom = new JSDOM( '<!doctype html><head>' + ( opts.head || '' ) + '</head><body>' + pages[ opts.page || 'day' ] + '</body>', {
		runScripts: 'outside-only',
		url: 'https://w3pie.test/',
	} );
	const w = dom.window;
	windows.push( w );
	Object.keys( opts.storage || {} ).forEach( ( k ) => w.localStorage.setItem( 'w3pie-games:' + k, JSON.stringify( opts.storage[ k ] ) ) );
	w.fetch = opts.fetch || ( () => Promise.reject( new Error( 'no fetch' ) ) );
	scripts.forEach( ( s ) => w.eval( s ) );
	w.document.dispatchEvent( new w.Event( 'DOMContentLoaded' ) );
	const el = w.document.querySelector( '.w3pie-preview' );
	const cs = el.querySelector( '.w3pie-preview__card--callsign' );
	const cw = el.querySelector( '.w3pie-preview__card--crossword' );
	const text = ( card, cls ) => card.querySelector( '.w3pie-preview__' + cls ).textContent.trim();
	return { w, el, cs, cw, text, api: w.W3PIEGames.Callsign };
}

function answer() {
	const { api } = page();
	return api.decode( data.callsign.code, data.callsign.date );
}

test( 'with nothing played, the cards invite you in and link to the games', () => {
	const { cs, cw, text } = page();
	assert.strictEqual( cs.getAttribute( 'href' ), data.callsign.url );
	assert.strictEqual( cw.getAttribute( 'href' ), data.crossword.url );
	assert.strictEqual( text( cs, 'name' ), data.callsign.name );
	assert.match( text( cs, 'status' ), /^6 tries to name/ );
	assert.strictEqual( text( cs, 'cta' ), 'Play today\u2019s game' );
	assert.strictEqual( cs.querySelectorAll( '.w3pie-preview__tile' ).length, data.callsign.length * 6, 'a blank board, one tile per character for each try' );
	assert.strictEqual( cs.querySelectorAll( '.w3pie-preview__tile[data-state]' ).length, 0 );
	assert.match( text( cw, 'status' ), /20 clues from the General exam questions/ );
	assert.strictEqual( text( cw, 'cta' ), 'Play this week\'s puzzle' );
} );

test( 'a game under way shows coloured squares, never the letters', () => {
	const a = answer();
	const wrong = ( 'Q9ZZZZZ' ).slice( 0, a.length );
	const { cs, text } = page( { storage: { [ 'callsign:' + DAY ]: { v: 1, length: a.length, guesses: [ wrong ] } } } );
	assert.match( text( cs, 'status' ), /1 of 6 tries used/ );
	assert.strictEqual( text( cs, 'cta' ), 'Keep playing' );
	assert.strictEqual( cs.querySelectorAll( '.w3pie-preview__row' ).length, 6, 'the whole board' );
	const tiles = cs.querySelectorAll( '.w3pie-preview__tile[data-state]' );
	assert.strictEqual( tiles.length, a.length, 'only the try you made is coloured' );
	cs.querySelectorAll( '.w3pie-preview__tile' ).forEach( ( t ) => {
		assert.strictEqual( t.textContent, '' );
	} );
	tiles.forEach( ( t ) => {
		assert.ok( t.getAttribute( 'data-state' ) );
		assert.strictEqual( t.textContent, '' );
	} );
	assert.ok( ! cs.textContent.includes( a ), 'no answer anywhere in the card' );
} );

test( 'a solved day and a lost day', () => {
	const a = answer();
	const won = page( { storage: { [ 'callsign:' + DAY ]: { v: 1, length: a.length, guesses: [ a ] } } } );
	assert.match( won.text( won.cs, 'status' ), /solved today\u2019s in 1 try/ );
	assert.strictEqual( won.text( won.cs, 'cta' ), 'See your result' );
	assert.ok( won.cs.classList.contains( 'is-won' ) );
	const wrong = ( 'Q9ZZZZZ' ).slice( 0, a.length );
	const lost = page( { storage: { [ 'callsign:' + DAY ]: { v: 1, length: a.length, guesses: Array( 6 ).fill( wrong ) } } } );
	assert.match( lost.text( lost.cs, 'status' ), /Out of tries today/ );
	assert.strictEqual( lost.cs.querySelectorAll( '.w3pie-preview__row' ).length, 6 );
	assert.ok( ! lost.cs.textContent.includes( a ), 'no answer on the card' );
} );

test( 'the crossword card shows the puzzle\'s shape, empty until you play', () => {
	const { cw } = page();
	const { rows, cols, shape } = data.crossword;
	const squares = cw.querySelectorAll( '.w3pie-preview__sq' );
	assert.strictEqual( squares.length, rows * cols, 'one square per grid position' );
	const letterSquares = cw.querySelectorAll( '.w3pie-preview__sq[data-i]' );
	assert.strictEqual( letterSquares.length, data.crossword.cells, 'letter squares match the puzzle' );
	assert.strictEqual( shape.replace( /0/g, '' ).length, data.crossword.cells );
	Array.prototype.forEach.call( letterSquares, ( sq ) => {
		assert.strictEqual( shape[ Number( sq.getAttribute( 'data-i' ) ) ], '1' );
		assert.strictEqual( sq.textContent, '', 'no letters before you play' );
	} );
	assert.match( cw.querySelector( '.w3pie-preview__grid' ).getAttribute( 'style' ), new RegExp( '--w3pie-pv-cols:' + cols ) );
} );

test( 'crossword progress shows your own letters in the grid and a filled bar', () => {
	const { rows, cols, shape } = data.crossword;
	const letters = Array( rows * cols ).fill( '' );
	const spots = [];
	for ( let i = 0; i < shape.length; i++ ) {
		if ( '1' === shape[ i ] ) {
			spots.push( i );
		}
	}
	const quarter = spots.slice( 0, Math.round( spots.length / 4 ) );
	quarter.forEach( ( i ) => {
		letters[ i ] = 'q';
	} );
	const part = page( { storage: { [ data.crossword.storageKey ]: { v: 1, letters, revealed: [], solved: false } } } );
	assert.match( part.text( part.cw, 'status' ), /25% filled in/ );
	assert.strictEqual( part.cw.querySelector( '.w3pie-preview__fill' ).style.width, '25%' );
	assert.strictEqual( part.text( part.cw, 'cta' ), 'Keep solving' );
	quarter.forEach( ( i ) => {
		assert.strictEqual( part.cw.querySelector( '.w3pie-preview__sq[data-i="' + i + '"]' ).textContent, 'Q', 'your letter, in capitals' );
	} );
	const shown = Array.prototype.filter.call( part.cw.querySelectorAll( '.w3pie-preview__sq' ), ( sq ) => sq.textContent ).length;
	assert.strictEqual( shown, quarter.length, 'only your letters, nothing else' );
	const done = page( { storage: { [ data.crossword.storageKey ]: { v: 1, letters, revealed: [], solved: true } } } );
	assert.match( done.text( done.cw, 'status' ), /You solved this week/ );
	assert.strictEqual( done.cw.querySelector( '.w3pie-preview__fill' ).style.width, '100%' );
	assert.ok( done.cw.classList.contains( 'is-won' ) );
} );

test( 'saved letters from a grid of another size are not drawn', () => {
	const letters = Array( 7 ).fill( 'Z' );
	const { cw } = page( { storage: { [ data.crossword.storageKey ]: { v: 1, letters, revealed: [], solved: false } } } );
	const shown = Array.prototype.filter.call( cw.querySelectorAll( '.w3pie-preview__sq' ), ( sq ) => sq.textContent ).length;
	assert.strictEqual( shown, 0 );
} );

test( 'the question mark stays with the member\'s name', () => {
	const { cs } = page();
	const who = cs.querySelector( '.w3pie-preview__who' );
	assert.strictEqual( who.textContent.trim(), data.callsign.name + '?' );
	assert.strictEqual( who.querySelector( '.w3pie-preview__name' ).textContent, data.callsign.name );
} );

test( 'a page a cache kept from an earlier day loads today\'s member', async () => {
	let asked = '';
	const fresh = Object.assign( {}, data.callsign, { url: undefined } );
	const { cs, text } = page( {
		page: 'old',
		fetch: ( url ) => {
			asked = url;
			return Promise.resolve( { ok: true, json: () => Promise.resolve( fresh ) } );
		},
	} );
	await new Promise( ( r ) => setTimeout( r, 20 ) );
	assert.match( asked, /\/wp-json\/w3pie-games\/v1\/callsign\?date=\d{4}-\d{2}-\d{2}$/ );
	assert.strictEqual( text( cs, 'name' ), data.callsign.name );
	assert.strictEqual( cs.querySelectorAll( '.w3pie-preview__tile' ).length, data.callsign.length * 6 );
} );

test( 'theme link styles don\'t change the cards', () => {
	const theme = '<style>a { color: rgb(255, 0, 0); text-decoration: underline; padding: 0; } #secondary a { background: rgb(0, 255, 0); }</style><style>' + css + '</style>';
	const dom = new JSDOM( '<!doctype html><head>' + theme + '</head><body><div id="secondary">' + pages.day + '</div></body>' );
	windows.push( dom.window );
	const s = dom.window.getComputedStyle( dom.window.document.querySelector( '.w3pie-preview__card' ) );
	assert.notStrictEqual( s.color, 'rgb(255, 0, 0)' );
	assert.match( s.textDecoration, /none/ );
	assert.notStrictEqual( s.backgroundColor, 'rgb(0, 255, 0)' );
	assert.strictEqual( s.paddingTop, '16px' );
} );
