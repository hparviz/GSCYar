/* Search Console Yar admin: done buttons, copy buttons, key confirmation. */
( function () {
	'use strict';
	var L = window.scyarL10n || {};

	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '.scyar-done' ) : null;
		if ( b ) {
			e.preventDefault();
			var undo = b.getAttribute( 'data-state' ) === '1';
			var body = new URLSearchParams();
			body.append( 'action', 'scyar_done' );
			body.append( 'nonce', L.nonce );
			body.append( 'key', b.getAttribute( 'data-key' ) );
			body.append( 'path', b.getAttribute( 'data-path' ) );
			body.append( 'post', b.getAttribute( 'data-post' ) );
			if ( undo ) {
				body.append( 'undo', '1' );
			}
			b.disabled = true;
			fetch( L.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( j ) {
					b.disabled = false;
					if ( ! j || ! j.success ) {
						window.alert( L.error );
						return;
					}
					var li = b.closest( '.scyar-task' );
					b.setAttribute( 'data-state', undo ? '0' : '1' );
					b.textContent = undo ? L.done : L.undo;
					if ( li ) {
						li.classList.toggle( 'is-done', ! undo );
					}
					b.title = undo ? '' : L.marked;
				} )
				.catch( function () {
					b.disabled = false;
					window.alert( L.error );
				} );
			return;
		}
		var c = e.target.closest ? e.target.closest( '.scyar-copy' ) : null;
		if ( c ) {
			e.preventDefault();
			var src = c.previousElementSibling;
			while ( src && ! src.classList.contains( 'scyar-copy-src' ) ) {
				src = src.previousElementSibling;
			}
			if ( src && navigator.clipboard ) {
				navigator.clipboard.writeText( src.textContent ).then( function () {
					var t = c.textContent;
					c.textContent = L.copied;
					setTimeout( function () { c.textContent = t; }, 1500 );
				} );
			}
			return;
		}
		var k = e.target.closest ? e.target.closest( '.scyar-confirm' ) : null;
		if ( k && ! window.confirm( k.getAttribute( 'data-confirm' ) || L.confirm ) ) {
			e.preventDefault();
		}
	} );

	// Brings the full panel into view in the block editor: turns the panel on if it was hidden in
	// Preferences, opens and enlarges the meta box area at the bottom when it is closed or small,
	// expands the box, scrolls to it and flashes it. Also used by the sidebar button.
	function panelShown() {
		var box = document.getElementById( 'scyar-panel' );
		if ( ! box || ! box.offsetParent || box.classList.contains( 'closed' ) ) {
			return false;
		}
		var pane = box.closest( '.edit-post-meta-boxes-main' );
		return ! pane || pane.offsetHeight > 80;
	}

	// Block editor: shrinks the meta box area down to its handle, like dragging it down.
	// Classic editor and older WordPress: collapses the box.
	function hidePanel() {
		var box = document.getElementById( 'scyar-panel' );
		if ( ! box ) {
			return;
		}
		var pane = box.closest( '.edit-post-meta-boxes-main' );
		var data = window.wp && window.wp.data;
		if ( pane && pane.classList.contains( 'is-resizable' ) ) {
			var handle = pane.querySelector( '.edit-post-meta-boxes-main__presenter, [role="separator"]' );
			var h = handle ? Math.max( 24, handle.offsetHeight ) : 40;
			pane.style.height = h + 'px';
			try {
				data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'metaBoxesMainOpenHeight', h );
			} catch ( err ) {}
		} else if ( pane && data ) {
			try {
				data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'metaBoxesMainIsOpen', false );
			} catch ( err ) {}
		} else if ( ! box.classList.contains( 'closed' ) ) {
			var t = box.querySelector( '.handlediv' );
			if ( t ) {
				t.click();
			}
		}
		var canvas = document.querySelector( '.interface-interface-skeleton__content' );
		if ( canvas ) {
			canvas.scrollTo( { top: 0, behavior: 'smooth' } );
		}
	}

	function togglePanel() {
		if ( panelShown() ) {
			hidePanel();
			return false;
		}
		goToPanel();
		return true;
	}

	function goToPanel() {
		var data = window.wp && window.wp.data;
		if ( data ) {
			try {
				var ed = data.select( 'core/editor' );
				if ( ed && ed.isEditorPanelEnabled && ! ed.isEditorPanelEnabled( 'meta-box-scyar-panel' ) ) {
					data.dispatch( 'core/editor' ).toggleEditorPanelEnabled( 'meta-box-scyar-panel' );
				}
			} catch ( err ) {}
			try {
				var prefs = data.dispatch( 'core/preferences' );
				prefs.set( 'core/edit-post', 'metaBoxesMainIsOpen', true );
			} catch ( err ) {}
		}
		var tries = 0;
		var timer = setInterval( function () {
			var box = document.getElementById( 'scyar-panel' );
			if ( ++tries > 30 ) {
				clearInterval( timer );
				return;
			}
			if ( ! box || ! box.offsetParent ) {
				return;
			}
			clearInterval( timer );
			var pane = box.closest( '.edit-post-meta-boxes-main' );
			if ( pane && pane.classList.contains( 'is-resizable' ) && pane.offsetHeight < 320 ) {
				var h = Math.round( window.innerHeight * 0.6 );
				pane.style.height = h + 'px';
				try {
					data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'metaBoxesMainOpenHeight', h );
				} catch ( err ) {}
			}
			if ( box.classList.contains( 'closed' ) ) {
				var t = box.querySelector( '.handlediv' );
				if ( t ) {
					t.click();
				}
			}
			setTimeout( function () {
				box.scrollIntoView( { behavior: 'smooth', block: 'start' } );
				box.classList.add( 'scyar-flash' );
				setTimeout( function () {
					box.classList.remove( 'scyar-flash' );
				}, 1600 );
			}, 150 );
		}, 300 );
	}
	window.scyarGoToPanel = goToPanel;
	window.scyarTogglePanel = togglePanel;
	window.scyarPanelShown = panelShown;

	// "N open tasks" in the post list links to the editor with #scyar-panel. The block editor draws
	// meta boxes late, so goToPanel() waits for the panel.
	if ( window.location.hash === '#scyar-panel' ) {
		setTimeout( goToPanel, 800 );
	}

	// ---- Cannibalization check before publishing ------------------------------------------------
	function checkKeyword( box ) {
		var input = box.querySelector( '.scyar-kw' );
		var out = box.querySelector( '.scyar-kw-out' );
		var kw = input ? input.value.trim() : '';
		if ( ! kw ) {
			return;
		}
		var body = new URLSearchParams();
		body.append( 'action', 'scyar_kw' );
		body.append( 'nonce', L.nonce );
		body.append( 'kw', kw );
		body.append( 'post', box.getAttribute( 'data-post' ) || '0' );
		out.textContent = '…';
		fetch( L.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) {
				out.textContent = '';
				if ( ! j || ! j.success ) {
					out.textContent = L.error;
					return;
				}
				if ( ! j.data.length ) {
					var ok = document.createElement( 'p' );
					ok.className = 'scyar-ok';
					ok.textContent = '✓ ' + L.noKw;
					out.appendChild( ok );
					return;
				}
				var head = document.createElement( 'p' );
				head.className = 'scyar-no';
				head.textContent = '⚠ ' + L.kwHead;
				out.appendChild( head );
				var ul = document.createElement( 'ul' );
				j.data.forEach( function ( o ) {
					var li = document.createElement( 'li' );
					var a = document.createElement( 'a' );
					a.href = o.url;
					a.target = '_blank';
					a.rel = 'noopener';
					a.textContent = o.title;
					var rest = L.kwRow.replace( '%1$s', '\u0001' ).replace( '%2$s', o.query ).replace( '%3$s', o.im ).replace( '%4$s', o.cl ).replace( '%5$s', o.pos );
					var parts = rest.split( '\u0001' );
					li.appendChild( document.createTextNode( parts[ 0 ] ) );
					li.appendChild( a );
					li.appendChild( document.createTextNode( parts[ 1 ] || '' ) );
					ul.appendChild( li );
				} );
				out.appendChild( ul );
			} )
			.catch( function () { out.textContent = L.error; } );
	}
	document.addEventListener( 'click', function ( e ) {
		var go = e.target.closest ? e.target.closest( '.scyar-kw-go' ) : null;
		if ( go ) {
			e.preventDefault();
			checkKeyword( go.closest( '.scyar-kwcheck' ) );
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Enter' && e.target.classList && e.target.classList.contains( 'scyar-kw' ) ) {
			e.preventDefault();
			checkKeyword( e.target.closest( '.scyar-kwcheck' ) );
		}
	} );
	setTimeout( function () {
		document.querySelectorAll( '.scyar-kwcheck' ).forEach( function ( box ) {
			var input = box.querySelector( '.scyar-kw' );
			if ( input && input.value.trim() ) {
				checkKeyword( box );
			}
		} );
	}, 1500 );

	// ---- Insert an internal link in the text ----------------------------------------------------
	// Persian spelling variants count as the same text: ي/ی, ك/ک, and a space or a ZWNJ.
	function anchorRegex( anchor ) {
		var esc = anchor.trim().replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
		esc = esc.replace( /[يی]/g, '[يی]' ).replace( /[كک]/g, '[كک]' ).replace( /[\s\u200c]+/g, '[\\s\\u200c]+' );
		return new RegExp( esc, 'i' );
	}
	function escAttr( s ) {
		return String( s ).replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
	}
	// Wraps the first match outside tags and outside existing links. Returns the new HTML or null.
	function linkInHtml( html, rx, href ) {
		var parts = String( html ).split( /(<[^>]+>)/ );
		var inLink = 0;
		for ( var i = 0; i < parts.length; i++ ) {
			var p = parts[ i ];
			if ( p.charAt( 0 ) === '<' ) {
				if ( /^<a[\s>]/i.test( p ) ) {
					inLink++;
				} else if ( /^<\/a>/i.test( p ) ) {
					inLink = Math.max( 0, inLink - 1 );
				}
				continue;
			}
			if ( inLink || ! p ) {
				continue;
			}
			var m = rx.exec( p );
			if ( m ) {
				parts[ i ] = p.slice( 0, m.index ) + '<a href="' + escAttr( href ) + '">' + m[ 0 ] + '</a>' + p.slice( m.index + m[ 0 ].length );
				return parts.join( '' );
			}
		}
		return null;
	}
	function insertInBlocks( rx, href ) {
		var sel = wp.data.select( 'core/block-editor' );
		var dis = wp.data.dispatch( 'core/block-editor' );
		var done = false;
		var walk = function ( blocks ) {
			for ( var i = 0; i < blocks.length && ! done; i++ ) {
				var b = blocks[ i ];
				if ( /^core\/(paragraph|list-item|quote|heading|freeform)$/.test( b.name ) && b.attributes && b.attributes.content ) {
					var html = linkInHtml( String( b.attributes.content ), rx, href );
					if ( html !== null ) {
						dis.updateBlockAttributes( b.clientId, { content: html } );
						done = true;
						return;
					}
				}
				if ( b.innerBlocks && b.innerBlocks.length ) {
					walk( b.innerBlocks );
				}
			}
		};
		walk( sel.getBlocks() );
		return done;
	}
	function insertClassic( rx, href ) {
		var ed = window.tinymce && window.tinymce.get( 'content' );
		if ( ed && ! ed.isHidden() ) {
			var html = linkInHtml( ed.getContent(), rx, href );
			if ( html !== null ) {
				ed.setContent( html );
				ed.setDirty( true );
				return true;
			}
			return false;
		}
		var ta = document.getElementById( 'content' );
		if ( ta ) {
			var h = linkInHtml( ta.value, rx, href );
			if ( h !== null ) {
				ta.value = h;
				return true;
			}
		}
		return false;
	}
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '.scyar-insert-link' ) : null;
		if ( ! b ) {
			return;
		}
		e.preventDefault();
		var rx = anchorRegex( b.getAttribute( 'data-anchor' ) || '' );
		var href = b.getAttribute( 'data-href' ) || '';
		var ok = window.wp && wp.data && wp.data.select( 'core/block-editor' ) && wp.data.select( 'core/block-editor' ).getBlocks().length ? insertInBlocks( rx, href ) : insertClassic( rx, href );
		var note = document.createElement( 'div' );
		note.className = ok ? 'scyar-ok' : 'scyar-no';
		note.textContent = ( ok ? '✓ ' : '' ) + ( ok ? L.inserted : L.notFound );
		b.parentNode.appendChild( note );
		if ( ok ) {
			b.disabled = true;
		}
	} );

	// ---- Title and meta description ideas -------------------------------------------------------
	function setField( selectors, value ) {
		for ( var i = 0; i < selectors.length; i++ ) {
			var f = document.querySelector( selectors[ i ] );
			if ( f ) {
				f.value = value;
				f.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				f.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				return true;
			}
		}
		return false;
	}
	function applySeo( kind, value ) {
		var d = window.wp && wp.data;
		try {
			if ( d && d.select( 'yoast-seo/editor' ) && d.dispatch( 'yoast-seo/editor' ).updateData ) {
				var o = {};
				o[ kind === 'title' ? 'title' : 'description' ] = value;
				d.dispatch( 'yoast-seo/editor' ).updateData( o );
				return true;
			}
		} catch ( err ) {}
		try {
			if ( d && d.select( 'rank-math' ) ) {
				var rm = d.dispatch( 'rank-math' );
				if ( kind === 'title' && rm.updateTitle ) {
					rm.updateTitle( value );
					return true;
				}
				if ( kind !== 'title' && rm.updateDescription ) {
					rm.updateDescription( value );
					return true;
				}
			}
		} catch ( err ) {}
		// Classic editor: the hidden fields of Yoast SEO and Rank Math.
		return kind === 'title' ?
			setField( [ '#yoast_wpseo_title', '#rank_math_title' ], value ) :
			setField( [ '#yoast_wpseo_metadesc', '#rank_math_description' ], value );
	}
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '.scyar-use-title, .scyar-use-desc' ) : null;
		if ( ! b ) {
			return;
		}
		e.preventDefault();
		var isTitle = b.classList.contains( 'scyar-use-title' );
		var value = b.getAttribute( isTitle ? 'data-title' : 'data-desc' ) || '';
		var ok = applySeo( isTitle ? 'title' : 'desc', value );
		if ( ! ok && navigator.clipboard ) {
			navigator.clipboard.writeText( value );
		}
		var note = document.createElement( 'span' );
		note.className = ok ? 'scyar-ok' : 'scyar-muted';
		note.textContent = ' ' + ( ok ? '✓ ' + L.applied : L.copiedSeo );
		b.parentNode.appendChild( note );
	} );
}() );
