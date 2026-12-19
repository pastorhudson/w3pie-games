/**
 * The embed on other websites: the frame reports its height, and the script
 * on the other site fits the frame to it. Run in Node with jsdom.
 */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert' );
const path = require( 'node:path' );
const fs = require( 'node:fs' );
const { JSDOM } = require( 'jsdom' );

const root = path.resolve( __dirname, '../..' );
const read = ( f ) => fs.readFileSync( path.join( root, f ), 'utf8' );
const hostJs = read( 'assets/js/embed.js' );
const frameJs = read( 'assets/js/embed-frame.js' );

const windows = [];
test.after( () => windows.forEach( ( w ) => w.close() ) );
const wait = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );

function host() {
	const dom = new JSDOM(
		'<!doctype html><body><iframe data-w3pie-games style="height:560px"></iframe><iframe class="other" style="height:100px"></iframe></body>',
		{ runScripts: 'outside-only', url: 'https://n3ron.test/' }
	);
	windows.push( dom.window );
	dom.window.eval( hostJs );
	return dom.window;
}

function frameWindow( w, iframe, height ) {
	const f = iframe.contentWindow;
	f.document.body.innerHTML = '<div class="w3pie-embed"><p>cards</p></div>';
	f.document.querySelector( '.w3pie-embed' ).getBoundingClientRect = () => ( { height } );
	// jsdom leaves a message's source empty; browsers set it to the sending frame.
	w.postMessage = ( data ) => w.dispatchEvent( new w.MessageEvent( 'message', { data, source: f } ) );
	f.eval( frameJs );
	return f;
}

test( 'the frame tells the page around it how tall the cards are, and the frame is fitted', async () => {
	const w = host();
	const iframe = w.document.querySelector( 'iframe[data-w3pie-games]' );
	frameWindow( w, iframe, 487.2 );
	await wait( 20 );
	assert.strictEqual( iframe.style.height, '488px' );
} );

test( 'only frames marked data-w3pie-games are changed, and only by their own message', async () => {
	const w = host();
	const other = w.document.querySelector( 'iframe.other' );
	const marked = w.document.querySelector( 'iframe[data-w3pie-games]' );
	frameWindow( w, other, 900 );
	await wait( 20 );
	assert.strictEqual( other.style.height, '100px', 'an unmarked frame is left alone' );
	assert.strictEqual( marked.style.height, '560px', 'a message from another frame does not size this one' );
} );

test( 'odd heights and other messages are ignored', async () => {
	const w = host();
	const iframe = w.document.querySelector( 'iframe[data-w3pie-games]' );
	const f = iframe.contentWindow;
	[ { type: 'w3pie-games:height', height: 99999 }, { type: 'w3pie-games:height', height: 'x' }, { type: 'other', height: 300 }, 'hello' ].forEach( ( data ) => {
		w.dispatchEvent( new w.MessageEvent( 'message', { data, source: f } ) );
	} );
	await wait( 10 );
	assert.strictEqual( iframe.style.height, '560px' );
} );

test( 'the host script can be included twice without doubling up', () => {
	const w = host();
	w.eval( hostJs );
	assert.strictEqual( w.W3PIEGamesEmbed, true );
} );
