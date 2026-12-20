( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useLayoutEffect = wp.element.useLayoutEffect || wp.element.useEffect;
	var useRef = wp.element.useRef;
	var RawHTML = wp.element.RawHTML;
	var registerBlockType = wp.blocks.registerBlockType;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var BlockControls = wp.blockEditor.BlockControls;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var MediaUpload = wp.blockEditor.MediaUpload;
	var MediaUploadCheck = wp.blockEditor.MediaUploadCheck;
	var ToolbarGroup = wp.components.ToolbarGroup;
	var ToolbarButton = wp.components.ToolbarButton;
	var PanelBody = wp.components.PanelBody;
	var PlainText = wp.blockEditor.PlainText;
	var Notice = wp.components.Notice;
	var __ = wp.i18n.__;
	var apiFetch = wp.apiFetch;

	function renderMath( root ) {
		if ( ! root || ! window.katex ) {
			return;
		}
		root.querySelectorAll( '.bristlecone-markdown-math, .bits-markdown-math' ).forEach( function ( node ) {
			if ( node.getAttribute( 'data-rendered' ) === '1' ) {
				return;
			}
			try {
				window.katex.render( node.textContent, node, {
					displayMode: node.getAttribute( 'data-display' ) === 'true',
					throwOnError: false,
				} );
				node.setAttribute( 'data-rendered', '1' );
			} catch ( e ) {
				// Leave the TeX source visible.
			}
		} );
	}

	/**
	 * Hand an initial "/" to the block editor's slash inserter.
	 *
	 * The Markdown source is a plain textarea, which has no autocompleters. When
	 * the block is empty and "/" is the first thing typed, swap the block for an
	 * empty paragraph and type the "/" there, so the editor opens the same block
	 * search that a paragraph shows. Returns false when that is not possible, in
	 * which case the "/" stays in the Markdown source.
	 *
	 * @param {string} clientId Markdown block client ID.
	 * @return {boolean} Whether the slash inserter took over.
	 */
	function openSlashInserter( clientId ) {
		if ( ! clientId || ! wp.data || ! wp.blocks || typeof wp.blocks.createBlock !== 'function' ) {
			return false;
		}
		if ( typeof wp.blocks.getBlockType === 'function' && ! wp.blocks.getBlockType( 'core/paragraph' ) ) {
			return false;
		}
		var editor = wp.data.dispatch( 'core/block-editor' );
		var store = wp.data.select( 'core/block-editor' );
		if ( ! editor || ! store || typeof editor.replaceBlock !== 'function' || typeof editor.updateBlockAttributes !== 'function' ) {
			return false;
		}
		if ( typeof store.canInsertBlockType === 'function' ) {
			var rootClientId = typeof store.getBlockRootClientId === 'function' ? store.getBlockRootClientId( clientId ) : undefined;
			if ( ! store.canInsertBlockType( 'core/paragraph', rootClientId ) ) {
				return false;
			}
		}
		ensureParagraphSlashInserter();
		var paragraph = wp.blocks.createBlock( 'core/paragraph' );
		editor.replaceBlock( clientId, paragraph );
		// The editor only opens the slash inserter for text that changes after the
		// paragraph mounts, so add the "/" on the next frame.
		var schedule = window.requestAnimationFrame || function ( fn ) {
			return window.setTimeout( fn, 16 );
		};
		schedule( function () {
			editor.updateBlockAttributes( paragraph.clientId, { content: '/' } );
			if ( typeof editor.selectionChange === 'function' ) {
				editor.selectionChange( paragraph.clientId, 'content', 1, 1 );
			}
		} );
		return true;
	}

	/**
	 * Keep the slash inserter on paragraphs when Markdown is the default block.
	 *
	 * The block editor offers "/" block search only in the default block and in
	 * blocks that opt in, so making Markdown the default would otherwise take it
	 * away from paragraphs.
	 */
	function ensureParagraphSlashInserter() {
		if ( ! wp.data || typeof wp.data.select !== 'function' || typeof wp.data.dispatch !== 'function' ) {
			return;
		}
		var blocks = wp.data.select( 'core/blocks' );
		var blocksEditor = wp.data.dispatch( 'core/blocks' );
		if ( ! blocks || ! blocksEditor || typeof blocks.getBlockType !== 'function' || typeof blocksEditor.addBlockTypes !== 'function' ) {
			return;
		}
		var paragraph = blocks.getBlockType( 'core/paragraph' );
		if ( ! paragraph || ( paragraph.supports && paragraph.supports.__experimentalSlashInserter ) ) {
			return;
		}
		blocksEditor.addBlockTypes(
			Object.assign( {}, paragraph, {
				supports: Object.assign( {}, paragraph.supports, { __experimentalSlashInserter: true } ),
			} )
		);
	}

	/**
	 * Keep the next block change out of the undo history.
	 *
	 * Uses the block editor's unstable API where it exists (WordPress 6.4
	 * through the current release); without it the change is an ordinary edit.
	 */
	function markNextChangeAsNotPersistent() {
		var editor = wp.data && wp.data.dispatch( 'core/block-editor' );
		if ( editor && typeof editor.__unstableMarkNextChangeAsNotPersistent === 'function' ) {
			editor.__unstableMarkNextChangeAsNotPersistent();
		}
	}

	function markdownEdit( props, options ) {
		options = options || {};
		var sourceKey = options.sourceKey || 'markdown';
		var persistHtml = options.persistHtml !== false;
		var compatibility = !! options.compatibility;
		var markdown = props.attributes[ sourceKey ] || '';
		var html = persistHtml ? props.attributes.html || '' : '';
		var previewState = useState( html );
		var preview = previewState[ 0 ];
		var setPreview = previewState[ 1 ];
		var tabState = useState( 'markdown' );
		var tab = tabState[ 0 ];
		var setTab = tabState[ 1 ];
		var errorState = useState( '' );
		var error = errorState[ 0 ];
		var setError = errorState[ 1 ];
		var timer = useRef( null );
		var helpers = window.bristleconeMarkdownEditorHelpers;
		var previewGate = useRef( null );
		if ( ! previewGate.current ) {
			previewGate.current = helpers.latestGate();
		}
		// The source as the block was loaded. A preview of it only refreshes the
		// cached HTML, which must not add an undo step or a change to save.
		var loadedSource = useRef( markdown );
		var previewRef = useRef( null );
		var sourceRef = useRef( null );
		var pendingSelection = useRef( null );
		var postId = 0;
		var isSelected = !! props.isSelected;
		var isEmpty = ! markdown || markdown.trim() === '';
		var showingPlaceholder = ! isSelected && isEmpty;
		var showingPreview = ! showingPlaceholder && ( ! isSelected || tab === 'preview' );
		var showingSource = isSelected && tab === 'markdown';

		try {
			postId = wp.data.select( 'core/editor' ).getCurrentPostId() || 0;
		} catch ( e ) {
			postId = 0;
		}

		var blockProps = useBlockProps( {
			className: [
				'bristlecone-markdown-editor',
				showingPlaceholder ? 'is-placeholder' : '',
				showingSource ? 'is-source' : '',
				showingPreview ? 'is-preview' : '',
			]
				.filter( Boolean )
				.join( ' ' ),
		} );

		function setSource( value ) {
			if ( ! compatibility && ! markdown && value === '/' && openSlashInserter( props.clientId ) ) {
				return;
			}
			var next = {};
			next[ sourceKey ] = value;
			props.setAttributes( next );
		}

		/**
		 * Continue a list on Return, or end it on an empty item.
		 *
		 * Shift+Return, IME composition, and Return with a modifier keep the
		 * textarea's plain newline (see isPlainReturn).
		 *
		 * @param {KeyboardEvent} event Key event from the source field.
		 */
		function handleSourceKeyDown( event ) {
			var lists = window.bristleconeMarkdownListContinuation;
			if ( ! lists || typeof lists.continueList !== 'function' || ! lists.isPlainReturn( event ) ) {
				return;
			}
			var node = event.target;
			if ( ! node || typeof node.value !== 'string' ) {
				return;
			}
			var edit = lists.continueList( node.value, node.selectionStart, node.selectionEnd );
			if ( ! edit ) {
				return;
			}
			event.preventDefault();
			pendingSelection.current = [ edit.selectionStart, edit.selectionEnd ];
			setSource( edit.value );
		}

		// Put the caret back after a list edit replaces the source text.
		useLayoutEffect(
			function () {
				var selection = pendingSelection.current;
				var node = sourceRef.current;
				if ( ! selection || ! node || typeof node.setSelectionRange !== 'function' ) {
					return;
				}
				pendingSelection.current = null;
				node.setSelectionRange( selection[ 0 ], selection[ 1 ] );
			},
			[ markdown ]
		);

		function fetchPreview( source ) {
			var token = previewGate.current.next();
			apiFetch( {
				path: '/bristlecone-markdown/v1/preview',
				method: 'POST',
				data: {
					markdown: source,
					post_id: postId,
				},
			} )
				.then( function ( response ) {
					if ( ! previewGate.current.isLatest( token ) ) {
						return;
					}
					var nextHtml = response.html || '';
					setPreview( nextHtml );
					setError( '' );
					if ( persistHtml && nextHtml !== ( props.attributes.html || '' ) ) {
						if ( source === loadedSource.current ) {
							markNextChangeAsNotPersistent();
						}
						props.setAttributes( { html: nextHtml } );
					}
				} )
				.catch( function () {
					if ( ! previewGate.current.isLatest( token ) ) {
						return;
					}
					setError(
						__( 'Could not render a preview. The published output still uses the server parser.', 'bristlecone-markdown' )
					);
				} );
		}

		useEffect(
			function () {
				if ( timer.current ) {
					window.clearTimeout( timer.current );
				}
				timer.current = window.setTimeout( function () {
					fetchPreview( markdown );
				}, 400 );
				return function () {
					if ( timer.current ) {
						window.clearTimeout( timer.current );
					}
				};
			},
			[ markdown ]
		);

		useEffect(
			function () {
				if ( showingPreview ) {
					renderMath( previewRef.current );
				}
			},
			[ preview, showingPreview ]
		);

		useEffect(
			function () {
				if ( ! showingSource || ! isEmpty ) {
					return;
				}
				var node = sourceRef.current;
				if ( node && typeof node.focus === 'function' ) {
					node.focus();
				}
			},
			[ showingSource, isEmpty ]
		);

		function insertMedia( media ) {
			if ( ! media || ! media.url ) {
				return;
			}
			var snippet = helpers.imageMarkdown( media.alt || media.title || '', media.url );
			var next = markdown ? markdown.replace( /\s*$/, '\n\n' ) + snippet + '\n' : snippet + '\n';
			setSource( next );
		}

		var surface;
		if ( showingPlaceholder ) {
			surface = el(
				'p',
				{ className: 'bristlecone-markdown-placeholder' },
				__( 'Write your _Markdown_ **here**…', 'bristlecone-markdown' )
			);
		} else if ( showingPreview ) {
			surface = el(
				'div',
				{
					className: 'bristlecone-markdown-preview bristlecone-markdown',
					ref: previewRef,
				},
				preview
					? el( RawHTML, null, preview )
					: el(
							'p',
							{ className: 'bristlecone-markdown-preview-empty' },
							__( 'Nothing to preview yet.', 'bristlecone-markdown' )
					  )
			);
		} else {
			surface = el( PlainText, {
				className: 'bristlecone-markdown-source',
				value: markdown,
				onChange: setSource,
				onKeyDown: handleSourceKeyDown,
				'aria-label': __( 'Markdown', 'bristlecone-markdown' ),
				ref: sourceRef,
			} );
		}

		return el(
			'div',
			blockProps,
			el(
				BlockControls,
				null,
				el(
					ToolbarGroup,
					null,
					el( ToolbarButton, {
						icon: 'editor-code',
						label: __( 'Markdown', 'bristlecone-markdown' ),
						isPressed: tab === 'markdown',
						onClick: function () {
							setTab( 'markdown' );
						},
					} ),
					el( ToolbarButton, {
						icon: 'visibility',
						label: __( 'Preview', 'bristlecone-markdown' ),
						isPressed: tab === 'preview',
						onClick: function () {
							setTab( 'preview' );
						},
					} )
				),
				el(
					MediaUploadCheck,
					null,
					el( MediaUpload, {
						onSelect: insertMedia,
						allowedTypes: [ 'image' ],
						render: function ( obj ) {
							return el( ToolbarButton, {
								icon: 'format-image',
								label: __( 'Insert image', 'bristlecone-markdown' ),
								onClick: obj.open,
							} );
						},
					} )
				)
			),
			el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Bristlecone Markdown', 'bristlecone-markdown' ), initialOpen: true },
					el(
						'p',
						null,
						compatibility
							? __(
									'This is an existing Markdown block. Saving the post stores it as a Bristlecone Markdown block. New blocks should be inserted as Markdown from Bristlecone Markdown.',
									'bristlecone-markdown'
							  )
							: __(
									'Write Markdown in this block. Syntax is aligned with zFolio (CommonMark plus highlight, footnotes, tables, math, metadata, and more). Task lists and Content Blocks are not converted.',
									'bristlecone-markdown'
							  )
					)
				)
			),
			surface,
			error ? el( Notice, { status: 'warning', isDismissible: false }, error ) : null
		);
	}

	function sourceFromAttributes( attrs, preferred ) {
		if ( preferred && typeof attrs[ preferred ] === 'string' ) {
			return attrs[ preferred ];
		}
		var keys = [ 'source', 'content', 'markdown' ];
		var i;
		for ( i = 0; i < keys.length; i++ ) {
			if ( typeof attrs[ keys[ i ] ] === 'string' && attrs[ keys[ i ] ] !== '' ) {
				return attrs[ keys[ i ] ];
			}
		}
		return '';
	}

	function resolveSourceKey( attrs, preferred ) {
		if ( preferred && Object.prototype.hasOwnProperty.call( attrs, preferred ) ) {
			return preferred;
		}
		var keys = [ 'source', 'content', 'markdown' ];
		var i;
		for ( i = 0; i < keys.length; i++ ) {
			if ( typeof attrs[ keys[ i ] ] === 'string' && attrs[ keys[ i ] ] !== '' ) {
				return keys[ i ];
			}
		}
		return preferred || 'source';
	}

	function migrateAliasBlock( props, sourceKey ) {
		if ( ! wp.blocks || ! wp.blocks.createBlock || ! wp.data || ! wp.data.dispatch ) {
			return false;
		}
		var editor = wp.data.dispatch( 'core/block-editor' );
		if ( ! editor || ! editor.replaceBlock ) {
			return false;
		}
		var nextAttrs = {
			markdown: sourceFromAttributes( props.attributes, sourceKey ),
			html: '',
		};
		if ( props.attributes.align ) {
			nextAttrs.align = props.attributes.align;
		}
		if ( props.attributes.anchor ) {
			nextAttrs.anchor = props.attributes.anchor;
		}
		if ( props.attributes.className ) {
			nextAttrs.className = props.attributes.className;
		}
		var next = wp.blocks.createBlock( 'bristlecone/markdown', nextAttrs );
		markNextChangeAsNotPersistent();
		editor.replaceBlock( props.clientId, next );
		return true;
	}

	function migrateJetpackBlock( props ) {
		return migrateAliasBlock( props, 'source' );
	}

	function aliasAttributeSchema( sourceKey ) {
		var keys = sourceKey ? [ sourceKey ] : [ 'source', 'content', 'markdown' ];
		var attributes = {};
		keys.forEach( function ( key ) {
			attributes[ key ] = {
				type: 'string',
				default: '',
			};
		} );
		return attributes;
	}

	function registerAliasBlock( alias ) {
		if ( ! alias || ! alias.name ) {
			return;
		}
		if ( typeof wp.blocks.getBlockType === 'function' && wp.blocks.getBlockType( alias.name ) ) {
			return;
		}
		var preferred = alias.attribute || '';
		registerBlockType( alias.name, {
			apiVersion: 3,
			title: __( 'Markdown', 'bristlecone-markdown' ),
			description: __(
				'Compatibility for an existing Markdown block. Saving this post stores it as a Bristlecone Markdown block.',
				'bristlecone-markdown'
			),
			icon: 'editor-code',
			category: 'text',
			attributes: aliasAttributeSchema( preferred ),
			supports: {
				html: false,
				inserter: false,
				align: [ 'wide', 'full' ],
				anchor: true,
				className: true,
			},
			edit: function ( props ) {
				var sourceKey = resolveSourceKey( props.attributes, preferred );
				var migrated = useRef( false );
				useLayoutEffect( function () {
					if ( migrated.current ) {
						return;
					}
					migrated.current = true;
					migrateAliasBlock( props, sourceKey );
				}, [] );
				return markdownEdit( props, {
					sourceKey: sourceKey,
					persistHtml: false,
					compatibility: true,
				} );
			},
			save: function () {
				return null;
			},
		} );
	}

	registerBlockType( 'bristlecone/markdown', {
		edit: function ( props ) {
			return markdownEdit( props, {
				sourceKey: 'markdown',
				persistHtml: true,
			} );
		},
		save: function ( props ) {
			var blockProps = useBlockProps.save( {
				className: 'bristlecone-markdown',
			} );
			return el( 'div', blockProps, el( RawHTML, null, props.attributes.html || '' ) );
		},
	} );

	var config = window.bristleconeMarkdownBlock || {};
	var adoptJetpack = config.adoptJetpackBlock === true || config.adoptJetpackBlock === 1 || config.adoptJetpackBlock === '1';
	var aliases = Array.isArray( config.aliases ) ? config.aliases.slice() : [];
	if ( adoptJetpack && ! aliases.some( function ( alias ) { return alias && alias.name === 'jetpack/markdown'; } ) ) {
		aliases.unshift( { name: 'jetpack/markdown', attribute: 'source' } );
	}
	aliases.forEach( registerAliasBlock );

	function preferMarkdownAsDefaultBlock() {
		var flags = window.bristleconeMarkdownBlock || {};
		if ( flags.defaultToMarkdown !== true && flags.defaultToMarkdown !== 1 && flags.defaultToMarkdown !== '1' ) {
			return;
		}
		if ( ! wp.blocks || typeof wp.blocks.setDefaultBlockName !== 'function' ) {
			return;
		}

		function enabledTypes() {
			return Array.isArray( flags.enabledPostTypes ) && flags.enabledPostTypes.length
				? flags.enabledPostTypes
				: [ 'post', 'page' ];
		}

		function storeExists( name ) {
			try {
				return !!( wp.data && typeof wp.data.select === 'function' && wp.data.select( name ) );
			} catch ( e ) {
				return false;
			}
		}

		function currentPostType() {
			try {
				var editor = wp.data.select( 'core/editor' );
				return editor && typeof editor.getCurrentPostType === 'function'
					? editor.getCurrentPostType() || ''
					: '';
			} catch ( e ) {
				return '';
			}
		}

		function applyForPostType( postType ) {
			if ( ! postType || enabledTypes().indexOf( postType ) === -1 ) {
				return;
			}
			wp.blocks.setDefaultBlockName( 'bristlecone/markdown' );
			ensureParagraphSlashInserter();
		}

		function attempt() {
			var postType = currentPostType();
			if ( postType ) {
				applyForPostType( postType );
				return true;
			}
			if ( storeExists( 'core/edit-widgets' ) || storeExists( 'core/edit-site' ) ) {
				return true;
			}
			return false;
		}

		function watch() {
			if ( attempt() ) {
				return;
			}
			if ( ! wp.data || typeof wp.data.subscribe !== 'function' ) {
				return;
			}
			var unsub = wp.data.subscribe( function () {
				if ( attempt() ) {
					unsub();
				}
			} );
		}

		if ( attempt() ) {
			return;
		}

		if ( typeof wp.domReady === 'function' ) {
			wp.domReady( watch );
			return;
		}

		watch();
	}

	preferMarkdownAsDefaultBlock();
} )( window.wp );
