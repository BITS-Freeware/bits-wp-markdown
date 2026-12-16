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

const { diffRange, isPlainReturn, attach } = require( '../../assets/js/list-continuation.js' );

test( 'diffRange finds the smallest replaced range', () => {
	assert.deepEqual( diffRange( '- a', '- a\n- ' ), { start: 3, end: 3, text: '\n- ' } );
	assert.deepEqual( diffRange( '- a\n- ', '- a\n\n' ), { start: 4, end: 6, text: '\n' } );
	assert.deepEqual( diffRange( '1. a\n2. b', '1. a\n2. \n3. b' ), { start: 8, end: 8, text: '\n3. ' } );
	assert.deepEqual( diffRange( 'same', 'same' ), { start: 4, end: 4, text: '' } );
} );

test( 'isPlainReturn accepts only an unmodified Return outside composition', () => {
	assert.equal( isPlainReturn( { key: 'Enter' } ), true );
	assert.equal( isPlainReturn( { key: 'Enter', nativeEvent: { isComposing: false } } ), true );
	assert.equal( isPlainReturn( { key: 'a' } ), false );
	assert.equal( isPlainReturn( { key: 'Enter', shiftKey: true } ), false );
	assert.equal( isPlainReturn( { key: 'Enter', altKey: true } ), false );
	assert.equal( isPlainReturn( { key: 'Enter', ctrlKey: true } ), false );
	assert.equal( isPlainReturn( { key: 'Enter', metaKey: true } ), false );
	assert.equal( isPlainReturn( { key: 'Enter', isComposing: true } ), false );
	assert.equal( isPlainReturn( { key: 'Enter', nativeEvent: { isComposing: true } } ), false );
	assert.equal( isPlainReturn( { key: 'Enter', keyCode: 229 } ), false );
} );

/**
 * A stand-in for a textarea, enough for attach().
 *
 * @param {string}   value       Initial text.
 * @param {?Function} execCommand Document editing command, or null for none.
 */
function fakeTextarea( value, execCommand ) {
	const attributes = {};
	const field = {
		value,
		selectionStart: value.length,
		selectionEnd: value.length,
		inputEvents: 0,
		handler: null,
		ownerDocument: execCommand ? { execCommand: ( ...args ) => execCommand( field, ...args ) } : {},
		focus() {},
		setSelectionRange( start, end ) {
			field.selectionStart = start;
			field.selectionEnd = end;
		},
		getAttribute: ( name ) => ( name in attributes ? attributes[ name ] : null ),
		setAttribute: ( name, val ) => {
			attributes[ name ] = String( val );
		},
		addEventListener( type, handler ) {
			assert.equal( type, 'keydown' );
			field.handler = handler;
		},
		dispatchEvent( event ) {
			if ( event.type === 'input' ) {
				field.inputEvents++;
			}
			return true;
		},
		press( init ) {
			let prevented = false;
			field.handler( Object.assign( { key: 'Enter', defaultPrevented: false, preventDefault: () => ( prevented = true ) }, init ) );
			return prevented;
		},
	};
	return field;
}

test( 'attach continues lists in a plain textarea through the editing command', () => {
	const commands = [];
	const field = fakeTextarea( '1. one', ( target, command, ui, text ) => {
		commands.push( command );
		target.value = target.value.slice( 0, target.selectionStart ) + ( text || '' ) + target.value.slice( target.selectionEnd );
		return true;
	} );
	assert.equal( attach( field ), true );
	assert.equal( attach( field ), false, 'a second attach is ignored' );

	assert.equal( field.press(), true );
	assert.equal( field.value, '1. one\n2. ' );
	assert.equal( field.selectionStart, field.value.length );

	assert.equal( field.press(), true );
	assert.equal( field.value, '1. one\n\n' );
	assert.equal( field.selectionStart, field.value.length );
	assert.deepEqual( commands, [ 'insertText', 'insertText' ] );
	assert.equal( field.inputEvents, 0 );
} );

test( 'attach falls back to setting the text when there is no editing command', () => {
	const field = fakeTextarea( '- one', null );
	attach( field );
	assert.equal( field.press(), true );
	assert.equal( field.value, '- one\n- ' );
	assert.equal( field.selectionStart, field.value.length );
	assert.equal( field.inputEvents, 1 );
} );

test( 'attach leaves other keys and plain text alone', () => {
	const field = fakeTextarea( 'Plain', null );
	attach( field );
	assert.equal( field.press(), false );
	assert.equal( field.press( { shiftKey: true } ), false );
	field.value = '- one';
	field.selectionStart = field.selectionEnd = 5;
	assert.equal( field.press( { shiftKey: true } ), false );
	assert.equal( field.press( { defaultPrevented: true } ), false );
	assert.equal( field.value, '- one' );
} );

test( 'attach ignores a missing field', () => {
	assert.equal( attach( null ), false );
} );
