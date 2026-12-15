/**
 * GiftRocketWP setup wizard.
 *
 * Plain JavaScript, no dependencies. Data comes from wp_localize_script (wrswSetup).
 */
( function () {
	'use strict';

	var cfg  = window.wrswSetup || {};
	var i18n = cfg.i18n || {};
	var root = document.getElementById( 'wrsw' );

	if ( ! root ) {
		return;
	}

	var TOTAL    = 3;
	var STAGE_MS = 4200;
	var step     = 1;
	var guideTimer = null;
	var guideStage = 1;
	var samples    = cfg.samples || {};
	var type       = 'physical' === cfg.type && cfg.physical ? 'physical' : 'virtual';

	function $( sel, ctx ) {
		return ( ctx || root ).querySelector( sel );
	}

	function $$( sel, ctx ) {
		return Array.prototype.slice.call( ( ctx || root ).querySelectorAll( sel ) );
	}

	function wcActive() {
		return 'active' === root.getAttribute( 'data-wc' );
	}

	function post( action, extra ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( extra || {} ).forEach( function ( k ) {
			body.append( k, extra[ k ] );
		} );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json().catch( function () {
					return { success: false, data: { message: i18n.error } };
				} );
			} );
	}

	function setLoading( btn, on, label ) {
		if ( ! btn ) {
			return;
		}
		var span = btn.querySelector( 'span' );
		if ( on ) {
			btn.dataset.label = span ? span.textContent : '';
			btn.classList.add( 'is-loading' );
			btn.disabled = true;
			if ( span && label ) {
				span.textContent = label;
			}
		} else {
			btn.classList.remove( 'is-loading' );
			btn.disabled = false;
			if ( span && btn.dataset.label ) {
				span.textContent = btn.dataset.label;
			}
		}
	}

	/* ---------- Steps ---------- */

	function canLeave( n ) {
		// Every step after the first needs WooCommerce.
		return n <= 1 || wcActive();
	}

	function go( n ) {
		n = Math.max( 1, Math.min( TOTAL, n ) );
		if ( ! canLeave( n ) ) {
			n = 1;
		}
		step = n;
		root.setAttribute( 'data-step', String( n ) );

		$$( '[data-panel]' ).forEach( function ( p ) {
			p.hidden = String( n ) !== p.getAttribute( 'data-panel' );
		} );

		$$( '.wrsw-step' ).forEach( function ( b ) {
			var s = parseInt( b.getAttribute( 'data-goto' ), 10 );
			b.classList.toggle( 'is-active', s === n );
			b.classList.toggle( 'is-done', s < n );
			b.disabled = s > 1 && ! wcActive();
			if ( s === n ) {
				b.setAttribute( 'aria-current', 'step' );
			} else {
				b.removeAttribute( 'aria-current' );
			}
		} );

		updateFooter();

		if ( 2 === n && 'yes' === root.getAttribute( 'data-sample' ) ) {
			startGuide();
		} else {
			stopGuide();
		}

		try {
			var url = new URL( window.location.href );
			url.searchParams.set( 'wrsw_step', String( n ) );
			window.history.replaceState( null, '', url.toString() );
		} catch ( e ) {}
	}

	function updateFooter() {
		var prev   = $( '[data-action="prev"]' );
		var next   = $( '[data-action="next"]' );
		var finish = $( '[data-action="finish"]' );
		var skip   = $( '.wrsw-footer [data-action="skip"]' );
		var hint   = $( '[data-hint]' );
		var hasSample = 'yes' === root.getAttribute( 'data-sample' );

		prev.style.visibility = 1 === step ? 'hidden' : 'visible';
		next.hidden   = step === TOTAL || ( 2 === step && ! hasSample );
		finish.hidden = step !== TOTAL;
		skip.hidden   = ! ( 2 === step && ! hasSample );

		var blocked = 1 === step && ! wcActive();
		next.disabled = blocked;
		next.classList.toggle( 'is-disabled', blocked );
		hint.hidden = ! blocked;
	}

	/* ---------- WooCommerce ---------- */

	function installWoo( btn ) {
		var err = $( '[data-wc-error]' );
		err.hidden = true;
		var state = root.getAttribute( 'data-wc' );
		setLoading( btn, true, 'missing' === state ? i18n.installing : i18n.activating );

		post( 'wallregi_wizard_woocommerce' ).then( function ( res ) {
			if ( res && res.success ) {
				var span = btn.querySelector( 'span' );
				if ( span ) {
					span.textContent = i18n.reloading;
				}
				var url = new URL( cfg.pageUrl );
				url.searchParams.set( 'wrsw_step', '1' );
				window.location.href = url.toString();
				return;
			}
			setLoading( btn, false );
			showError( err, res );
		} ).catch( function () {
			setLoading( btn, false );
			showError( err, null );
		} );
	}

	function showError( el, res ) {
		var data = ( res && res.data ) || {};
		el.textContent = data.message || i18n.error;
		if ( data.manual ) {
			var a = document.createElement( 'a' );
			a.href = data.manual;
			a.textContent = ' ' + ( i18n.manual || 'Install it manually' ) + ' →';
			el.appendChild( document.createTextNode( ' ' ) );
			el.appendChild( a );
		}
		el.hidden = false;
	}

	/* ---------- Sample gift card ---------- */

	// Show the sample of the selected type (virtual or physical), or the "create" view when it does not exist yet.
	function showSample() {
		var data = samples[ type ] || null;
		root.setAttribute( 'data-sample', data ? 'yes' : 'no' );
		if ( ! data ) {
			return;
		}
		var title = $( '[data-sample-title]' );
		if ( title ) {
			title.textContent = data.title || '';
		}
		$$( '[data-sample-view]' ).forEach( function ( a ) {
			a.href = data.view;
		} );
		$$( '[data-sample-edit]' ).forEach( function ( a ) {
			a.href = data.edit;
		} );
	}

	function setType( t ) {
		type = 'physical' === t && cfg.physical ? 'physical' : 'virtual';
		root.setAttribute( 'data-type', type );
		$$( '[data-types] input[name="wrsw_type"]' ).forEach( function ( input ) {
			input.checked = input.value === type;
		} );
		var err = $( '[data-sample-error]' );
		if ( err ) {
			err.hidden = true;
		}
		showSample();
		updateFooter();
		if ( 2 === step && samples[ type ] ) {
			guideStage = 1;
			startGuide();
		} else {
			stopGuide();
		}
	}

	function createSample( btn ) {
		var err = $( '[data-sample-error]' );
		var forType = type;
		err.hidden = true;
		setLoading( btn, true, i18n.creating );

		post( 'wallregi_wizard_sample', { type: forType } ).then( function ( res ) {
			setLoading( btn, false );
			if ( res && res.success ) {
				samples[ forType ] = res.data;
				setType( forType );
				return;
			}
			showError( err, res );
		} ).catch( function () {
			setLoading( btn, false );
			showError( err, null );
		} );
	}

	/* ---------- Visual guide ---------- */

	function placeCursor( mock, stage ) {
		var cursor = $( '.wrsw-cursor', mock );
		var target = null;
		$$( '[data-hl="' + stage + '"]', mock ).some( function ( el ) {
			if ( el.offsetParent !== null ) {
				target = el;
				return true;
			}
			return false;
		} );
		if ( ! cursor || ! target ) {
			return;
		}
		var m = mock.getBoundingClientRect();
		var t = target.getBoundingClientRect();
		var x = t.left - m.left + Math.min( t.width * 0.6, t.width - 14 );
		var y = t.top - m.top + t.height * 0.55;
		cursor.style.transform = 'translate(' + Math.round( x ) + 'px,' + Math.round( y ) + 'px)';
	}

	function setStage( n ) {
		var mock = $( '[data-mock]' );
		if ( ! mock ) {
			return;
		}
		guideStage = n;
		mock.setAttribute( 'data-stage', String( n ) );
		mock.style.setProperty( '--wrsw-stage-ms', STAGE_MS + 'ms' );

		$$( '[data-guide-steps] li' ).forEach( function ( li ) {
			li.classList.toggle( 'is-active', String( n ) === li.getAttribute( 'data-stage' ) );
		} );

		$$( '.wrsw-mock__progress i' ).forEach( function ( bar ) {
			var p = parseInt( bar.getAttribute( 'data-p' ), 10 );
			bar.classList.remove( 'is-active' );
			bar.classList.toggle( 'is-done', p < n );
			if ( p === n ) {
				void bar.offsetWidth; // Restart the animation.
				bar.classList.add( 'is-active' );
			}
		} );

		window.requestAnimationFrame( function () {
			placeCursor( mock, n );
		} );
	}

	function startGuide() {
		stopGuide();
		var mock = $( '[data-mock]' );
		if ( mock ) {
			mock.classList.remove( 'is-paused' );
		}
		setStage( guideStage || 1 );
		guideTimer = window.setInterval( function () {
			setStage( guideStage >= 4 ? 1 : guideStage + 1 );
		}, STAGE_MS );
	}

	function stopGuide() {
		if ( guideTimer ) {
			window.clearInterval( guideTimer );
			guideTimer = null;
		}
	}

	/* ---------- Finish ---------- */

	function openModal() {
		var modal = $( '[data-modal]' );
		var colors = [ '#750EF4', '#A78BFA', '#22C55E', '#FBBF24', '#38BDF8', '#F472B6' ];

		$$( '.wrsw-confetti i', modal ).forEach( function ( piece, i ) {
			var angle = ( Math.PI * 2 * i ) / 28 + Math.random() * 0.4;
			var dist  = 140 + Math.random() * 180;
			piece.style.setProperty( '--c', colors[ i % colors.length ] );
			piece.style.setProperty( '--x', Math.round( Math.cos( angle ) * dist ) + 'px' );
			piece.style.setProperty( '--y', Math.round( Math.sin( angle ) * dist * 0.75 + 120 ) + 'px' );
			piece.style.setProperty( '--r', Math.round( 360 + Math.random() * 540 ) + 'deg' );
			piece.style.setProperty( '--d', ( Math.random() * 0.25 ).toFixed( 2 ) + 's' );
			piece.style.width  = ( 6 + Math.random() * 5 ).toFixed( 0 ) + 'px';
			piece.style.height = ( 8 + Math.random() * 8 ).toFixed( 0 ) + 'px';
		} );

		modal.hidden = false;
		modal.classList.remove( 'is-open' );
		void modal.offsetWidth;
		modal.classList.add( 'is-open' );
		var focus = $( '.wrsw-modal__card', modal );
		if ( focus ) {
			focus.focus();
		}
	}

	function closeModal() {
		var modal = $( '[data-modal]' );
		modal.hidden = true;
		modal.classList.remove( 'is-open' );
	}

	function finish( btn ) {
		setLoading( btn, true, i18n.finishing );
		post( 'wallregi_wizard_finish' ).then( function () {
			setLoading( btn, false );
			openModal();
		} ).catch( function () {
			setLoading( btn, false );
			openModal();
		} );
	}

	/* ---------- Events ---------- */

	root.addEventListener( 'click', function ( e ) {
		var gotoBtn = e.target.closest( '[data-goto]' );
		if ( gotoBtn && root.contains( gotoBtn ) ) {
			go( parseInt( gotoBtn.getAttribute( 'data-goto' ), 10 ) );
			return;
		}

		var stageLi = e.target.closest( '[data-guide-steps] li' );
		if ( stageLi ) {
			setStage( parseInt( stageLi.getAttribute( 'data-stage' ), 10 ) );
			startGuide();
			return;
		}

		var el = e.target.closest( '[data-action]' );
		if ( ! el || ! root.contains( el ) ) {
			return;
		}

		switch ( el.getAttribute( 'data-action' ) ) {
			case 'wc':
				installWoo( el );
				break;
			case 'next':
			case 'skip':
				if ( ! el.disabled ) {
					go( step + 1 );
				}
				break;
			case 'prev':
				go( step - 1 );
				break;
			case 'sample':
				createSample( el );
				break;
			case 'finish':
				finish( el );
				break;
			case 'close':
				closeModal();
				break;
		}
	} );

	root.addEventListener( 'change', function ( e ) {
		if ( e.target && 'wrsw_type' === e.target.name && ! e.target.disabled ) {
			setType( e.target.value );
		}
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! $( '[data-modal]' ).hidden ) {
			closeModal();
		}
	} );

	var mockEl = $( '[data-mock]' );
	if ( mockEl ) {
		mockEl.addEventListener( 'mouseenter', function () {
			stopGuide();
			mockEl.classList.add( 'is-paused' );
		} );
		mockEl.addEventListener( 'mouseleave', function () {
			if ( 2 === step && 'yes' === root.getAttribute( 'data-sample' ) ) {
				startGuide();
			}
		} );
	}

	window.addEventListener( 'resize', function () {
		if ( mockEl && 2 === step ) {
			placeCursor( mockEl, guideStage );
		}
	} );

	/* ---------- Start ---------- */

	if ( cfg.wc ) {
		root.setAttribute( 'data-wc', cfg.wc );
	}
	setType( type );
	go( parseInt( cfg.step, 10 ) || 1 );
}() );
