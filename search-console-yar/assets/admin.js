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

	// "N open tasks" in the post list links to the editor with #scyar-panel. The block editor draws
	// meta boxes late, at the bottom: wait for the panel, open it if collapsed and scroll to it.
	if ( window.location.hash === '#scyar-panel' ) {
		var tries = 0;
		var timer = setInterval( function () {
			var box = document.getElementById( 'scyar-panel' );
			if ( ++tries > 40 || ( box && box.offsetParent ) ) {
				clearInterval( timer );
			}
			if ( ! box || ! box.offsetParent ) {
				return;
			}
			if ( box.classList.contains( 'closed' ) ) {
				var h = box.querySelector( '.handlediv' );
				if ( h ) {
					h.click();
				}
			}
			box.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}, 500 );
	}
}() );
