/**
 * Small, pure helpers for the Markdown block editor.
 *
 * imageMarkdown() writes the Markdown for an image picked from the Media
 * Library, escaping alt text and URLs so that brackets, parentheses, and spaces
 * cannot end the image early. latestGate() tells a preview response whether it
 * answers the newest request, so a slow, older response never overwrites a
 * newer preview.
 *
 * Plain JavaScript with no dependencies. In the browser it is exposed as
 * window.bristleconeMarkdownEditorHelpers; under Node it is a CommonJS module
 * so the tests can load it.
 */
( function ( root, factory ) {
	'use strict';

	var api = factory();
	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	} else {
		root.bristleconeMarkdownEditorHelpers = api;
	}
} )( typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	/**
	 * Escape text for an image's alt text (link text) in Markdown.
	 *
	 * @param {string} text Alt text.
	 * @return {string} Text that stays inside the brackets.
	 */
	function escapeLinkText( text ) {
		return String( text || '' )
			.replace( /[\r\n]+/g, ' ' )
			.replace( /([\\\[\]])/g, '\\$1' );
	}

	/**
	 * Write a URL as a Markdown link destination.
	 *
	 * Spaces, parentheses, and angle brackets are percent-encoded, which every
	 * Markdown parser and browser reads the same way.
	 *
	 * @param {string} url Media URL.
	 * @return {string} Destination safe inside "( )".
	 */
	function escapeDestination( url ) {
		return String( url || '' )
			.replace( /[\r\n]+/g, '' )
			.replace( /[ ()<>\\]/g, function ( ch ) {
				return '%' + ch.charCodeAt( 0 ).toString( 16 ).toUpperCase();
			} );
	}

	/**
	 * @param {string} alt Alt text.
	 * @param {string} url Image URL.
	 * @return {string} Markdown image.
	 */
	function imageMarkdown( alt, url ) {
		return '![' + escapeLinkText( alt ) + '](' + escapeDestination( url ) + ')';
	}

	/**
	 * @return {{next: function(): number, isLatest: function(number): boolean}} Request gate.
	 */
	function latestGate() {
		var latest = 0;
		return {
			next: function () {
				latest += 1;
				return latest;
			},
			isLatest: function ( token ) {
				return token === latest;
			},
		};
	}

	return {
		escapeLinkText: escapeLinkText,
		escapeDestination: escapeDestination,
		imageMarkdown: imageMarkdown,
		latestGate: latestGate,
	};
} );
