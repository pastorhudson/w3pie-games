/**
 * Theme styles must not paint over the crossword's letter boxes.
 *
 * Themes style every text input. On w3pie.org that hid the highlight of the
 * selected word. The theme's stylesheet loads before the plugin's, as
 * WordPress loads them there. (jsdom's cascade is simpler than a browser's,
 * so this checks the common case; specificity and !important cover the rest.)
 */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert' );
const path = require( 'node:path' );
const fs = require( 'node:fs' );
const { JSDOM } = require( 'jsdom' );

const css = fs.readFileSync( path.resolve( __dirname, '../../blocks/crossword/style.css' ), 'utf8' );
const theme = [
	'input[type="text"], input[type="email"] { background-color: #fff; border: 1px solid #ccc; padding: 10px; height: 40px; box-shadow: inset 0 1px 2px #000; }',
	'#page input[type="text"] { background: #f8f8f8; }',
	'input[type="text"]:focus { background-color: #ffe; box-shadow: 0 0 4px blue; }',
].join( '\n' );

function input( cellClass ) {
	const dom = new JSDOM(
		'<style>' + theme + '</style><style>' + css + '</style>' +
		'<div id="page"><div class="w3pie-crossword"><div class="w3pie-crossword__cell ' + cellClass + '">' +
		'<input type="text" class="w3pie-crossword__input"></div></div></div>'
	);
	const el = dom.window.document.querySelector( 'input' );
	return { el, style: dom.window.getComputedStyle( el ), cell: dom.window.getComputedStyle( el.parentNode ) };
}

test( 'theme input styles do not cover the highlighted word', () => {
	const { style } = input( 'is-word' );
	assert.strictEqual( style.backgroundColor, 'rgba(0, 0, 0, 0)', 'letter box stays see-through' );
	assert.strictEqual( style.borderTopWidth, '0px', 'no theme border' );
	assert.strictEqual( style.boxShadow, 'none', 'no theme shadow' );
	assert.strictEqual( style.height, '100%', 'fills the cell' );
	assert.notStrictEqual( style.paddingTop, '10px', 'no theme padding' );
} );

test( 'wrong letters still show in red', () => {
	const { style } = input( 'is-wrong' );
	assert.strictEqual( style.textDecoration, 'line-through' );
} );

test( 'crossword squares are sized in px, so a 10px root font size does not shrink them', () => {
	const css = fs.readFileSync( path.join( __dirname, '../../blocks/crossword/style.css' ), 'utf8' );
	const noComments = css.replace( /\/\*[\s\S]*?\*\//g, '' );
	// ColorMag sets the root font size to 10px, which made rem sizes tiny.
	assert.ok( ! /\d\s*rem\b/.test( noComments ), 'no rem units in the crossword styles' );
	assert.match( noComments, /--w3pie-cell:\s*min\(\s*40px/, 'squares grow to 40px on a wide column' );
	assert.match( noComments, /font-size:\s*max\(\s*8px/, 'square numbers stay readable' );
} );
