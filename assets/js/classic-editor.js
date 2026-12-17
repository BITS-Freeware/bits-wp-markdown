/**
 * List continuation in the Classic Editor's text box.
 *
 * Loaded only on Classic Editor screens of post types with whole-document
 * Markdown. The Text tab's textarea is the Markdown source; the Visual tab is
 * not a textarea and is left alone.
 */
( function () {
	'use strict';

	function setUp() {
		var lists = window.bristleconeMarkdownListContinuation;
		if ( lists && typeof lists.attach === 'function' ) {
			lists.attach( document.getElementById( 'content' ) );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', setUp );
	} else {
		setUp();
	}
} )();
