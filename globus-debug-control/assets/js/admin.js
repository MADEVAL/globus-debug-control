(
	function () {
		'use strict';

		// Log Viewer: CodeMirror read-only view

		var logArea = document.getElementById( 'gdc-log-code' );

		if ( logArea && typeof wp !== 'undefined' && wp.codeEditor ) {
			var editor = wp.codeEditor.initialize(
				'gdc-log-code',
				{
					codemirror: {
						mode: null,
						readOnly: true,
						lineNumbers: true,
						lineWrapping: false,
						viewportMargin: Infinity,
					},
					}
			);

				var cm           = editor.codemirror;
				var editorHeight = Math.max( 420, Math.min( 640, window.innerHeight - 260 ) );
				cm.setSize( null, editorHeight + 'px' );

				var lineDataEl = document.getElementById( 'gdc-log-line-data' );
			if ( lineDataEl ) {
					JSON.parse( lineDataEl.textContent || '[]' ).forEach(
						function ( item ) {
							cm.addLineClass( item.l, 'wrap', item.c );

							if ( item.loc && item.loc.text ) {
								var lineText = cm.getLine( item.l ) || '';
								var start    = lineText.indexOf( item.loc.text );

								if ( start !== -1 ) {
									cm.markText(
										{ line: item.l, ch: start },
										{ line: item.l, ch: start + String( item.loc.text ).length },
										{
											className: 'gdc-log-loc',
											attributes: {
												'data-gdc-file': String( item.loc.file ),
												'data-gdc-line': String( item.loc.line ),
												title: String( item.loc.file ) + ':' + String( item.loc.line )
											}
										}
									);
								}
							}

							if ( ! item.g ) {
								return;
							}

							var labels = gdcLog.groupLabels || {};
							var badge  = document.createElement( 'span' );
							badge.className = 'gdc-group-badge';
							badge.textContent = '\u00d7' + String( item.g.n );

							var times = document.createElement( 'span' );
							times.className = 'gdc-group-meta';
							times.textContent =
								( item.g.first ? ' ' + item.g.first.slice( 11 ) : '' ) +
								( item.g.last ? ' \u2013 ' + item.g.last.slice( 11 ) : '' );

							badge.appendChild( times );
							badge.title =
								( labels.firstSeen || 'First seen' ) + ': ' + ( item.g.first || '?' ) + '\n' +
								( labels.lastSeen || 'Last seen' ) + ': ' + ( item.g.last || '?' );

							// Place the badge before the line: long stack traces push a
							// trailing badge out of the visible viewport.
							cm.setBookmark(
								{ line: item.l, ch: 0 },
								{ widget: badge, insertLeft: true }
							);
						}
					);
			}

			// Log Viewer: highlight the active search term in the filtered page.
			if ( typeof gdcLog !== 'undefined' && gdcLog.query ) {
				var needle   = String( gdcLog.query ).toLowerCase();
				var haystack = cm.getValue().toLowerCase();
				var limit    = parseInt( gdcLog.maxHighlights, 10 ) || 500;
				var index    = 0;
				var marks    = 0;

				while ( needle && marks < limit ) {
					index = haystack.indexOf( needle, index );

					if ( index === -1 ) {
						break;
					}

					cm.markText(
						cm.posFromIndex( index ),
						cm.posFromIndex( index + needle.length ),
						{ className: 'gdc-log-hit' }
					);

					index += needle.length;
					marks++;
				}
			}

			// Log Viewer: Word wrap toggle (only visible when log is not empty).
			var wrapToggleEl = document.getElementById( 'gdc-log-wrap-toggle' );
			var WRAP_KEY     = 'gdc_log_wrap';
			if ( wrapToggleEl ) {
				if ( sessionStorage.getItem( WRAP_KEY ) === '1' ) {
					wrapToggleEl.checked = true;
					cm.setOption( 'lineWrapping', true );
				}
				wrapToggleEl.addEventListener(
					'change',
					function () {
						cm.setOption( 'lineWrapping', wrapToggleEl.checked );
						if ( wrapToggleEl.checked ) {
							sessionStorage.setItem( WRAP_KEY, '1' );
						} else {
							sessionStorage.removeItem( WRAP_KEY );
						}
					}
				);
			}
		}

		// Log Viewer: file:line context panel.
		var contextModal = document.getElementById( 'gdc-context-modal' );
		if ( contextModal && typeof gdcLog !== 'undefined' && gdcLog.contextNonce ) {
			var contextCode    = document.getElementById( 'gdc-context-code' );
			var contextPath    = document.getElementById( 'gdc-context-path' );
			var contextTrigger = null;
			var labels         = gdcLog.contextLabels || {};

			function closeContext() {
				contextModal.hidden = true;

				if ( contextTrigger && typeof contextTrigger.focus === 'function' ) {
					contextTrigger.focus();
				} else if ( logArea && typeof logArea.focus === 'function' ) {
					logArea.focus();
				}
			}

			function renderContext( data ) {
				contextPath.textContent = String( data.file ) + ':' + String( data.line );
				contextCode.textContent = '';

				( data.lines || [] ).forEach(
					function ( row ) {
						var line = document.createElement( 'div' );
						line.className = 'gdc-context-line' + ( row.current ? ' is-current' : '' );

						var number = document.createElement( 'span' );
						number.className = 'gdc-context-n';
						number.textContent = String( row.n );

						var text = document.createElement( 'span' );
						text.className = 'gdc-context-t';
						text.textContent = String( row.text );

						line.appendChild( number );
						line.appendChild( text );
						contextCode.appendChild( line );
					}
				);

				var current = contextCode.querySelector( '.is-current' );

				if ( current && typeof current.scrollIntoView === 'function' ) {
					current.scrollIntoView( { block: 'center' } );
				}
			}

			function openContext( file, line, trigger ) {
				if ( ! file || ! line ) {
					return;
				}

				contextTrigger          = trigger || null;
				contextModal.hidden     = false;
				contextPath.textContent = file + ':' + line;
				contextCode.textContent = labels.loading || 'Loading code context...';

				var body = new FormData();
				body.append( 'action', 'gdc_log_context' );
				body.append( '_ajax_nonce', gdcLog.contextNonce );
				body.append( 'file', file );
				body.append( 'line', String( line ) );

				fetch( gdcLog.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( response ) { return response.json(); } )
					.then(
						function ( resp ) {
							if ( ! resp || ! resp.success ) {
								contextCode.textContent =
									( resp && resp.data && resp.data.message ) ||
									labels.error ||
									'Could not load the file context.';
								return;
							}

							renderContext( resp.data );
						}
					)
					.catch( function () {
						contextCode.textContent = labels.error || 'Could not load the file context.';
					} );

				var closeBtn = contextModal.querySelector( '[data-gdc-context-close]' );

				if ( closeBtn ) {
					closeBtn.focus();
				}
			}

			document.querySelectorAll( '[data-gdc-context-close]' ).forEach(
				function ( btn ) {
					btn.addEventListener( 'click', closeContext );
				}
			);

			contextModal.addEventListener(
				'click',
				function ( event ) {
					if ( event.target === contextModal ) {
						closeContext();
					}
				}
			);

			document.addEventListener(
				'keydown',
				function ( event ) {
					if ( ! contextModal.hidden && event.key === 'Escape' ) {
						closeContext();
					}
				}
			);

			document.addEventListener(
				'click',
				function ( event ) {
					var mark = event.target.closest ? event.target.closest( '.gdc-log-loc' ) : null;

					if ( ! mark ) {
						return;
					}

					event.preventDefault();
					openContext(
						mark.getAttribute( 'data-gdc-file' ),
						parseInt( mark.getAttribute( 'data-gdc-line' ), 10 ),
						mark
					);
				}
			);
		}

		// Log Viewer and setup card: Generate test error
		var genConfig = ( 'undefined' !== typeof gdcLog && gdcLog.nonce )
			? { ajaxUrl: gdcLog.ajaxUrl, nonce: gdcLog.nonce }
			: ( window.gdcUiData && gdcUiData.generate ? gdcUiData.generate : null );
		var genButtons = document.querySelectorAll( '.gdc-generate-error' );

		if ( genConfig && genButtons.length ) {
			genButtons.forEach( function ( genBtn ) {
				genBtn.addEventListener(
					'click',
					function () {
						var typeSelect = document.getElementById( 'gdc-error-type' );
						var type = genBtn.getAttribute( 'data-type' ) || ( typeSelect ? typeSelect.value : 'notice' );
						var body = new FormData();
						body.append( 'action', 'gdc_generate_error' );
						body.append( 'type', type );
						body.append( '_ajax_nonce', genConfig.nonce );
						genBtn.disabled = true;
						fetch( genConfig.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
							.then( function ( r ) { return r.json(); } )
							.then(
								function ( resp ) {
									if ( resp && resp.success ) {
										window.gdcToastNext( 'success', ( gdcUiData.i18n && gdcUiData.i18n.generated ) || 'Test error generated.' );
										window.location.reload();
										return;
									}
									genBtn.disabled = false;
									window.gdcToast( 'error', ( gdcUiData.i18n && gdcUiData.i18n.error ) || 'Request failed.' );
								}
							)
							.catch( function () { genBtn.disabled = false; } );
					}
				);
			} );
		}

		// Log Viewer: Live auto-refresh (polls file mtime at the configured interval; state persists across tab switches)
		var RESTORE_KEY = 'gdc_log_restore';

		function rememberLogPosition() {
			try {
				var pos = { y: window.scrollY || window.pageYOffset || 0 };
				if ( 'undefined' !== typeof cm && cm ) {
					pos.cm     = cm.getScrollInfo().top;
					pos.focus  = cm.hasFocus();
					pos.cursor = cm.getCursor();
				}
				sessionStorage.setItem( RESTORE_KEY, JSON.stringify( pos ) );
			} catch ( error ) {}
		}

		function restoreLogPosition() {
			var raw;

			try {
				raw = sessionStorage.getItem( RESTORE_KEY );
			} catch ( error ) {
				return;
			}

			if ( ! raw ) {
				return;
			}

			try {
				sessionStorage.removeItem( RESTORE_KEY );
			} catch ( error ) {}

			var pos;

			try {
				pos = JSON.parse( raw );
			} catch ( error ) {
				return;
			}

			window.requestAnimationFrame(
				function () {
					if ( 'number' === typeof pos.y ) {
						window.scrollTo( 0, pos.y );
					}
					if ( 'undefined' !== typeof cm && cm ) {
						if ( 'number' === typeof pos.cm ) {
							cm.scrollTo( null, pos.cm );
						}
						if ( pos.cursor ) {
							cm.setCursor( pos.cursor );
						}
						if ( pos.focus ) {
							cm.focus();
						}
					}
				}
			);
		}

		var liveBtn = document.getElementById( 'gdc-live-toggle' );
		if ( liveBtn && typeof gdcLog !== 'undefined' && gdcLog.refreshInterval > 0 ) {
			var liveTimer = null;
			var liveMtime = gdcLog.mtime;
			var LIVE_KEY  = 'gdc_live_enabled';

			function startLive() {
				liveBtn.classList.add( 'gdc-live-active' );
				sessionStorage.setItem( LIVE_KEY, '1' );
				liveTimer = setInterval(
					function () {
						if ( document.hidden ) {
							return;
						}
						fetch(
							gdcLog.ajaxUrl + '?action=gdc_log_status&_ajax_nonce=' + encodeURIComponent( gdcLog.statusNonce ),
							{ credentials: 'same-origin' }
						)
							.then( function ( r ) { return r.json(); } )
							.then(
								function ( data ) {
									if ( data.success && data.data.mtime !== liveMtime ) {
										rememberLogPosition();
										window.location.reload();
									}
								}
							);
					},
					gdcLog.refreshInterval * 1000
				);
			}

			function stopLive() {
				clearInterval( liveTimer );
				liveTimer = null;
				liveBtn.classList.remove( 'gdc-live-active' );
				sessionStorage.removeItem( LIVE_KEY );
			}

			liveBtn.addEventListener(
				'click',
				function () {
					if ( liveTimer ) {
						stopLive();
					} else {
						startLive();
					}
				}
			);

			// Resume live mode if it was active before a tab switch or page reload.
			if ( sessionStorage.getItem( LIVE_KEY ) === '1' ) {
				startLive();
			}
		}

		restoreLogPosition();

		// Cron Viewer: lazy-load Source column via streaming NDJSON.
		// Each hook result is rendered as soon as the server resolves it, so
		// only slow hooks keep their spinner while fast ones update immediately.
		var cronCells = document.querySelectorAll( '.gdc-cron-source[data-hook]' );
		if ( cronCells.length && typeof gdcCron !== 'undefined' ) {
			var hooks = [];
			cronCells.forEach(
				function ( td ) {
					var h = td.getAttribute( 'data-hook' );
					if ( h && hooks.indexOf( h ) === -1 ) {
						hooks.push( h );
					}
				}
			);

			function renderCronSource( hook, src ) {
				cronCells.forEach(
					function ( td ) {
						if ( td.getAttribute( 'data-hook' ) !== hook ) {
							return;
						}
						if ( ! src || 'unknown' === src.type ) {
							td.innerHTML = '<span class="gdc-dim">&mdash;</span>';
						} else if ( 'core' === src.type ) {
							td.innerHTML = '<span class="gdc-source-badge gdc-source-core">WordPress</span>';
						} else if ( 'plugin' === src.type ) {
							td.innerHTML = '<span class="gdc-source-badge gdc-source-plugin" title="' +
								src.slug.replace( /"/g, '&quot;' ) + '">' + src.name + '</span>';
						} else if ( 'theme' === src.type ) {
							td.innerHTML = '<span class="gdc-source-badge gdc-source-theme" title="' +
								src.slug.replace( /"/g, '&quot;' ) + '">' + src.name + '</span>';
						}
					}
				);
			}

			function clearSourceSpinners() {
				cronCells.forEach(
					function ( td ) { td.innerHTML = '<span class="gdc-dim">&mdash;</span>'; }
				);
			}

			var cronBody = new FormData();
			cronBody.append( 'action', 'gdc_cron_sources_stream' );
			cronBody.append( '_ajax_nonce', gdcCron.nonce );
			hooks.forEach( function ( h ) { cronBody.append( 'hooks[]', h ); } );

			fetch( gdcCron.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: cronBody } )
				.then(
					function ( response ) {
						var reader  = response.body.getReader();
						var decoder = new TextDecoder();
						var buf     = '';

						function pump() {
							return reader.read().then(
								function ( chunk ) {
									if ( chunk.done ) {
										return;
									}
									buf += decoder.decode( chunk.value, { stream: true } );
									var lines = buf.split( '\n' );
									buf = lines.pop();
									lines.forEach(
										function ( line ) {
											line = line.trim();
											if ( ! line ) {
												return;
											}
											try {
												var item = JSON.parse( line );
												if ( item.hook ) {
													renderCronSource( item.hook, item.source );
												}
											} catch ( e ) {}
										}
									);
									return pump();
								}
							);
						}
						return pump();
					}
				)
				.catch( clearSourceSpinners );
		}

		// Cron Viewer: callback toggle (expand/collapse).
		document.querySelectorAll( '.gdc-cron-cb-toggle' ).forEach(
			function ( btn ) {
				btn.addEventListener(
					'click',
					function () {
						var list     = btn.parentNode.querySelector( '.gdc-cron-callbacks' );
						var expanded = btn.getAttribute( 'aria-expanded' ) === 'true';
						btn.setAttribute( 'aria-expanded', expanded ? 'false' : 'true' );
						btn.classList.toggle( 'is-open', ! expanded );
						if ( list ) {
							list.hidden = ! expanded;
						}
					}
				);
			}
		);

		// Cron Viewer: run now.
		document.querySelectorAll( '.gdc-cron-run' ).forEach(
			function ( btn ) {
				btn.addEventListener(
					'click',
					function () {
						if ( btn.disabled ) {
							return;
						}
						var hook = btn.getAttribute( 'data-hook' );
						var ts   = btn.getAttribute( 'data-ts' );
						var args = btn.getAttribute( 'data-args' ) || '[]';
						var body = new FormData();
						body.append( 'action', 'gdc_cron_run' );
						body.append( '_ajax_nonce', gdcCron.nonceRun );
						body.append( 'hook', hook );
						body.append( 'timestamp', ts );
						body.append( 'args', args );

						btn.disabled = true;
						btn.classList.add( 'is-busy' );

						fetch( gdcCron.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
							.then( function ( r ) { return r.json(); } )
							.then(
								function ( resp ) {
									btn.classList.remove( 'is-busy' );
									btn.classList.add( resp.success ? 'is-ok' : 'is-error' );
									window.gdcToast(
										resp.success ? 'success' : 'error',
										resp.success ? ( gdcCron.i18n.runOk || 'Triggered' ) : ( gdcCron.i18n.error || 'Error' )
									);
									setTimeout(
										function () {
											btn.disabled = false;
											btn.classList.remove( 'is-ok', 'is-error' );
										},
										2000
									);
								}
							)
							.catch(
								function () {
									btn.disabled = false;
									btn.classList.remove( 'is-busy' );
									window.gdcToast( 'error', ( gdcCron.i18n && gdcCron.i18n.error ) || 'Error' );
								}
							);
					}
				);
			}
		);

	// Cron Viewer: bulk delete orphaned events.
	var bulkBtn = document.getElementById( 'gdc-cron-bulk-delete' );
	if ( bulkBtn && typeof gdcCron !== 'undefined' ) {
		var runCronBulk = function () {
			var events = [];
			document.querySelectorAll( 'tr.gdc-cron-orphan' ).forEach(
				function ( row ) {
					var hook = row.getAttribute( 'data-hook' );
					var ts   = row.getAttribute( 'data-ts' );
					var btn  = row.querySelector( '.gdc-cron-delete' );
					var args = btn ? btn.getAttribute( 'data-args' ) : '[]';
					events.push( JSON.stringify( { hook: hook, timestamp: Number( ts ), args: JSON.parse( args ) } ) );
				}
			);

			if ( ! events.length ) {
				return;
			}

			bulkBtn.disabled = true;
			var body = new FormData();
			body.append( 'action', 'gdc_cron_bulk_delete' );
			body.append( '_ajax_nonce', gdcCron.nonceBulk );
			events.forEach( function ( e ) { body.append( 'events[]', e ); } );

			fetch( gdcCron.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) { return r.json(); } )
				.then(
					function ( resp ) {
						if ( resp.success ) {
							window.gdcToastNext( 'success', ( gdcCron.i18n && gdcCron.i18n.deleted ) || 'Deleted' );
							window.location.reload();
						} else {
							bulkBtn.disabled = false;
							window.gdcToast( 'error', ( gdcCron.i18n && gdcCron.i18n.error ) || 'Error' );
						}
					}
				)
				.catch( function () { bulkBtn.disabled = false; } );
		};

		bulkBtn.addEventListener(
			'click',
			function () {
				if ( bulkBtn.disabled ) {
					return;
				}

				var count = document.querySelectorAll( 'tr.gdc-cron-orphan' ).length;
				var text  = ( gdcCron.i18n && gdcCron.i18n.confirmBulk ) || 'Delete all orphaned scheduled events?';

				if ( count > 0 ) {
					text += ' (' + count + ')';
				}

				window.gdcConfirm( text, runCronBulk );
			}
		);
	}

	// Cron Viewer: delete event.
	document.querySelectorAll( '.gdc-cron-delete' ).forEach(
		function ( btn ) {
			var runCronDelete = function () {
				var hook = btn.getAttribute( 'data-hook' );
				var ts   = btn.getAttribute( 'data-ts' );
				var args = btn.getAttribute( 'data-args' );
				var body = new FormData();
				body.append( 'action', 'gdc_cron_delete' );
				body.append( '_ajax_nonce', gdcCron.nonceDelete );
				body.append( 'hook', hook );
				body.append( 'timestamp', ts );
				body.append( 'args', args );

				btn.disabled = true;
				btn.classList.add( 'is-busy' );
				var row = btn.closest( 'tr' );

				fetch( gdcCron.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( r ) { return r.json(); } )
					.then(
						function ( resp ) {
							if ( resp.success && row ) {
								row.style.transition = 'opacity 0.3s';
								row.style.opacity    = '0';
								setTimeout( function () { row.remove(); }, 320 );
								window.gdcToast( 'success', ( gdcCron.i18n && gdcCron.i18n.deleted ) || 'Deleted' );
							} else {
								btn.disabled = false;
								btn.classList.remove( 'is-busy' );
								window.gdcToast( 'error', ( gdcCron.i18n && gdcCron.i18n.error ) || 'Error' );
							}
						}
					)
					.catch(
						function () {
							btn.disabled = false;
							btn.classList.remove( 'is-busy' );
							window.gdcToast( 'error', ( gdcCron.i18n && gdcCron.i18n.error ) || 'Error' );
						}
					);
			};

			btn.addEventListener(
				'click',
				function () {
					if ( btn.disabled ) {
						return;
					}

					var text = ( gdcCron.i18n && gdcCron.i18n.confirmDelete ) || 'Delete this scheduled event?';
					var hook = btn.getAttribute( 'data-hook' );

					if ( hook ) {
						text += ' ' + hook;
					}

					window.gdcConfirm( text, runCronDelete );
				}
			);
		}
	);

	// -------------------------------------------------------------------------
	// Transient viewer: per-row delete
	// -------------------------------------------------------------------------

	document.addEventListener(
		'click',
		function ( e ) {
			var btn = e.target.closest( '.gdc-transient-delete' );
			if ( ! btn || typeof gdcTransient === 'undefined' ) {
				return;
			}

			var row = btn.closest( 'tr' );
			var key = row ? row.dataset.key : '';

			if ( ! key ) {
				return;
			}

			var text = ( gdcUiData.i18n && gdcUiData.i18n.confirmDelete ) || 'Delete this item?';
			window.gdcConfirm( text + ' ' + key, function () {
				btn.disabled = true;

				var body = new FormData();
				body.append( 'action', 'gdc_transient_delete' );
				body.append( '_ajax_nonce', gdcTransient.nonceDelete );
				body.append( 'key', key );

				fetch( gdcTransient.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( r ) { return r.json(); } )
					.then(
						function ( resp ) {
							if ( resp.success && row ) {
								row.style.transition = 'opacity 0.3s';
								row.style.opacity    = '0';
								setTimeout( function () { row.remove(); }, 320 );
								window.gdcToast( 'success', ( gdcUiData.i18n && gdcUiData.i18n.deleted ) || 'Deleted.' );
							} else {
								btn.disabled = false;
								window.gdcToast( 'error', ( gdcUiData.i18n && gdcUiData.i18n.error ) || 'Request failed.' );
							}
						}
					)
					.catch( function () { btn.disabled = false; } );
			} );
		}
	);

	// -------------------------------------------------------------------------
	// Transient viewer: purge expired
	// -------------------------------------------------------------------------

	var purgeBtn = document.getElementById( 'gdc-transient-purge' );
	if ( purgeBtn && typeof gdcTransient !== 'undefined' ) {
		purgeBtn.addEventListener(
			'click',
			function () {
				var text = ( gdcUiData.i18n && gdcUiData.i18n.confirmPurge ) || 'Delete all expired transients?';
				window.gdcConfirm( text, function () {
					purgeBtn.disabled = true;

					var body = new FormData();
					body.append( 'action', 'gdc_transient_purge' );
					body.append( '_ajax_nonce', gdcTransient.noncePurge );

					fetch( gdcTransient.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
						.then( function ( r ) { return r.json(); } )
						.then(
							function ( resp ) {
								if ( resp.success ) {
									window.gdcToastNext( 'success', ( gdcUiData.i18n && gdcUiData.i18n.cleared ) || 'Cleared.' );
									window.location.reload();
								} else {
									purgeBtn.disabled = false;
									window.gdcToast( 'error', ( gdcUiData.i18n && gdcUiData.i18n.error ) || 'Request failed.' );
								}
							}
						)
						.catch( function () { purgeBtn.disabled = false; } );
				} );
			}
		);
	}

	// -------------------------------------------------------------------------
	// Constants viewer: filter by name
	// -------------------------------------------------------------------------

	var constantsFilter = document.getElementById( 'gdc-constants-filter' );
	if ( constantsFilter ) {
		var constantGroups = document.querySelectorAll( '.gdc-constants-group' );

		var applyConstantsFilter = function () {
			var term = constantsFilter.value.trim().toLowerCase();

			constantGroups.forEach(
				function ( group ) {
					var rows = group.querySelectorAll( '.gdc-constant-row' );
					var visible = 0;

					rows.forEach(
						function ( row ) {
							var match = ! term || ( row.getAttribute( 'data-name' ) || '' ).indexOf( term ) !== -1;
							row.hidden = ! match;
							if ( match ) {
								visible++;
							}
						}
					);

					group.hidden = visible === 0;
					if ( term ) {
						group.open = visible > 0;
					} else {
						group.open = group.getAttribute( 'data-default-open' ) === '1';
					}
				}
			);
		};

		constantsFilter.addEventListener( 'input', applyConstantsFilter );
	}

	// -------------------------------------------------------------------------
	// Capture logs: toggle recording and clear the stored log (HTTP, cron runs)
	// -------------------------------------------------------------------------

	function bindLogCaptureControls( config ) {
		if ( ! config || ! config.data ) {
			return;
		}

		var toggle = document.getElementById( config.toggleId );
		var clear  = document.getElementById( config.clearId );

		if ( toggle ) {
			toggle.addEventListener(
				'click',
				function () {
					toggle.disabled = true;
					var isCapturing = toggle.dataset.capturing === '1';

					var body = new FormData();
					body.append( 'action', config.toggleAction );
					body.append( '_ajax_nonce', config.data.nonceToggle );
					body.append( 'enabled', isCapturing ? '0' : '1' );

					fetch( config.data.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
						.then( function ( r ) { return r.json(); } )
						.then(
							function ( resp ) {
								if ( resp.success ) {
									window.gdcToastNext( 'success', ( gdcUiData.i18n && gdcUiData.i18n.saved ) || 'Saved.' );
									window.location.reload();
								} else {
									toggle.disabled = false;
									window.gdcToast( 'error', ( gdcUiData.i18n && gdcUiData.i18n.error ) || 'Request failed.' );
								}
							}
						)
						.catch( function () { toggle.disabled = false; } );
				}
			);
		}

		if ( clear ) {
			clear.addEventListener(
				'click',
				function () {
					var text = config.data.confirmClear || ( gdcUiData.i18n && gdcUiData.i18n.confirmClear ) || 'Clear the captured log?';
					window.gdcConfirm( text, function () {
						clear.disabled = true;

						var body = new FormData();
						body.append( 'action', config.clearAction );
						body.append( '_ajax_nonce', config.data.nonceClear );

						fetch( config.data.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
							.then( function ( r ) { return r.json(); } )
							.then(
								function ( resp ) {
									if ( resp.success ) {
										window.gdcToastNext( 'success', ( gdcUiData.i18n && gdcUiData.i18n.cleared ) || 'Cleared.' );
										window.location.reload();
									} else {
										clear.disabled = false;
										window.gdcToast( 'error', ( gdcUiData.i18n && gdcUiData.i18n.error ) || 'Request failed.' );
									}
								}
							)
							.catch( function () { clear.disabled = false; } );
					} );
				}
			);
		}
	}

	bindLogCaptureControls( {
		toggleId: 'gdc-http-toggle',
		clearId: 'gdc-http-clear',
		toggleAction: 'gdc_http_log_toggle',
		clearAction: 'gdc_http_log_clear',
		data: typeof gdcHttp !== 'undefined' ? gdcHttp : null
	} );

	bindLogCaptureControls( {
		toggleId: 'gdc-cron-log-toggle',
		clearId: 'gdc-cron-log-clear',
		toggleAction: 'gdc_cron_log_toggle',
		clearAction: 'gdc_cron_log_clear',
		data: typeof gdcCronLog !== 'undefined' ? gdcCronLog : null
	} );
	// -------------------------------------------------------------------------
	// Fatal email: send test
	// -------------------------------------------------------------------------

	var fatalMailTest = document.getElementById( 'gdc-fatal-mail-test' );
	var fatalMail     = typeof gdcUiData !== 'undefined' ? gdcUiData.fatalMail : null;

	if ( fatalMailTest && fatalMail ) {
		fatalMailTest.addEventListener(
			'click',
			function () {
				fatalMailTest.disabled = true;

				var body = new FormData();
				body.append( 'action', 'gdc_fatal_mail_test' );
				body.append( '_ajax_nonce', fatalMail.nonce );

				fetch( fatalMail.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( response ) { return response.json(); } )
					.then(
						function ( resp ) {
							fatalMailTest.disabled = false;
							window.gdcToast(
								resp && resp.success ? 'success' : 'error',
								resp && resp.success
									? ( fatalMail.i18n.sent || 'Test email sent.' )
									: ( ( resp && resp.data && resp.data.message ) || fatalMail.i18n.error || 'Request failed.' )
							);
						}
					)
					.catch( function () {
						fatalMailTest.disabled = false;
						window.gdcToast( 'error', fatalMail.i18n.error || 'Request failed.' );
					} );
			}
		);
	}

	// -------------------------------------------------------------------------
	// Settings: unsaved changes guard
	// -------------------------------------------------------------------------

	var settingsForm = document.getElementById( 'gdc-settings-form' );
	if ( settingsForm ) {
		var dirtyLabel = document.querySelector( '[data-gdc-unsaved]' );
		var isDirty    = false;

		var setDirty = function ( value ) {
			isDirty = value;
			if ( dirtyLabel ) {
				dirtyLabel.hidden = ! value;
			}
		};

		settingsForm.addEventListener( 'input', function () { setDirty( true ); } );
		settingsForm.addEventListener( 'change', function () { setDirty( true ); } );
		settingsForm.addEventListener( 'submit', function () { setDirty( false ); } );

		window.addEventListener( 'beforeunload', function ( event ) {
			if ( ! isDirty ) {
				return;
			}
			event.preventDefault();
			event.returnValue = '';
		} );
	}

	// -------------------------------------------------------------------------
	// Constants: expand/collapse all and copy visible rows
	// -------------------------------------------------------------------------

	var constantsGroups = document.querySelectorAll( '.gdc-constants-group' );

	document.querySelectorAll( '[data-gdc-constants-expand]' ).forEach(
		function ( btn ) {
			btn.addEventListener( 'click', function () {
				constantsGroups.forEach( function ( group ) { group.open = true; } );
			} );
		}
	);

	document.querySelectorAll( '[data-gdc-constants-collapse]' ).forEach(
		function ( btn ) {
			btn.addEventListener( 'click', function () {
				constantsGroups.forEach( function ( group ) { group.open = false; } );
			} );
		}
	);

	document.querySelectorAll( '[data-gdc-constants-copy]' ).forEach(
		function ( btn ) {
			btn.addEventListener( 'click', function () {
				if ( ! navigator.clipboard ) {
					return;
				}

				var lines = [];

				constantsGroups.forEach(
					function ( group ) {
						if ( group.hidden ) {
							return;
						}

						var heading = group.querySelector( '.gdc-constant-group-heading' );
						lines.push( '# ' + ( heading ? heading.textContent.trim() : '' ) );

						group.querySelectorAll( '.gdc-constant-row' ).forEach(
							function ( row ) {
								if ( row.hidden ) {
									return;
								}
								var cells = row.querySelectorAll( 'td' );
								if ( cells.length < 2 ) {
									return;
								}
								lines.push( cells[ 0 ].textContent.trim() + ' = ' + cells[ 1 ].textContent.trim() );
							}
						);
					}
				);

				navigator.clipboard.writeText( lines.join( '\n' ) ).then( function () {
					window.gdcToast( 'success', ( gdcUiData.i18n && gdcUiData.i18n.copied ) || 'Copied.' );
				} );
			} );
		}
	);
	}()
);
