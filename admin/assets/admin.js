/*!
 * Loom Cloud Media Offload - admin screen behavior
 * Copyright (C) 2026 Jassim Mohammad (jeemplugins.com). All rights reserved.
 * Proprietary file: not covered by the GPL. Do not copy, resell or
 * redistribute without written permission. See LICENSE.
 */
( function () {
	'use strict';

	var config = window.cmoAdmin || null;

	function onReady( fn ) {
		if ( document.readyState !== 'loading' ) {
			fn();
		} else {
			document.addEventListener( 'DOMContentLoaded', fn );
		}
	}

	function i18n( key, fallback ) {
		if ( config && config.i18n && config.i18n[ key ] ) {
			return config.i18n[ key ];
		}
		return fallback;
	}

	/** Minimal sprintf for "%1$d"-style placeholders. */
	function format( template ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return String( template ).replace( /%(\d+)\$[sd]/g, function ( match, index ) {
			var value = args[ parseInt( index, 10 ) - 1 ];
			return value === undefined ? match : String( value );
		} );
	}

	/**
	 * POSTs to admin-ajax.php and always resolves to { success, data }.
	 * WordPress answers "-1" or "0" (or HTML on a fatal error) in some
	 * failure cases, so the body is parsed defensively.
	 */
	function ajax( params ) {
		var body = new URLSearchParams();
		Object.keys( params ).forEach( function ( key ) {
			body.set( key, params[ key ] );
		} );
		body.set( 'nonce', config.nonce );

		return fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString(),
		} )
			.then( function ( response ) {
				return response.text();
			} )
			.then( function ( text ) {
				var json = null;
				try {
					json = JSON.parse( text );
				} catch ( e ) {
					json = null;
				}
				if ( ! json || typeof json !== 'object' ) {
					return { success: false, data: { message: i18n( 'requestError', 'The request failed. Check your connection and try again.' ) } };
				}
				json.data = json.data || {};
				return json;
			} )
			.catch( function () {
				return { success: false, data: { message: i18n( 'requestError', 'The request failed. Check your connection and try again.' ) } };
			} );
	}

	function setupVisibilityToggles() {
		document.querySelectorAll( '.cmo-toggle-visibility' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var input = document.getElementById( button.getAttribute( 'data-target' ) );
				if ( ! input ) {
					return;
				}
				var reveal = input.type === 'password';
				input.type = reveal ? 'text' : 'password';
				button.textContent = reveal ? i18n( 'hide', 'Hide' ) : i18n( 'show', 'Show' );
				button.setAttribute( 'aria-pressed', reveal ? 'true' : 'false' );
			} );
		} );
	}

	function setupCopyButtons() {
		document.querySelectorAll( '.cmo-select-on-focus' ).forEach( function ( input ) {
			input.addEventListener( 'focus', function () {
				input.select();
			} );
		} );

		document.querySelectorAll( '.cmo-copy-btn' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var input = document.getElementById( button.getAttribute( 'data-copy-target' ) );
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
					navigator.clipboard.writeText( input.value ).then( copyDone, function () {
						input.focus();
						input.select();
					} );
					return;
				}

				input.focus();
				input.select();
				try {
					if ( document.execCommand( 'copy' ) ) {
						copyDone();
					}
				} catch ( err ) {
					// The field stays selected so it can be copied with the keyboard.
				}
			} );
		} );
	}

	function setupConfirmLinks() {
		document.querySelectorAll( '[data-cmo-confirm]' ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( event ) {
				if ( ! window.confirm( link.getAttribute( 'data-cmo-confirm' ) ) ) {
					event.preventDefault();
				}
			} );
		} );
	}

	function setupChangeTracking() {
		document.querySelectorAll( 'form[data-cmo-track-changes]' ).forEach( function ( form ) {
			var mark = function () {
				form.setAttribute( 'data-cmo-dirty', '1' );
			};
			form.addEventListener( 'input', mark );
			form.addEventListener( 'change', mark );
		} );
	}

	/**
	 * Connecting uses the saved app credentials, so unsaved edits would be
	 * ignored silently. Ask the user to save first.
	 */
	function setupConnectGuard() {
		document.querySelectorAll( '.cmo-connect-link' ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( event ) {
				var form = link.closest( 'form' );
				if ( ! form || ! form.getAttribute( 'data-cmo-dirty' ) ) {
					return;
				}
				event.preventDefault();
				var resultEl = link.parentElement.querySelector( '.cmo-test-result' );
				if ( resultEl ) {
					resultEl.textContent = i18n( 'saveFirstConnect', 'Save your changes first.' );
					resultEl.className = 'cmo-test-result is-error';
				}
			} );
		} );
	}

	function setupTestConnection() {
		document.querySelectorAll( '.cmo-test-connection' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var provider = button.getAttribute( 'data-provider' );
				var resultEl = button.parentElement.querySelector( '.cmo-test-result' );
				var form = button.closest( 'form' );
				if ( ! config || ! provider ) {
					return;
				}

				var show = function ( message, ok ) {
					if ( resultEl ) {
						resultEl.textContent = message;
						resultEl.className = 'cmo-test-result ' + ( ok ? 'is-success' : 'is-error' );
					}
				};

				if ( form && form.getAttribute( 'data-cmo-dirty' ) ) {
					show( i18n( 'saveFirst', 'Save your changes first.' ), false );
					return;
				}

				var originalLabel = button.textContent;
				button.disabled = true;
				button.setAttribute( 'aria-busy', 'true' );
				button.textContent = i18n( 'testing', 'Testing...' );
				if ( resultEl ) {
					resultEl.textContent = '';
					resultEl.className = 'cmo-test-result';
				}

				ajax( { action: 'cmo_test_connection', provider: provider } ).then( function ( json ) {
					show( json.data.message || '', json.success );
					button.disabled = false;
					button.removeAttribute( 'aria-busy' );
					button.textContent = originalLabel;
				} );
			} );
		} );
	}

	function setupTasks() {
		var buttons = document.querySelectorAll( '.cmo-run-task' );
		var panel = document.querySelector( '.cmo-progress' );
		if ( ! buttons.length || ! panel || ! config ) {
			return;
		}
		var text = panel.querySelector( '.cmo-progress-text' );
		var bar = panel.querySelector( '.cmo-progress-bar' );
		var list = panel.querySelector( '.cmo-progress-messages' );
		var stopButton = panel.querySelector( '.cmo-stop-task' );
		var stopRequested = false;

		function setButtonsDisabled( disabled ) {
			buttons.forEach( function ( button ) {
				if ( disabled ) {
					button.setAttribute( 'data-was-disabled', button.disabled ? '1' : '' );
					button.disabled = true;
				} else {
					button.disabled = button.getAttribute( 'data-was-disabled' ) === '1';
				}
			} );
		}

		function updateStats( stats ) {
			if ( ! stats ) {
				return;
			}
			var values = {
				total: stats.total,
				offloaded: stats.offloaded,
				local: stats.local,
				attention: stats.broken + stats.pending,
			};
			Object.keys( values ).forEach( function ( key ) {
				var el = document.querySelector( '[data-cmo-stat="' + key + '"]' );
				if ( el ) {
					el.textContent = Number( values[ key ] ).toLocaleString();
				}
			} );
		}

		function addMessage( message ) {
			var item = document.createElement( 'li' );
			item.textContent = message;
			list.appendChild( item );
		}

		stopButton.addEventListener( 'click', function () {
			stopRequested = true;
			stopButton.disabled = true;
		} );

		buttons.forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var task = button.getAttribute( 'data-cmo-task' );
				var total = Math.max( 1, parseInt( button.getAttribute( 'data-cmo-total' ), 10 ) || 1 );
				var cursor = 0;
				var examined = 0;
				var totals = { ok: 0, repaired: 0, failed: 0, skipped: 0 };

				stopRequested = false;
				stopButton.disabled = false;
				list.textContent = '';
				bar.value = 0;
				text.textContent = i18n( 'running', 'Working...' );
				panel.hidden = false;
				setButtonsDisabled( true );

				var finish = function ( message ) {
					text.textContent = message;
					stopButton.disabled = true;
					setButtonsDisabled( false );
				};

				var step = function () {
					if ( stopRequested ) {
						finish( i18n( 'stopped', 'Stopped.' ) );
						return;
					}
					ajax( { action: 'cmo_tools_batch', task: task, cursor: cursor } ).then( function ( json ) {
						if ( ! json.success ) {
							addMessage( json.data.message || i18n( 'requestError', 'The request failed. Check your connection and try again.' ) );
							finish( i18n( 'stopped', 'Stopped.' ) );
							return;
						}
						var data = json.data;
						cursor = data.cursor;
						examined += data.examined;
						Object.keys( totals ).forEach( function ( key ) {
							totals[ key ] += ( data.counts && data.counts[ key ] ) || 0;
						} );
						( data.messages || [] ).forEach( addMessage );
						updateStats( data.stats );

						bar.value = Math.min( 100, Math.round( ( examined / total ) * 100 ) );
						text.textContent = format( i18n( 'progress', '%1$d of about %2$d attachments checked' ), examined, total );

						if ( data.done ) {
							bar.value = 100;
							finish( format( i18n( 'summary', 'Done. %1$d fine, %2$d updated, %3$d need attention.' ), totals.ok + totals.skipped, totals.repaired, totals.failed ) );
							return;
						}
						step();
					} );
				};

				step();
			} );
		} );
	}

	function setupBackup() {
		var box = document.querySelector( '.cmo-backup' );
		if ( ! box || ! config ) {
			return;
		}
		var panel = box.querySelector( '.cmo-backup-progress' );
		var text = panel.querySelector( '.cmo-progress-text' );
		var bar = panel.querySelector( '.cmo-progress-bar' );
		var buttons = box.querySelectorAll( '.cmo-backup-buttons button' );

		function busy( on ) {
			buttons.forEach( function ( b ) {
				b.disabled = on;
			} );
			panel.hidden = false;
		}

		function fail( message ) {
			text.textContent = message || i18n( 'requestError', 'The request failed.' );
			text.className = 'cmo-progress-text cmo-test-result is-error';
			busy( false );
		}

		function show( data ) {
			if ( data.total > 0 && data.examined > 0 ) {
				bar.value = Math.min( 100, Math.round( ( data.examined / data.total ) * 100 ) );
				text.textContent = format( i18n( 'backupProgress', 'Adding media: %1$d of %2$d attachments (%3$d files so far)' ), data.examined, data.total, data.files );
			} else {
				text.textContent = i18n( 'backupPrep', 'Adding theme and settings...' );
			}
		}

		function step() {
			ajax( { action: 'cmo_backup_step' } ).then( function ( json ) {
				if ( ! json.success ) {
					fail( json.data.message );
					return;
				}
				show( json.data );
				if ( 'done' === json.data.status ) {
					bar.value = 100;
					window.location.hash = 'cmo-backup';
					window.location.reload();
					return;
				}
				step();
			} );
		}

		var start = box.querySelector( '.cmo-backup-start' );
		start.addEventListener( 'click', function () {
			busy( true );
			bar.value = 0;
			text.className = 'cmo-progress-text';
			text.textContent = i18n( 'backupPrep', 'Adding theme and settings...' );
			ajax( {
				action: 'cmo_backup_start',
				media: box.querySelector( '[name="cmo_backup_media"]' ).checked ? '1' : '',
				theme: box.querySelector( '[name="cmo_backup_theme"]' ).checked ? '1' : '',
				settings: box.querySelector( '[name="cmo_backup_settings"]' ).checked ? '1' : '',
			} ).then( function ( json ) {
				if ( ! json.success ) {
					fail( json.data.message );
					return;
				}
				step();
			} );
		} );

		var resume = box.querySelector( '.cmo-backup-continue' );
		if ( resume ) {
			resume.addEventListener( 'click', function () {
				busy( true );
				step();
			} );
		}
	}

	function setupIntegrityCheck() {
		document.querySelectorAll( '.cmo-run-integrity' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var resultEl = button.parentElement.querySelector( '.cmo-test-result' );
				var label = button.textContent;
				if ( ! config ) {
					return;
				}
				button.disabled = true;
				button.setAttribute( 'aria-busy', 'true' );
				button.textContent = i18n( 'checking', 'Checking...' );
				ajax( { action: 'cmo_integrity_check' } ).then( function ( json ) {
					// A different result: reload so the badge and file list are current.
					if ( json.success && json.data.status !== button.getAttribute( 'data-cmo-status' ) ) {
						window.location.reload();
						return;
					}
					if ( json.success ) {
						json.data.message = i18n( 'noChange', 'Checked just now. No change since the last check.' );
					}
					if ( resultEl ) {
						resultEl.textContent = json.data.message || '';
						resultEl.className = 'cmo-test-result ' + ( json.success && 'tampered' !== json.data.status ? 'is-success' : 'is-error' );
					}
					button.disabled = false;
					button.removeAttribute( 'aria-busy' );
					button.textContent = label;
				} );
			} );
		} );
	}

	onReady( function () {
		setupIntegrityCheck();
		setupBackup();
		setupVisibilityToggles();
		setupCopyButtons();
		setupConfirmLinks();
		setupChangeTracking();
		setupConnectGuard();
		setupTestConnection();
		setupTasks();
	} );
} )();
