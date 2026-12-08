( function () {
	'use strict';
	if ( typeof FXIL === 'undefined' ) {
		return;
	}

	function post( action, data ) {
		var body = new URLSearchParams();
		body.append( 'action', action );
		body.append( 'nonce', FXIL.nonce );
		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return fetch( FXIL.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json();
		} );
	}

	function fail( el, res ) {
		var msg = res && res.data && res.data.message ? res.data.message : FXIL.i18n.error;
		var note = document.createElement( 'span' );
		note.className = 'fxil-error';
		note.textContent = msg;
		el.parentNode.appendChild( note );
	}

	// Build the index in small batches.
	var box = document.getElementById( 'fxil-index' );
	if ( box ) {
		var bar = box.querySelector( '.fxil-bar span' );
		var count = box.querySelector( '.fxil-index__count' );
		var total = parseInt( box.dataset.pending, 10 ) + parseInt( box.dataset.done, 10 );
		var step = function () {
			post( 'fxil_index' ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					count.textContent = FXIL.i18n.error;
					return;
				}
				var done = res.data.done;
				var shown = Math.max( 0, total - res.data.left );
				bar.style.width = ( total ? Math.round( 100 * shown / total ) : 100 ) + '%';
				count.textContent = shown + ' / ' + total;
				if ( res.data.left > 0 ) {
					step();
				} else {
					window.location.reload();
				}
			} ).catch( function () {
				count.textContent = FXIL.i18n.error;
			} );
		};
		step();
	}

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.fxil-add, .fxil-related-add, .fxil-undo, .fxil-ignore, .fxil-copy' );
		if ( ! btn ) {
			return;
		}
		e.preventDefault();
		var row = btn.closest( 'tr' );
		var old = row ? row.querySelector( '.fxil-error' ) : null;
		if ( old ) {
			old.remove();
		}

		if ( btn.classList.contains( 'fxil-copy' ) ) {
			var url = btn.dataset.url;
			var done = function () {
				var text = btn.textContent;
				btn.textContent = FXIL.i18n.copied;
				setTimeout( function () {
					btn.textContent = text;
				}, 1500 );
			};
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( url ).then( done );
			} else {
				var input = document.createElement( 'input' );
				input.value = url;
				document.body.appendChild( input );
				input.select();
				document.execCommand( 'copy' );
				input.remove();
				done();
			}
			return;
		}

		if ( btn.disabled ) {
			return;
		}
		btn.disabled = true;

		if ( btn.classList.contains( 'fxil-add' ) || btn.classList.contains( 'fxil-related-add' ) ) {
			var label = btn.textContent;
			var isLine = btn.classList.contains( 'fxil-related-add' );
			btn.textContent = FXIL.i18n.working;
			var req = isLine ? post( 'fxil_related', { source: btn.dataset.source, target: btn.dataset.target } ) : post( 'fxil_add', { source: btn.dataset.source, target: btn.dataset.target, phrase: btn.dataset.phrase } );
			req.then( function ( res ) {
				if ( ! res || ! res.success ) {
					btn.disabled = false;
					btn.textContent = label;
					fail( btn, res );
					return;
				}
				var cell = btn.parentNode;
				cell.innerHTML = '';
				var ok = document.createElement( 'span' );
				ok.className = 'fxil-ok';
				ok.textContent = '✓ ' + ( isLine ? FXIL.i18n.lineok : FXIL.i18n.added );
				var undo = document.createElement( 'button' );
				undo.type = 'button';
				undo.className = 'button-link fxil-undo';
				undo.dataset.source = btn.dataset.source;
				undo.dataset.id = res.data.id;
				undo.textContent = FXIL.i18n.undo;
				cell.appendChild( ok );
				cell.appendChild( document.createTextNode( ' ' ) );
				cell.appendChild( undo );
				row.classList.add( 'is-added' );
			} ).catch( function () {
				btn.disabled = false;
				btn.textContent = label;
				fail( btn );
			} );
			return;
		}

		if ( btn.classList.contains( 'fxil-undo' ) ) {
			post( 'fxil_undo', { source: btn.dataset.source, id: btn.dataset.id } ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					btn.disabled = false;
					fail( btn, res );
					return;
				}
				var cell = btn.parentNode;
				cell.innerHTML = '';
				var gone = document.createElement( 'span' );
				gone.className = 'description';
				gone.textContent = FXIL.i18n.removed;
				cell.appendChild( gone );
				if ( row ) {
					row.classList.remove( 'is-added' );
					row.classList.add( 'is-removed' );
				}
			} ).catch( function () {
				btn.disabled = false;
				fail( btn );
			} );
			return;
		}

		if ( btn.classList.contains( 'fxil-ignore' ) ) {
			post( 'fxil_ignore', { source: btn.dataset.source, target: btn.dataset.target } ).then( function ( res ) {
				if ( res && res.success && row ) {
					row.remove();
				} else {
					btn.disabled = false;
					fail( btn, res );
				}
			} );
		}
	} );
}() );
