/**
 * Nexcode Shield - client session monitor.
 *
 * Lightweight activity detection + warning dialog. The browser timer is only
 * for UX; the server enforces the authoritative idle deadline. This script
 * never stores tokens or credentials.
 */
( function () {
	'use strict';

	if ( typeof window.SAALSG === 'undefined' || ! window.SAALSG.enforced ) {
		return;
	}

	var cfg = window.SAALSG;
	var i18n = cfg.i18n || {};

	// Server-authoritative remaining seconds and the time we last synced.
	var serverRemaining = parseInt( cfg.remaining, 10 ) || cfg.timeout;
	var lastSync = Date.now();

	var dirty = false;          // genuine interaction since last ping
	var lastPing = 0;           // ms timestamp of last passive ping
	var warningOpen = false;
	var redirecting = false;

	var pingThrottle = ( cfg.pingThrottle || 60 ) * 1000;
	var pollEvery = ( cfg.pollEvery || 30 ) * 1000;

	// Optional cross-tab coordination (timestamps/flags only; never tokens).
	var channel = null;
	if ( cfg.multiTab && typeof window.BroadcastChannel !== 'undefined' ) {
		try {
			channel = new window.BroadcastChannel( 'saalsg_session' );
			channel.onmessage = function ( ev ) {
				if ( ! ev || ! ev.data ) {
					return;
				}
				if ( 'activity' === ev.data.type ) {
					// Another tab confirmed activity: optimistically resync.
					serverRemaining = cfg.timeout;
					lastSync = Date.now();
					hideWarning();
				} else if ( 'loggedout' === ev.data.type ) {
					doLogout( false );
				}
			};
		} catch ( e ) {
			channel = null;
		}
	}

	function localRemaining() {
		var elapsed = ( Date.now() - lastSync ) / 1000;
		return Math.max( 0, Math.round( serverRemaining - elapsed ) );
	}

	function request( action, extra ) {
		var body = 'action=' + encodeURIComponent( action ) + '&nonce=' + encodeURIComponent( cfg.nonce );
		if ( extra ) {
			body += extra;
		}
		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body
		} ).then( function ( r ) {
			return r.ok ? r.json() : Promise.reject( r.status );
		} );
	}

	function applyServer( data ) {
		if ( ! data || ! data.success || ! data.data ) {
			return;
		}
		var d = data.data;
		if ( false === d.enforced ) {
			return;
		}
		if ( typeof d.remaining !== 'undefined' && d.remaining !== null ) {
			serverRemaining = parseInt( d.remaining, 10 );
			lastSync = Date.now();
		}
		if ( d.expired ) {
			doLogout( true );
		}
	}

	// Passive activity ping: only on genuine interaction, throttled, and never
	// while the warning dialog is open (then an explicit action is required).
	function maybePing() {
		if ( warningOpen || redirecting ) {
			return;
		}
		var now = Date.now();
		if ( ! dirty || ( now - lastPing ) < pingThrottle ) {
			return;
		}
		dirty = false;
		lastPing = now;
		request( 'saalsg_ping' ).then( function ( data ) {
			applyServer( data );
			if ( channel && data && data.success && data.data && ! data.data.expired ) {
				channel.postMessage( { type: 'activity', at: Date.now() } );
			}
		} ).catch( function () { /* network error: ignore, next poll decides */ } );
	}

	function pollStatus() {
		if ( redirecting ) {
			return;
		}
		request( 'saalsg_status' ).then( applyServer ).catch( function () {} );
	}

	// "Stay logged in" sends a server-verified activity confirmation.
	function stayLoggedIn() {
		request( 'saalsg_ping', '&explicit=1' ).then( function ( data ) {
			applyServer( data );
			if ( data && data.success && data.data && data.data.expired ) {
				doLogout( true );
				return;
			}
			hideWarning();
			if ( channel ) {
				channel.postMessage( { type: 'activity', at: Date.now() } );
			}
		} ).catch( function () { /* leave dialog open on failure */ } );
	}

	function doLogout( broadcast ) {
		if ( redirecting ) {
			return;
		}
		redirecting = true;
		if ( broadcast && channel ) {
			channel.postMessage( { type: 'loggedout', at: Date.now() } );
		}
		window.location.href = cfg.loginUrl;
	}

	/* ---- Warning dialog ---- */
	var overlay = null;

	function buildDialog() {
		overlay = document.createElement( 'div' );
		overlay.id = 'saalsg-warning-overlay';
		overlay.setAttribute( 'role', 'alertdialog' );
		overlay.setAttribute( 'aria-modal', 'true' );
		overlay.innerHTML =
			'<div class="saalsg-dialog" role="document">' +
				'<h2 class="saalsg-dialog__title"></h2>' +
				'<p class="saalsg-dialog__body"></p>' +
				'<div class="saalsg-countdown">' +
					'<div class="saalsg-countdown__num">--</div>' +
					'<div class="saalsg-countdown__label"></div>' +
				'</div>' +
				'<div class="saalsg-dialog__btns">' +
					'<button type="button" class="button button-primary" data-saalsg="stay"></button>' +
					'<button type="button" class="button" data-saalsg="logout"></button>' +
				'</div>' +
			'</div>';

		overlay.querySelector( '.saalsg-dialog__title' ).textContent = i18n.title || 'Session about to expire';
		overlay.querySelector( '.saalsg-dialog__body' ).textContent = i18n.body || '';
		overlay.querySelector( '.saalsg-countdown__label' ).textContent = i18n.until || '';
		overlay.querySelector( '[data-saalsg="stay"]' ).textContent = i18n.stay || 'Stay logged in';
		overlay.querySelector( '[data-saalsg="logout"]' ).textContent = i18n.logout || 'Log out now';

		overlay.querySelector( '[data-saalsg="stay"]' ).addEventListener( 'click', stayLoggedIn );
		overlay.querySelector( '[data-saalsg="logout"]' ).addEventListener( 'click', function () { doLogout( true ); } );

		// Keyboard: Enter confirms "stay", Escape triggers logout.
		overlay.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) { doLogout( true ); }
		} );

		document.body.appendChild( overlay );
	}

	function showWarning() {
		if ( warningOpen ) {
			return;
		}
		warningOpen = true;
		if ( ! overlay ) {
			buildDialog();
		}
		overlay.style.display = 'flex';
		var stay = overlay.querySelector( '[data-saalsg="stay"]' );
		if ( stay ) { stay.focus(); }
	}

	function hideWarning() {
		warningOpen = false;
		if ( overlay ) {
			overlay.style.display = 'none';
		}
	}

	function updateCountdown( secs ) {
		if ( ! overlay ) {
			return;
		}
		var num = overlay.querySelector( '.saalsg-countdown__num' );
		var m = Math.floor( secs / 60 );
		var s = secs % 60;
		num.textContent = m + ':' + ( s < 10 ? '0' + s : s );
		if ( secs <= 30 ) {
			num.classList.add( 'is-urgent' );
		} else {
			num.classList.remove( 'is-urgent' );
		}
	}

	/* ---- Activity listeners (lightweight, throttled) ---- */
	var moveThrottle = 0;
	function onActivity() {
		var now = Date.now();
		if ( now - moveThrottle < 1000 ) {
			return;
		}
		moveThrottle = now;
		dirty = true;
	}
	[ 'keydown', 'mousedown', 'click', 'scroll', 'touchstart' ].forEach( function ( evt ) {
		window.addEventListener( evt, onActivity, { passive: true } );
	} );
	window.addEventListener( 'mousemove', onActivity, { passive: true } );

	/* ---- Main loop ---- */
	function tick() {
		var remaining = localRemaining();
		var warn = cfg.warnEnable ? cfg.warn : 0;

		if ( warn > 0 && remaining <= warn && remaining > 0 ) {
			showWarning();
			updateCountdown( remaining );
		} else if ( remaining > warn ) {
			hideWarning();
		}

		if ( remaining <= 0 ) {
			// Confirm with the server before redirecting (handles clock skew).
			pollStatus();
		} else {
			maybePing();
		}
	}

	setInterval( tick, 1000 );
	setInterval( pollStatus, pollEvery );

	// Initial sync shortly after load.
	setTimeout( pollStatus, 2000 );
}() );
