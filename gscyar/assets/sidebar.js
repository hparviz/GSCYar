/* Search Console Yar: summary panel in the block editor's post sidebar. No build step: plain wp.element. */
( function ( wp ) {
	'use strict';
	var D = window.scyarSide;
	if ( ! wp || ! wp.plugins || ! D ) {
		return;
	}
	var el = wp.element.createElement;
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	if ( ! Panel ) {
		return;
	}
	var T = D.t || {};

	// Opens the full panel, or closes it when it is already open. Returns true when it opens.
	function togglePanel() {
		if ( window.scyarTogglePanel ) {
			return window.scyarTogglePanel();
		}
		goToPanel();
		return true;
	}

	function PanelButton() {
		var st = wp.element.useState( false );
		var open = st[ 0 ];
		var setOpen = st[ 1 ];
		wp.element.useEffect( function () {
			var id = setInterval( function () {
				var shown = !! ( window.scyarPanelShown && window.scyarPanelShown() );
				setOpen( function ( was ) {
					return was === shown ? was : shown;
				} );
			}, 800 );
			return function () {
				clearInterval( id );
			};
		}, [] );
		return el( 'button', {
			type: 'button',
			className: 'components-button is-secondary',
			'aria-expanded': open,
			onClick: function () {
				setOpen( togglePanel() );
			}
		}, open ? ( T.less || T.more ) : T.more );
	}

	function goToPanel() {
		if ( window.scyarGoToPanel ) {
			window.scyarGoToPanel();
			return;
		}
		var box = document.getElementById( 'scyar-panel' );
		if ( box ) {
			box.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	}

	// Same as scyar_delta() in PHP: positive is better, for positions too.
	function delta( v, pos ) {
		if ( ! v || Math.abs( v ) < ( pos ? 0.1 : 1 ) ) {
			return null;
		}
		var txt = ( v > 0 ? '+' : '−' ) + Math.abs( pos ? Math.round( v * 10 ) / 10 : Math.round( v ) );
		return el( 'span', { className: v > 0 ? 'scyar-up' : 'scyar-down', style: { marginInlineStart: '4px' } }, txt );
	}

	function kpi( label, value, d ) {
		return el( 'div', { className: 'scyar-side-kpi' },
			el( 'strong', null, value ), d,
			el( 'div', { className: 'scyar-muted' }, label )
		);
	}

	function line( n, label ) {
		return n ? el( 'li', null, label + ': ' + n ) : null;
	}

	function Body() {
		if ( D.state !== 'ok' ) {
			return el( 'div', null,
				el( 'p', null, D.state === 'none' ? T.none : T.nodata ),
				D.state === 'nodata' ? el( 'p', { className: 'scyar-muted' }, T.kwcheck ) : null,
				D.state === 'nodata' ? el( PanelButton ) : null
			);
		}
		return el( 'div', { className: 'scyar-side' },
			el( 'div', { className: 'scyar-side-kpis' },
				kpi( T.clicks, D.clicks, delta( D.dClicks, false ) ),
				kpi( T.pos, D.pos, delta( D.dPos, true ) ),
				kpi( T.ctr, D.ctr, null )
			),
			D.trend ? el( 'p', { className: D.drop ? 'scyar-down' : 'scyar-muted' }, D.trend ) : null,
			D.nTasks ? el( 'div', null,
				el( 'strong', null, T.tasks + ' (' + D.nTasks + ')' ),
				el( 'ul', { className: 'scyar-side-list' }, D.tasks.map( function ( t, i ) { return el( 'li', { key: i }, t ); } ) )
			) : null,
			el( 'ul', { className: 'scyar-side-list' },
				line( D.missing, T.missing ),
				line( D.cannibal, T.cannibal ),
				line( D.links, T.links ),
				D.titles ? el( 'li', null, T.titles ) : null
			),
			el( PanelButton )
		);
	}

	wp.plugins.registerPlugin( 'scyar-sidebar', {
		render: function () {
			return el( Panel, { name: 'scyar-sidebar', title: T.title, className: 'scyar-side-panel' }, el( Body ) );
		}
	} );
}( window.wp ) );
