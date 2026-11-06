/* Cloud Media Offload - admin screen behavior */
( function () {
	'use strict';

	function onReady( fn ) {
		if ( document.readyState !== 'loading' ) {
			fn();
		} else {
			document.addEventListener( 'DOMContentLoaded', fn );
		}
	}

	function i18n( key, fallback ) {
		if ( window.cmoAdmin && window.cmoAdmin.i18n && window.cmoAdmin.i18n[ key ] ) {
			return window.cmoAdmin.i18n[ key ];
		}
		return fallback;
	}

	function setupVisibilityToggles() {
		var buttons = document.querySelectorAll( '.cmo-toggle-visibility' );
		for ( var i = 0; i < buttons.length; i++ ) {
			buttons[ i ].addEventListener( 'click', function ( event ) {
				var button = event.currentTarget;
				var targetId = button.getAttribute( 'data-target' );
				var input = document.getElementById( targetId );
				if ( ! input ) {
					return;
				}
				if ( 'password' === input.type ) {
					input.type = 'text';
					button.textContent = i18n( 'hide', 'Hide' );
				} else {
					input.type = 'password';
					button.textContent = i18n( 'show', 'Show' );
				}
			} );
		}
	}

	function setupCopyButtons() {
		var buttons = document.querySelectorAll( '.cmo-copy-btn' );
		for ( var i = 0; i < buttons.length; i++ ) {
			buttons[ i ].addEventListener( 'click', function ( event ) {
				var button = event.currentTarget;
				var targetId = button.getAttribute( 'data-copy-target' );
				var input = document.getElementById( targetId );
				if ( ! input ) {
					return;
				}
				var restoreLabel = button.textContent;
				var copyDone = function () {
					button.textContent = i18n( 'copied', 'Copied' );
					window.setTimeout( function () {
						button.textContent = restoreLabel;
					}, 1500 );
				};

				if ( navigator.clipboard && window.isSecureContext ) {
					navigator.clipboard.writeText( input.value ).then( copyDone );
					return;
				}

				input.removeAttribute( 'readonly' );
				input.select();
				try {
					document.execCommand( 'copy' );
					copyDone();
				} catch ( err ) {
					// Clipboard access unavailable; the field stays selected so the
					// admin can still copy it manually with the keyboard.
				}
				input.setAttribute( 'readonly', 'readonly' );
			} );
		}
	}

	function setupTestConnection() {
		var buttons = document.querySelectorAll( '.cmo-test-connection' );
		for ( var i = 0; i < buttons.length; i++ ) {
			buttons[ i ].addEventListener( 'click', function ( event ) {
				var button = event.currentTarget;
				var provider = button.getAttribute( 'data-provider' );
				var resultEl = button.parentElement.querySelector( '.cmo-test-result' );
				if ( ! window.cmoAdmin || ! provider ) {
					return;
				}

				var originalLabel = button.textContent;
				button.disabled = true;
				button.textContent = i18n( 'testing', 'Testing...' );
				if ( resultEl ) {
					resultEl.textContent = '';
					resultEl.className = 'cmo-test-result';
				}

				var body = new URLSearchParams();
				body.set( 'action', 'cmo_test_connection' );
				body.set( 'provider', provider );
				body.set( 'nonce', window.cmoAdmin.nonce );

				fetch( window.cmoAdmin.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: body.toString(),
				} )
					.then( function ( response ) {
						return response.json();
					} )
					.then( function ( json ) {
						if ( resultEl ) {
							var message = ( json.data && json.data.message ) ? json.data.message : '';
							resultEl.textContent = message;
							resultEl.className = 'cmo-test-result ' + ( json.success ? 'is-success' : 'is-error' );
						}
					} )
					.catch( function () {
						if ( resultEl ) {
							resultEl.textContent = i18n( 'testFailed', 'Request failed. Please try again.' );
							resultEl.className = 'cmo-test-result is-error';
						}
					} )
					.finally( function () {
						button.disabled = false;
						button.textContent = originalLabel;
					} );
			} );
		}
	}

	onReady( function () {
		setupVisibilityToggles();
		setupCopyButtons();
		setupTestConnection();
	} );
} )();
