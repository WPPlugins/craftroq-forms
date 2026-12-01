/**
 * CraftRoq Forms: the CAPTCHA on login, registration, lost password, comment
 * and WooCommerce forms. Turns each .crforms-site-captcha placeholder into the
 * provider's widget. For reCAPTCHA v3 it keeps a fresh token in the form,
 * since tokens expire after two minutes.
 */
( function () {
	'use strict';

	var apis = {
		recaptcha_v2: function () {
			return window.grecaptcha && window.grecaptcha.render ? window.grecaptcha : null;
		},
		hcaptcha: function () {
			return window.hcaptcha || null;
		},
		turnstile: function () {
			return window.turnstile || null;
		},
	};

	function placeholders() {
		return Array.prototype.slice.call( document.querySelectorAll( '.crforms-site-captcha' ) );
	}

	function renderWidget( el ) {
		var getApi = apis[ el.dataset.provider ];
		var api = getApi && getApi();

		if ( ! api || el.dataset.widgetId !== undefined || ! el.isConnected ) {
			return;
		}

		var options = { sitekey: el.dataset.sitekey };
		if ( el.dataset.provider === 'turnstile' ) {
			options.size = el.dataset.size === 'compact' ? 'flexible' : 'normal';
		} else if ( el.dataset.size === 'compact' ) {
			options.size = 'compact';
		}

		el.dataset.widgetId = String( api.render( el, options ) );
	}

	function resetWidget( el ) {
		var getApi = apis[ el.dataset.provider ];
		var api = getApi && getApi();

		if ( api && api.reset && el.dataset.widgetId !== undefined ) {
			api.reset( el.dataset.provider === 'turnstile' ? el.dataset.widgetId : Number( el.dataset.widgetId ) );
		}
	}

	/* reCAPTCHA v3: a hidden field kept filled with a fresh token. */

	function v3Input( el ) {
		var input = el.querySelector( 'input[name="g-recaptcha-response"]' );
		if ( ! input ) {
			input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = 'g-recaptcha-response';
			el.appendChild( input );
		}
		return input;
	}

	function refreshV3( el ) {
		if ( ! window.grecaptcha || ! window.grecaptcha.execute ) {
			return Promise.resolve( '' );
		}

		return new Promise( function ( resolve ) {
			window.grecaptcha.ready( function () {
				window.grecaptcha.execute( el.dataset.sitekey, { action: el.dataset.action || 'login' } ).then( function ( token ) {
					v3Input( el ).value = token;
					resolve( token );
				}, function () {
					resolve( '' );
				} );
			} );
		} );
	}

	function setupV3( el ) {
		if ( el.dataset.ready ) {
			return;
		}
		el.dataset.ready = '1';
		refreshV3( el );
		setInterval( function () {
			if ( el.isConnected ) {
				refreshV3( el );
			}
		}, 90000 );

		// A form sent before the first token arrived waits for it, then is sent again with the same button.
		var form = el.closest( 'form' );
		if ( form && ! form.classList.contains( 'checkout' ) ) {
			form.addEventListener( 'submit', function ( event ) {
				// Wait for a token once. If it still can't be had (Google's script blocked or failed), send the form
				// anyway so the server can show its normal CAPTCHA error, instead of retrying forever.
				if ( v3Input( el ).value || form.dataset.crfWaited ) {
					delete form.dataset.crfWaited;
					return;
				}
				form.dataset.crfWaited = '1';
				event.preventDefault();
				var submitter = event.submitter;
				refreshV3( el ).then( function () {
					if ( form.requestSubmit ) {
						form.requestSubmit( submitter || undefined );
					} else {
						form.submit();
					}
				} );
			} );
		}
	}

	function renderAll() {
		placeholders().forEach( function ( el ) {
			if ( el.dataset.provider === 'recaptcha_v3' ) {
				setupV3( el );
			} else {
				renderWidget( el );
			}
		} );
	}

	// The provider scripts call window.crformsCaptchaReady once loaded. The form script may use it too.
	var previous = window.crformsCaptchaReady;
	window.crformsCaptchaReady = function () {
		if ( typeof previous === 'function' ) {
			previous();
		}
		renderAll();
	};

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', renderAll );
	} else {
		renderAll();
	}
	window.addEventListener( 'load', renderAll );

	// WooCommerce redraws the checkout's order review, widget included, and reports errors without a reload.
	if ( window.jQuery ) {
		window.jQuery( document.body ).on( 'updated_checkout', renderAll );
		window.jQuery( document.body ).on( 'checkout_error', function () {
			placeholders().forEach( function ( el ) {
				if ( el.dataset.provider === 'recaptcha_v3' ) {
					refreshV3( el );
				} else {
					resetWidget( el );
				}
			} );
		} );
	}
}() );
