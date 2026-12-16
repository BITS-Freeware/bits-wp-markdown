'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { continueList } = require( '../../assets/js/list-continuation.js' );

/**
 * Press Return where "|" marks the caret, and return the result with "|" at the new caret.
 *
 * @param {string} marked Source with one "|" for the caret.
 * @return {?string} New source with "|", or null when Return is left alone.
 */
function pressReturn( marked ) {
	const caret = marked.indexOf( '|' );
	const value = marked.slice( 0, caret ) + marked.slice( caret + 1 );
	const edit = continueList( value, caret, caret );
	if ( ! edit ) {
		return null;
	}
	assert.equal( edit.selectionStart, edit.selectionEnd );
	return edit.value.slice( 0, edit.selectionStart ) + '|' + edit.value.slice( edit.selectionStart );
}

test( 'continues bullets with the same marker', () => {
	assert.equal( pressReturn( '- one|' ), '- one\n- |' );
	assert.equal( pressReturn( '* one|' ), '* one\n* |' );
	assert.equal( pressReturn( '+ one|' ), '+ one\n+ |' );
} );

test( 'keeps indentation and spacing for nested items', () => {
	assert.equal( pressReturn( '- one\n  - two|' ), '- one\n  - two\n  - |' );
	assert.equal( pressReturn( '\t-   wide|' ), '\t-   wide\n\t-   |' );
} );

test( 'counts up numbered items with either delimiter', () => {
	assert.equal( pressReturn( '1. one|' ), '1. one\n2. |' );
	assert.equal( pressReturn( '9) nine|' ), '9) nine\n10) |' );
	assert.equal( pressReturn( '07. seven|' ), '07. seven\n08. |' );
} );

test( 'renumbers the numbered items below', () => {
	assert.equal(
		pressReturn( '1. one|\n2. two\n   more about two\n\n3. three\n\nAfter' ),
		'1. one\n2. |\n3. two\n   more about two\n\n4. three\n\nAfter'
	);
} );

test( 'stops renumbering at a different list or the parent level', () => {
	assert.equal(
		pressReturn( '1. one\n   1. a|\n   2. b\n2. two\n   1. c' ),
		'1. one\n   1. a\n   2. |\n   3. b\n2. two\n   1. c'
	);
	assert.equal( pressReturn( '1. one|\n2) other' ), '1. one\n2. |\n2) other' );
} );

test( 'keeps repeating the number in lists numbered 1. 1. 1.', () => {
	assert.equal( pressReturn( '1. one\n1. two|' ), '1. one\n1. two\n1. |' );
	assert.equal( pressReturn( '1. one\n1. two|\n1. three' ), '1. one\n1. two\n1. |\n1. three' );
} );

test( 'continues task items unchecked', () => {
	assert.equal( pressReturn( '- [x] done|' ), '- [x] done\n- [ ] |' );
	assert.equal( pressReturn( '1. [ ] todo|' ), '1. [ ] todo\n2. [ ] |' );
} );

test( 'moves text after the caret into the new item', () => {
	assert.equal( pressReturn( '- one| two' ), '- one\n- |two' );
	assert.equal( pressReturn( '1. one|two\n2. three' ), '1. one\n2. |two\n3. three' );
} );

test( 'Return on an empty item clears the marker and leaves a blank line', () => {
	assert.equal( pressReturn( '- one\n- |' ), '- one\n\n|' );
	assert.equal( pressReturn( '1. one\n2. |' ), '1. one\n\n|' );
	assert.equal( pressReturn( '- one\n  - |' ), '- one\n\n|' );
	assert.equal( pressReturn( '- [ ] one\n- [ ] |' ), '- [ ] one\n\n|' );
	assert.equal( pressReturn( '- one\n- |\n- two' ), '- one\n\n|\n- two' );
} );

test( 'pressing Return twice ends the list', () => {
	const once = pressReturn( '- one|' );
	const twice = pressReturn( once );
	assert.equal( twice, '- one\n\n|' );
} );

test( 'leaves Return alone outside list items', () => {
	assert.equal( pressReturn( 'Plain text|' ), null );
	assert.equal( pressReturn( '-not a list|' ), null );
	assert.equal( pressReturn( '1.5 is a number|' ), null );
	assert.equal( pressReturn( '|' ), null );
	assert.equal( pressReturn( '* * *|' ), null );
	assert.equal( pressReturn( '- - -|' ), null );
	assert.equal( pressReturn( '# Heading|' ), null );
} );

test( 'leaves Return alone when the caret is inside the marker', () => {
	assert.equal( pressReturn( '|- one' ), null );
	assert.equal( pressReturn( '1|. one' ), null );
} );

test( 'leaves Return alone inside fenced code', () => {
	assert.equal( pressReturn( '```\n- one|\n```' ), null );
	assert.equal( pressReturn( '~~~~ js\n1. one|' ), null );
	assert.equal( pressReturn( '```\ncode\n```\n- one|' ), '```\ncode\n```\n- one\n- |' );
	assert.equal( pressReturn( '````\n```\n- one|' ), null );
} );

test( 'leaves a selection alone', () => {
	assert.equal( continueList( '- one', 2, 5 ), null );
} );

test( 'works mid-document', () => {
	assert.equal(
		pressReturn( 'Intro\n\n- one|\n\nOutro' ),
		'Intro\n\n- one\n- |\n\nOutro'
	);
} );
