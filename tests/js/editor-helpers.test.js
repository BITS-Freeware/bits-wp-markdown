'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { imageMarkdown, latestGate } = require( '../../assets/js/editor-helpers.js' );

test( 'writes a plain image unchanged', () => {
	assert.equal( imageMarkdown( 'A cat', 'https://example.com/cat.jpg' ), '![A cat](https://example.com/cat.jpg)' );
} );

test( 'escapes brackets and backslashes in alt text', () => {
	assert.equal( imageMarkdown( 'Figure [1] \\ note', 'https://example.com/a.jpg' ), '![Figure \\[1\\] \\\\ note](https://example.com/a.jpg)' );
} );

test( 'keeps alt text on one line', () => {
	assert.equal( imageMarkdown( 'one\ntwo', 'https://example.com/a.jpg' ), '![one two](https://example.com/a.jpg)' );
} );

test( 'encodes spaces, parentheses, and angle brackets in the URL', () => {
	assert.equal(
		imageMarkdown( 'x', 'https://example.com/my photo (1)<2>.jpg' ),
		'![x](https://example.com/my%20photo%20%281%29%3C2%3E.jpg)'
	);
} );

test( 'an empty alt still makes an image', () => {
	assert.equal( imageMarkdown( '', 'https://example.com/a.jpg' ), '![](https://example.com/a.jpg)' );
} );

test( 'only the newest request is the latest', () => {
	const gate = latestGate();
	const first = gate.next();
	const second = gate.next();
	assert.equal( gate.isLatest( first ), false );
	assert.equal( gate.isLatest( second ), true );
	const third = gate.next();
	assert.equal( gate.isLatest( second ), false );
	assert.equal( gate.isLatest( third ), true );
} );
