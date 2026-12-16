/**
 * List continuation for the Markdown source field.
 *
 * Pressing Return inside a list item starts the next item: bullets repeat their
 * marker, numbered items count up (and the numbered items below are renumbered),
 * and task items start unchecked. Pressing Return on an item that has no text
 * removes its marker and leaves a blank line, which ends the list.
 *
 * Plain JavaScript with no dependencies. In the browser it is exposed as
 * window.bristleconeMarkdownListContinuation; under Node it is a CommonJS module
 * so the tests can load it.
 */
( function ( root, factory ) {
	'use strict';

	var api = factory();
	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	} else {
		root.bristleconeMarkdownListContinuation = api;
	}
} )( typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	// Indent, then a bullet (* + -) or a number (1-9 digits) with "." or ")",
	// then at least one space, then an optional task box.
	var ITEM = /^([ \t]*)(?:([*+-])|(\d{1,9})([.)]))([ \t]+)(\[[ xX]\][ \t]+)?/;
	var THEMATIC_BREAK = /^[ \t]{0,3}([*_-])(?:[ \t]*\1){2,}[ \t]*$/;
	var FENCE = /^[ \t]{0,3}(`{3,}|~{3,})(.*)$/;

	/**
	 * Width of leading whitespace, with a tab counting to the next multiple of 4.
	 *
	 * @param {string} whitespace Leading spaces and tabs.
	 * @return {number} Column width.
	 */
	function indentWidth( whitespace ) {
		var width = 0;
		var i;
		for ( i = 0; i < whitespace.length; i++ ) {
			width = whitespace.charAt( i ) === '\t' ? width + 4 - ( width % 4 ) : width + 1;
		}
		return width;
	}

	/**
	 * Parse a line as a list item.
	 *
	 * @param {string} line One line, without its newline.
	 * @return {?Object} The item's parts, or null when the line is not an item.
	 */
	function parseItem( line ) {
		if ( THEMATIC_BREAK.test( line ) ) {
			return null;
		}
		var match = ITEM.exec( line );
		if ( ! match ) {
			return null;
		}
		return {
			indent: match[ 1 ],
			width: indentWidth( match[ 1 ] ),
			bullet: match[ 2 ] || '',
			number: match[ 3 ] || '',
			delimiter: match[ 4 ] || '',
			spacing: match[ 5 ],
			task: !! match[ 6 ],
			prefixLength: match[ 0 ].length,
			text: line.slice( match[ 0 ].length ),
		};
	}

	/**
	 * Whether the line at the given index sits inside a fenced code block.
	 *
	 * @param {string[]} lines All lines of the source.
	 * @param {number}   index Line to test.
	 * @return {boolean} True inside a fence.
	 */
	function insideFence( lines, index ) {
		var open = null;
		var i;
		for ( i = 0; i < index; i++ ) {
			var fence = FENCE.exec( lines[ i ] );
			if ( ! fence ) {
				continue;
			}
			if ( ! open ) {
				// A backtick fence's info string may not contain a backtick.
				if ( fence[ 1 ].charAt( 0 ) === '`' && fence[ 2 ].indexOf( '`' ) !== -1 ) {
					continue;
				}
				open = fence[ 1 ];
			} else if (
				fence[ 1 ].charAt( 0 ) === open.charAt( 0 ) &&
				fence[ 1 ].length >= open.length &&
				fence[ 2 ].trim() === ''
			) {
				open = null;
			}
		}
		return open !== null;
	}

	/**
	 * Format a number to the width of the original when it was zero-padded.
	 *
	 * @param {number} value    The number.
	 * @param {string} original The number as typed, such as "07".
	 * @return {string} The formatted number.
	 */
	function formatNumber( value, original ) {
		var text = String( value );
		if ( original.length > 1 && original.charAt( 0 ) === '0' ) {
			while ( text.length < original.length ) {
				text = '0' + text;
			}
		}
		return text;
	}

	/**
	 * Whether a line is a numbered sibling of the given item.
	 *
	 * @param {?Object} candidate Parsed line.
	 * @param {Object}  item      The item.
	 * @return {boolean} True for a numbered item at the same indent and delimiter.
	 */
	function isNumberedSibling( candidate, item ) {
		return !! candidate && candidate.number !== '' && candidate.width === item.width && candidate.delimiter === item.delimiter;
	}

	/**
	 * Number of the closest numbered sibling above the given line, if any.
	 *
	 * @param {string[]} lines All lines.
	 * @param {number}   index The item's line.
	 * @param {Object}   item  The item.
	 * @return {?number} The sibling's number, or null.
	 */
	function previousSiblingNumber( lines, index, item ) {
		var i;
		for ( i = index - 1; i >= 0; i-- ) {
			if ( lines[ i ].trim() === '' ) {
				continue;
			}
			var candidate = parseItem( lines[ i ] );
			if ( isNumberedSibling( candidate, item ) ) {
				return parseInt( candidate.number, 10 );
			}
			var width = indentWidth( /^[ \t]*/.exec( lines[ i ] )[ 0 ] );
			if ( width > item.width ) {
				continue;
			}
			return null;
		}
		return null;
	}

	/**
	 * Renumber the numbered siblings that follow a line, in place.
	 *
	 * Stops at the first line that is neither a sibling, a blank line, nor
	 * content indented under the list.
	 *
	 * @param {string[]} lines  All lines; changed in place.
	 * @param {number}   start  First line to look at.
	 * @param {Object}   item   The item whose siblings to renumber.
	 * @param {number}   number Number for the first sibling found.
	 */
	function renumberFollowing( lines, start, item, number ) {
		var i;
		for ( i = start; i < lines.length; i++ ) {
			if ( lines[ i ].trim() === '' ) {
				continue;
			}
			var candidate = parseItem( lines[ i ] );
			if ( isNumberedSibling( candidate, item ) ) {
				lines[ i ] =
					candidate.indent +
					formatNumber( number, candidate.number ) +
					lines[ i ].slice( candidate.indent.length + candidate.number.length );
				number++;
				continue;
			}
			var width = indentWidth( /^[ \t]*/.exec( lines[ i ] )[ 0 ] );
			if ( width > item.width ) {
				continue;
			}
			return;
		}
	}

	/**
	 * Work out what Return does at the caret.
	 *
	 * @param {string} value          The source text.
	 * @param {number} selectionStart Caret start.
	 * @param {number} selectionEnd   Caret end.
	 * @return {?{value: string, selectionStart: number, selectionEnd: number}}
	 *         The new text and caret, or null to let Return insert a plain newline.
	 */
	function continueList( value, selectionStart, selectionEnd ) {
		if ( typeof value !== 'string' || selectionStart !== selectionEnd || selectionStart < 0 || selectionStart > value.length ) {
			return null;
		}
		var caret = selectionStart;
		var lineStart = value.lastIndexOf( '\n', caret - 1 ) + 1;
		var lineEnd = value.indexOf( '\n', caret );
		if ( lineEnd === -1 ) {
			lineEnd = value.length;
		}
		var line = value.slice( lineStart, lineEnd );
		var item = parseItem( line );
		if ( ! item || caret - lineStart < item.prefixLength ) {
			return null;
		}

		var lines = value.split( '\n' );
		var index = value.slice( 0, lineStart ).split( '\n' ).length - 1;
		if ( insideFence( lines, index ) ) {
			return null;
		}

		// Return on an empty item: drop the marker and leave a blank line.
		if ( item.text.trim() === '' ) {
			var cleared = value.slice( 0, lineStart ) + '\n' + value.slice( lineEnd );
			return {
				value: cleared,
				selectionStart: lineStart + 1,
				selectionEnd: lineStart + 1,
			};
		}

		var marker;
		var nextNumber = null;
		if ( item.number !== '' ) {
			var current = parseInt( item.number, 10 );
			// Lists numbered "1. 1. 1." keep repeating the same number.
			nextNumber = previousSiblingNumber( lines, index, item ) === current ? current : current + 1;
			marker = formatNumber( nextNumber, item.number ) + item.delimiter;
		} else {
			marker = item.bullet;
		}

		var head = line.slice( 0, caret - lineStart );
		var tail = line.slice( caret - lineStart ).replace( /^[ \t]+/, '' );
		var prefix = item.indent + marker + item.spacing + ( item.task ? '[ ] ' : '' );

		lines.splice( index, 1, head, prefix + tail );
		if ( nextNumber !== null && nextNumber !== parseInt( item.number, 10 ) ) {
			renumberFollowing( lines, index + 2, item, nextNumber + 1 );
		}

		var position = lineStart + head.length + 1 + prefix.length;
		return {
			value: lines.join( '\n' ),
			selectionStart: position,
			selectionEnd: position,
		};
	}

	return {
		continueList: continueList,
	};
} );
