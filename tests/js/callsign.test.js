/**
 * Front-end tests for the call sign game, run in Node with jsdom.
 *
 *   npm install --no-save jsdom     (once, anywhere on NODE_PATH)
 *   node --test tests/js/*.test.js
 *
 * Needs PHP on the PATH to render the game markup. The members are made up.
 */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert' );
const path = require( 'node:path' );
const fs = require( 'node:fs' );
const { execFileSync } = require( 'node:child_process' );
const { JSDOM } = require( 'jsdom' );

const root = path.resolve( __dirname, '../..' );
const fixture = path.join( root, 'tests/render-callsign-fixture.php' );
function php( ...args ) {
	return execFileSync( 'php', [ fixture, ...args ], { cwd: root } ).toString();
}
// A day far ahead, so the page never looks out of date while tests run.
const FUTURE = '2099-06-15';
const pages = { future: php( FUTURE ), old: php( '2018-01-01' ), link: php( FUTURE, 'html', 'link' ) };
const futureData = JSON.parse( php( FUTURE, 'json' ) );
const practiceData = JSON.parse( php( FUTURE, 'practice' ) );
const storeJs = fs.readFileSync( path.join( root, 'assets/js/w3pie-games-store.js' ), 'utf8' );
const viewJs = fs.readFileSync( path.join( root, 'blocks/callsign/view.js' ), 'utf8' );
const css = fs.readFileSync( path.join( root, 'blocks/callsign/style.css' ), 'utf8' );

// Finished games run a countdown timer; close every window so Node can exit.
const windows = [];
test.after( () => windows.forEach( ( w ) => w.close() ) );

function page( opts ) {
	opts = opts || {};
	const dom = new JSDOM(
		'<!doctype html><head>' + ( opts.head || '' ) + '</head><body><input id="search" type="text">' + pages[ opts.page || 'future' ] + '</body>',
		{ runScripts: 'outside-only', url: 'https://w3pie.test/games/' }
	);
	const w = dom.window;
	windows.push( w );
	if ( opts.storage ) {
		Object.keys( opts.storage ).forEach( ( k ) => w.localStorage.setItem( k, opts.storage[ k ] ) );
	}
	w.fetch = opts.fetch || ( () => Promise.reject( new Error( 'no fetch in this test' ) ) );
	w.eval( storeJs );
	w.eval( viewJs );
	w.document.dispatchEvent( new w.Event( 'DOMContentLoaded' ) );
	const el = w.document.querySelector( '.w3pie-callsign' );
	const game = el.w3pieCallsign;
	return { w, el, game, api: w.W3PIEGames.Callsign };
}

// Objects from the jsdom window have that window's prototypes; compare plain copies.
const plain = ( v ) => JSON.parse( JSON.stringify( v ) );

function type( w, text ) {
	text.split( '' ).forEach( ( k ) => {
		w.document.body.dispatchEvent( new w.KeyboardEvent( 'keydown', { key: k, bubbles: true, cancelable: true } ) );
	} );
}

function wrongGuess( answer ) {
	// Same length, has a digit and letters, and isn't the answer.
	const g = ( 'Q9' + 'ZZZZZZZ' ).slice( 0, answer.length );
	return g === answer ? g.replace( 'Q', 'J' ) : g;
}

test( 'board has one row per try and one tile per character', () => {
	const { el, game } = page();
	const rows = el.querySelectorAll( '.w3pie-callsign__row' );
	assert.strictEqual( rows.length, 6 );
	assert.strictEqual( rows[ 0 ].querySelectorAll( '.w3pie-callsign__tile' ).length, futureData.length );
	assert.strictEqual( game.answer.length, futureData.length );
	assert.strictEqual( el.querySelector( '.w3pie-callsign__name' ).textContent, futureData.name );
	assert.strictEqual( el.querySelectorAll( '.w3pie-callsign__key' ).length, 10 + 26 + 2, 'digits, letters, Enter and Delete' );
} );

test( 'scores like the PHP side', () => {
	const { api } = page();
	assert.deepStrictEqual( plain( api.score( 'K3ABW', 'W3PIE' ) ), [ 'none', 'right', 'none', 'none', 'place' ] );
	assert.deepStrictEqual( plain( api.score( 'AKKZZZ', 'KA3XYZ' ) ), [ 'place', 'place', 'none', 'none', 'none', 'right' ] );
	assert.deepStrictEqual( plain( api.score( 'KKKK', 'K3AB' ) ), [ 'right', 'none', 'none', 'none' ] );
	assert.deepStrictEqual( plain( api.score( 'AK3Z', 'KK3A' ) ), [ 'place', 'right', 'right', 'none' ] );
} );

test( 'a short guess or one without a digit is not taken', () => {
	const { w, el, game } = page();
	type( w, 'AB' );
	game.press( 'Enter' );
	assert.strictEqual( game.guesses.length, 0 );
	assert.match( el.querySelector( '.w3pie-callsign__status' ).textContent, /Type all/ );
	type( w, 'CDEFGH' );
	game.press( 'Enter' );
	assert.strictEqual( game.guesses.length, 0 );
	assert.match( el.querySelector( '.w3pie-callsign__status' ).textContent, /digit/ );
} );

test( 'a wrong try colours tiles and keys and is saved', () => {
	const { w, el, game } = page();
	const guess = wrongGuess( game.answer );
	type( w, guess );
	game.press( 'Enter' );
	assert.strictEqual( game.guesses.length, 1 );
	const tiles = el.querySelectorAll( '.w3pie-callsign__row' )[ 0 ].querySelectorAll( '.w3pie-callsign__tile' );
	tiles.forEach( ( t ) => assert.ok( t.getAttribute( 'data-state' ) ) );
	assert.ok( el.querySelector( '.w3pie-callsign__key[data-key="Z"]' ).getAttribute( 'data-state' ) );
	const saved = JSON.parse( w.localStorage.getItem( 'w3pie-games:callsign:' + FUTURE ) );
	assert.deepStrictEqual( saved.guesses, [ guess ] );
	assert.strictEqual( el.querySelector( '.w3pie-callsign__result' ).hidden, true );
} );

test( 'the right call sign wins, shows the answer and counts the streak', () => {
	const { w, el, game } = page();
	type( w, game.answer.toLowerCase() );
	game.press( 'Enter' );
	assert.strictEqual( game.won, true );
	assert.strictEqual( el.querySelector( '.w3pie-callsign__result' ).hidden, false );
	assert.match( el.querySelector( '.w3pie-callsign__answer' ).textContent, new RegExp( futureData.name + ' is ' + game.answer ) );
	const stats = JSON.parse( w.localStorage.getItem( 'w3pie-games:callsign:stats' ) );
	assert.strictEqual( stats.played, 1 );
	assert.strictEqual( stats.won, 1 );
	assert.strictEqual( stats.streak, 1 );
	assert.strictEqual( game.press( 'A' ), false, 'no more typing once done' );
} );

test( 'six wrong tries lose and give the answer', () => {
	const { w, el, game } = page();
	for ( let i = 0; i < 6; i++ ) {
		type( w, wrongGuess( game.answer ) );
		game.press( 'Enter' );
	}
	assert.strictEqual( game.done, true );
	assert.strictEqual( game.won, false );
	assert.match( el.querySelector( '.w3pie-callsign__answer' ).textContent, new RegExp( game.answer ) );
	assert.strictEqual( JSON.parse( w.localStorage.getItem( 'w3pie-games:callsign:stats' ) ).streak, 0 );
} );

test( 'tries come back after a reload, and a finished day is not counted twice', () => {
	const first = page();
	type( first.w, first.game.answer );
	first.game.press( 'Enter' );
	const storage = {};
	for ( let i = 0; i < first.w.localStorage.length; i++ ) {
		const k = first.w.localStorage.key( i );
		storage[ k ] = first.w.localStorage.getItem( k );
	}
	const again = page( { storage } );
	assert.strictEqual( again.game.done, true );
	assert.strictEqual( again.game.won, true );
	assert.strictEqual( JSON.parse( again.w.localStorage.getItem( 'w3pie-games:callsign:stats' ) ).played, 1 );
} );

test( 'typing in another box on the page is left alone', () => {
	const { w, game } = page();
	const search = w.document.getElementById( 'search' );
	search.dispatchEvent( new w.KeyboardEvent( 'keydown', { key: 'K', bubbles: true, cancelable: true } ) );
	assert.strictEqual( game.typed, '' );
} );

test( 'on-screen keys type', () => {
	const { w, el, game } = page();
	el.querySelector( '.w3pie-callsign__key[data-key="K"]' ).click();
	el.querySelector( '.w3pie-callsign__key[data-key="3"]' ).click();
	assert.strictEqual( game.typed, 'K3' );
	el.querySelector( '.w3pie-callsign__key[data-key="Backspace"]' ).click();
	assert.strictEqual( game.typed, 'K' );
} );

test( 'site date follows the site time zone', () => {
	const { api } = page();
	const at = new Date( '2026-12-19T03:30:00Z' ); // 10:30 PM on the 18th in New York.
	assert.deepStrictEqual( plain( api.siteToday( 'America/New_York', -18000, at ) ), { date: '2026-12-18', secondsLeft: 5400 } );
	assert.strictEqual( api.siteToday( 'UTC', 0, at ).date, '2026-12-19' );
	assert.strictEqual( api.siteToday( '+05:30', 0, new Date( '2026-12-18T19:00:00Z' ) ).date, '2026-12-19' );
	assert.strictEqual( api.siteToday( '', -18000, at ).date, '2026-12-18', 'offset fallback' );
	assert.strictEqual( api.dayBefore( '2027-01-01' ), '2026-12-31' );
} );

test( 'streaks count days in a row', () => {
	const { api } = page();
	let s = api.updateStats( {}, '2026-12-16', true, 3 );
	s = api.updateStats( s, '2026-12-17', true, 2 );
	assert.strictEqual( s.streak, 2 );
	assert.strictEqual( api.updateStats( s, '2026-12-17', true, 2 ).played, 2, 'same day not counted again' );
	s = api.updateStats( s, '2026-12-19', true, 4 );
	assert.strictEqual( s.streak, 1, 'a missed day starts over' );
	assert.strictEqual( s.best, 2 );
	assert.strictEqual( api.currentStreak( s, '2026-12-21' ), 0, 'shown as 0 once a day is missed' );
} );

test( 'share text has the grid and no answer', () => {
	const { w, game, api } = page();
	type( w, wrongGuess( game.answer ) );
	game.press( 'Enter' );
	type( w, game.answer );
	game.press( 'Enter' );
	const text = api.shareText( game.data, game.guesses, game.won );
	assert.match( text, new RegExp( '^W3PIE Call Sign Wordle 06\\.15\\.99\\n' + futureData.name + ' 2/6\\n' ) );
	assert.ok( ! text.includes( game.answer ) );
	assert.strictEqual( text.split( '\n' ).length, 4, 'title, name and score, two grid rows' );
} );

async function copyResult( opts ) {
	const { w, el, game, api } = page( opts );
	w.history.replaceState( null, '', '/index.php/w3pie-call-sign-wordle/?ref=x#top' );
	let copied = '';
	Object.defineProperty( w.navigator, 'clipboard', { value: { writeText: ( t ) => { copied = t; return Promise.resolve(); } } } );
	type( w, game.answer );
	game.press( 'Enter' );
	el.querySelector( '[data-action="share"]' ).click();
	await new Promise( ( r ) => setTimeout( r, 10 ) );
	return { copied, game, api };
}

test( 'copied result has no link while the setting is off', async () => {
	const { copied, game } = await copyResult();
	assert.strictEqual( game.daily.shareLink, false, 'off by default' );
	const lines = copied.split( '\n' );
	assert.strictEqual( lines.length, 3, 'title, name and score, one grid row' );
	assert.strictEqual( lines[ 1 ], futureData.name + ' 1/6' );
	assert.ok( ! copied.includes( 'http' ), 'no link' );
} );

test( 'copied result ends with a link to the game page when the setting is on', async () => {
	const { copied, game, api } = await copyResult( { page: 'link' } );
	assert.strictEqual( game.daily.shareLink, true );
	assert.strictEqual( api.pageUrl(), 'https://w3pie.test/index.php/w3pie-call-sign-wordle/' );
	const lines = copied.split( '\n' );
	assert.strictEqual( lines.length, 4, 'title, name and score, one grid row, link' );
	assert.strictEqual( lines[ lines.length - 1 ], 'https://w3pie.test/index.php/w3pie-call-sign-wordle/' );
	assert.strictEqual( lines[ 1 ], futureData.name + ' 1/6' );
	assert.ok( ! copied.includes( game.answer ), 'no answer in the copied text' );
} );

test( 'a page kept by a cache from an earlier day loads today\'s member', async () => {
	let asked = '';
	const { game, el } = page( {
		page: 'old',
		fetch: ( url ) => {
			asked = url;
			return Promise.resolve( { ok: true, json: () => Promise.resolve( futureData ) } );
		},
	} );
	await new Promise( ( r ) => setTimeout( r, 20 ) );
	assert.match( asked, /\/wp-json\/w3pie-games\/v1\/callsign\?date=\d{4}-\d{2}-\d{2}$/ );
	assert.strictEqual( game.data.date, FUTURE );
	assert.strictEqual( el.querySelector( '.w3pie-callsign__name' ).textContent, futureData.name );
	assert.strictEqual( el.querySelectorAll( '.w3pie-callsign__row' )[ 0 ].children.length, futureData.length );
} );

test( 'theme button styles do not change the keys', () => {
	const theme = '<style>button, input[type="submit"] { background: #289dcc; color: #fff; padding: 10px 20px; text-transform: uppercase; border-radius: 0; margin: 5px; }' +
		'#page button { background-color: red; }</style><style>' + css + '</style>';
	const dom = new JSDOM( '<!doctype html><head>' + theme + '</head><body><div id="page"><div class="w3pie-game w3pie-callsign"><button class="w3pie-callsign__key" data-key="K">K</button></div></div></body>' );
	const s = dom.window.getComputedStyle( dom.window.document.querySelector( 'button' ) );
	assert.notStrictEqual( s.backgroundColor, 'rgb(255, 0, 0)' );
	assert.notStrictEqual( s.backgroundColor, 'rgb(40, 157, 204)' );
	assert.strictEqual( s.paddingTop, '0px' );
	assert.strictEqual( s.marginTop, '0px' );
	assert.strictEqual( s.textTransform, 'none' );
} );

test( 'sizes don\'t depend on the theme\'s root font size', () => {
	// ColorMag sets the root font size to 10px, which made rem sizes tiny.
	const noComments = css.replace( /\/\*[\s\S]*?\*\//g, '' );
	assert.ok( ! /\d\s*rem\b/.test( noComments ), 'no rem units in the call sign styles' );
	assert.match( noComments, /max-width:\s*600px/, 'the game can grow to fill the content column' );
} );

test( 'the board knows its rows and columns before the script runs', () => {
	assert.match( pages.future, new RegExp( 'style="--w3pie-len:' + futureData.length + ';--w3pie-rows:6"' ) );
} );

test( 'the question stands out: the name gets its own large line', () => {
	const theme = '<style>html { font-size: 62.5%; } .entry-content p { font-size: 1.4rem; margin: 0 0 30px; } strong { font-size: 1em; }</style><style>' + css + '</style>';
	const dom = new JSDOM( '<!doctype html><head>' + theme + '</head><body><div class="entry-content">' + pages.future + '</div></body>' );
	const d = dom.window.document;
	const style = ( sel ) => dom.window.getComputedStyle( d.querySelector( sel ) );
	assert.strictEqual( d.querySelector( '.w3pie-callsign__name' ).textContent, futureData.name );
	assert.strictEqual( style( '.w3pie-callsign__ask' ).display, 'block', 'name starts its own line' );
	// jsdom can't measure the column, so it gives the smallest size of each clamp().
	assert.ok( parseFloat( style( '.w3pie-callsign__name' ).fontSize ) >= 30, 'name at least 30px, not the theme\'s 14px' );
	assert.ok( parseFloat( style( '.w3pie-callsign__prompt' ).fontSize ) >= 18, 'question line at least 18px' );
	assert.strictEqual( style( '.w3pie-callsign__name' ).fontWeight, '800' );
} );

function practicePage() {
	const asked = [];
	const p = page( {
		fetch: ( url ) => {
			asked.push( url );
			return Promise.resolve( { ok: true, json: () => Promise.resolve( practiceData ) } );
		},
	} );
	return Object.assign( p, { asked } );
}

const tick = () => new Promise( ( r ) => setTimeout( r, 20 ) );

test( 'after today\'s game, Practice plays the other members without touching the day', async () => {
	const { w, el, game, asked } = practicePage();
	assert.strictEqual( practiceData.members.length, 2, 'fixture: three members, today\'s left out' );
	type( w, game.answer );
	game.press( 'Enter' );
	const dayKey = 'w3pie-games:callsign:' + FUTURE;
	const daySaved = w.localStorage.getItem( dayKey );
	const statsSaved = w.localStorage.getItem( 'w3pie-games:callsign:stats' );
	const practice = el.querySelector( '[data-action="practice"]' );
	assert.ok( practice && ! el.querySelector( '.w3pie-callsign__result' ).hidden, 'Practice button shows after the game' );
	practice.click();
	await tick();
	assert.match( asked[ 0 ], /\/wp-json\/w3pie-games\/v1\/callsign\/practice\?date=2099-06-15$/ );
	assert.strictEqual( game.mode, 'practice' );
	assert.strictEqual( el.querySelector( '.w3pie-callsign__badge' ).textContent, 'Practice' );
	assert.strictEqual( el.querySelector( '.w3pie-callsign__practice' ).hidden, false );
	assert.strictEqual( el.querySelector( '.w3pie-callsign__result' ).hidden, true );
	const names = practiceData.members.map( ( m ) => m.name );
	assert.ok( names.includes( game.data.name ), 'a practice member' );
	assert.notStrictEqual( game.data.name, futureData.name, 'not today\'s member' );

	// Win one, then Enter goes to the next member.
	type( w, game.answer );
	game.press( 'Enter' );
	assert.match( el.querySelector( '.w3pie-callsign__tally' ).textContent, /1 solved, 0 missed, 0 skipped/ );
	assert.strictEqual( el.querySelector( '[data-action="next"]' ).hidden, false );
	const first = game.data.name;
	game.press( 'Enter' );
	assert.strictEqual( game.done, false, 'next member ready' );
	assert.notStrictEqual( game.data.name, first, 'a different member next' );

	// Skip shows who it was and moves on.
	const skipped = game.data.name;
	const skippedCall = game.answer;
	el.querySelector( '[data-action="skip"]' ).click();
	assert.match( el.querySelector( '.w3pie-callsign__status' ).textContent, new RegExp( 'Skipped: ' + skipped + ' is ' + skippedCall ) );
	assert.match( el.querySelector( '.w3pie-callsign__tally' ).textContent, /1 skipped/ );

	assert.strictEqual( w.localStorage.getItem( dayKey ), daySaved, 'day\'s tries untouched' );
	assert.strictEqual( w.localStorage.getItem( 'w3pie-games:callsign:stats' ), statsSaved, 'daily stats untouched' );

	// Back to today's game shows the finished day again.
	el.querySelector( '[data-action="back"]' ).click();
	assert.strictEqual( game.mode, 'daily' );
	assert.strictEqual( game.data.name, futureData.name );
	assert.strictEqual( game.won, true );
	assert.strictEqual( el.querySelector( '.w3pie-callsign__result' ).hidden, false );
	assert.strictEqual( el.querySelector( '.w3pie-callsign__badge' ).textContent, 'Call sign of the day' );
	assert.strictEqual( el.querySelector( '.w3pie-callsign__practice' ).hidden, true );
} );

test( 'practice keeps going after everyone has had a turn', async () => {
	const { w, el, game } = practicePage();
	type( w, wrongGuess( game.answer ) );
	for ( let i = 0; i < 6; i++ ) {
		type( w, wrongGuess( game.answer ) );
		game.press( 'Enter' );
	}
	el.querySelector( '[data-action="practice"]' ).click();
	await tick();
	for ( let i = 0; i < 7; i++ ) {
		el.querySelector( '[data-action="skip"]' ).click();
	}
	assert.match( el.querySelector( '.w3pie-callsign__tally' ).textContent, /7 skipped/ );
	assert.ok( practiceData.members.map( ( m ) => m.name ).includes( game.data.name ) );
} );

test( 'result and skip messages are large, with the call sign picked out', async () => {
	const theme = '<style>html { font-size: 62.5%; } .entry-content p { font-size: 1.4rem; margin: 0 0 30px; }</style><style>' + css + '</style>';
	const { w, el, game } = practicePage();
	w.document.head.insertAdjacentHTML( 'beforeend', theme );
	w.document.body.classList.add( 'entry-content' );
	el.parentNode.classList.add( 'entry-content' );
	for ( let i = 0; i < 6; i++ ) {
		type( w, wrongGuess( game.answer ) );
		game.press( 'Enter' );
	}
	const answer = el.querySelector( '.w3pie-callsign__answer' );
	assert.match( answer.textContent, new RegExp( 'Out of tries\\. ' + futureData.name + ' is ' + game.answer ) );
	assert.strictEqual( answer.querySelector( '.w3pie-callsign__call' ).textContent, game.answer );
	assert.ok( parseFloat( w.getComputedStyle( answer ).fontSize ) >= 20, 'answer line at least 20px' );
	assert.strictEqual( el.querySelector( '.w3pie-callsign__status' ).textContent, '', 'no second line saying the same thing' );

	el.querySelector( '[data-action="practice"]' ).click();
	await tick();
	const skippedCall = game.answer;
	el.querySelector( '[data-action="skip"]' ).click();
	const status = el.querySelector( '.w3pie-callsign__status' );
	assert.ok( status.classList.contains( 'is-result' ) );
	assert.strictEqual( status.querySelector( '.w3pie-callsign__call' ).textContent, skippedCall );
	assert.ok( parseFloat( w.getComputedStyle( status ).fontSize ) >= 20, 'skip line at least 20px' );
} );

// jsdom has no layout, so these tests give the elements the sizes a phone would.
function fakeLayout( w, game, opts ) {
	const rect = ( h, top ) => () => ( { top: top || 0, bottom: ( top || 0 ) + h, height: h, width: 0, left: 0, right: 0 } );
	const tile = opts.tile || 72;
	const key = opts.key || 58;
	const keyRows = opts.keyboard === false ? 0 : 4;
	const kb = keyRows ? keyRows * key + 3 * 8 : 0;
	const board = game.data.guesses * tile + ( game.data.guesses - 1 ) * 6;
	Object.defineProperty( game.root, 'clientWidth', { value: opts.width, configurable: true } );
	game.rows[ 0 ].tiles[ 0 ].getBoundingClientRect = rect( tile );
	game.keyboardEl.getBoundingClientRect = rect( kb );
	game.keyboardEl.querySelector( 'button' ).getBoundingClientRect = rect( key );
	game.root.getBoundingClientRect = rect( opts.other + board + kb, opts.top || 0 );
	Object.defineProperty( w, 'innerHeight', { value: opts.view, configurable: true } );
	Object.defineProperty( w, 'innerWidth', { value: opts.width, configurable: true } );
}

function fitted( el ) {
	return {
		tile: parseInt( el.style.getPropertyValue( '--w3pie-tile-fit' ), 10 ),
		key: parseInt( el.style.getPropertyValue( '--w3pie-key-h' ), 10 ),
	};
}

test( 'on a phone, tiles and keys shrink so the whole game and keyboard fit', () => {
	const { w, el, game } = page();
	// An iPhone in Safari: 393px wide, about 740px of page showing, 50px menu bar.
	game.cover = 50;
	fakeLayout( w, game, { width: 393, view: 740, other: 240 } );
	game.fit();
	const { tile, key } = fitted( el );
	const height = 240 + 6 * tile + 5 * 6 + 4 * key + 3 * 8;
	assert.ok( height <= 740 - 50, 'fits under the menu bar: ' + height + 'px' );
	assert.ok( height > 740 - 50 - 40, 'and uses the space: ' + height + 'px' );
	assert.ok( tile >= 26 && key >= 34 );
} );

test( 'on a tall screen, tiles grow up to what the width allows', () => {
	const { w, el, game } = page();
	fakeLayout( w, game, { width: 600, view: 1400, other: 240 } );
	game.fit();
	assert.strictEqual( fitted( el ).tile, 80, 'largest size' );
	fakeLayout( w, game, { width: 300, view: 1400, other: 240 } );
	game.fit();
	const narrow = fitted( el ).tile;
	assert.ok( narrow * futureData.length + ( futureData.length - 1 ) * 6 <= 300, 'never wider than the column' );
} );

test( 'once the day is over the keyboard hides and the result gets its room', () => {
	const { w, el, game } = page();
	type( w, game.answer );
	game.press( 'Enter' );
	const css = fs.readFileSync( path.join( root, 'blocks/callsign/style.css' ), 'utf8' );
	assert.match( css, /:not\(\.is-practice\)\.is-won \.w3pie-callsign__keyboard/ );
	fakeLayout( w, game, { width: 393, view: 740, other: 420, keyboard: false } );
	game.fit();
	const { tile } = fitted( el );
	assert.ok( 420 + 6 * tile + 30 <= 740 - 12, 'result and board fit together' );
} );

test( 'on load, a game that runs off the screen scrolls into view under the menu bar', () => {
	const { w, el, game } = page();
	const scrolls = [];
	const bar = w.document.createElement( 'nav' );
	bar.style.position = 'sticky';
	bar.getBoundingClientRect = () => ( { top: 0, bottom: 50, height: 50 } );
	w.document.body.prepend( bar );
	w.document.elementFromPoint = () => bar;
	let top = 300;
	w.scrollBy = ( x, y ) => {
		scrolls.push( y );
		top -= y;
	};
	fakeLayout( w, game, { width: 393, view: 740, other: 240 } );
	game.root.getBoundingClientRect = () => ( { top, bottom: top + 900, height: 900 } );
	game.scrollIntoPlace();
	assert.strictEqual( game.cover, 50, 'menu bar found' );
	assert.strictEqual( top, 54, 'game starts just under the menu bar' );
	assert.strictEqual( scrolls.length, 2 );
	assert.ok( fitted( el ).tile > 0, 'refitted for the space under the bar' );
} );

test( 'copied result matches the club\'s format, X/6 for a loss', () => {
	const { api } = page();
	const grid = ( row ) => row.map( ( r ) => ( { right: 'right', place: 'place', none: 'none' }[ r ] ) );
	const guesses = [
		{ guess: 'A', result: grid( [ 'right', 'right', 'right', 'right', 'none' ] ) },
		{ guess: 'B', result: grid( [ 'none', 'none', 'none', 'none', 'place' ] ) },
	];
	const data = { date: '2026-12-19', name: 'Test Member', guesses: 6 };
	assert.strictEqual(
		api.shareText( data, guesses, false, 'https://w3pie.org/index.php/w3pie-call-sign-wordle/' ),
		'W3PIE Call Sign Wordle 12.19.26\nTest Member X/6\n\uD83D\uDFE9\uD83D\uDFE9\uD83D\uDFE9\uD83D\uDFE9\u2B1C\n\u2B1C\u2B1C\u2B1C\u2B1C\uD83D\uDFE8\nhttps://w3pie.org/index.php/w3pie-call-sign-wordle/'
	);
} );
