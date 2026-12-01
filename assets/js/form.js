/**
 * CraftRoq Forms front-end: validation, AJAX submission, multi-step forms, file
 * drop zones, signature pads and range sliders.
 *
 * Forms work without this script; it adds submission without a page reload,
 * inline errors and the interactive fields. Add-ons can use window.CRForms
 * and the crforms:* events dispatched on each form element.
 */
( function () {
	'use strict';

	var config = window.crformsConfig || { ajaxUrl: '', i18n: {} };
	var i18n = config.i18n || {};
	var CRForms = ( window.CRForms = window.CRForms || {} );
	var reduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var EASE = 'cubic-bezier(0.2, 0.8, 0.2, 1)';

	function all( root, selector ) {
		return Array.prototype.slice.call( root.querySelectorAll( selector ) );
	}

	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var index = 0;
		return String( text ).replace( /%(\d\$)?[sd]/g, function ( match, position ) {
			var i = position ? parseInt( position, 10 ) - 1 : index++;
			return args[ i ] !== undefined ? args[ i ] : match;
		} );
	}

	function dispatch( target, name, detail, cancelable ) {
		var event = new CustomEvent( 'crforms:' + name, {
			bubbles: true,
			cancelable: !! cancelable,
			detail: detail || {},
		} );
		return target.dispatchEvent( event );
	}

	function animate( el, keyframes, options ) {
		if ( reduceMotion || ! el || ! el.animate ) {
			return { finished: Promise.resolve() };
		}
		return el.animate( keyframes, Object.assign( { duration: 260, easing: EASE }, options || {} ) );
	}

	function scrollToEl( el, block ) {
		if ( el && el.scrollIntoView ) {
			el.scrollIntoView( { behavior: reduceMotion ? 'auto' : 'smooth', block: block || 'center' } );
		}
	}

	/* =========================================================
	 * Errors
	 * ======================================================= */

	function controls( field ) {
		return all( field, 'input, select, textarea' ).filter( function ( input ) {
			return input.type !== 'hidden' && ! input.disabled;
		} );
	}

	function errorElement( field ) {
		return field.querySelector( '.crforms-error' );
	}

	function setError( field, message, shake ) {
		var error = errorElement( field );
		var already = field.classList.contains( 'has-error' ) && error && error.textContent === message;
		field.classList.add( 'has-error' );

		if ( error && ! already ) {
			error.textContent = message;
			error.hidden = false;
			// Restart the slide-in.
			error.style.animation = 'none';
			void error.offsetWidth;
			error.style.animation = '';
		}

		if ( shake && ! reduceMotion ) {
			field.classList.remove( 'is-shaking' );
			void field.offsetWidth;
			field.classList.add( 'is-shaking' );
			setTimeout( function () {
				field.classList.remove( 'is-shaking' );
			}, 450 );
		}

		markError( field, error, true );
	}

	function clearError( field ) {
		var error = errorElement( field );
		field.classList.remove( 'has-error' );

		if ( error ) {
			error.textContent = '';
			error.hidden = true;
		}

		markError( field, error, false );
	}

	/**
	 * Sets or removes the invalid state and the link to the error message. A grouped
	 * field's fieldset is described as a whole, as Renderer::field() outputs it.
	 */
	function markError( field, error, on ) {
		var inputs = controls( field );
		var fieldset = field.tagName === 'FIELDSET';

		( fieldset ? inputs.concat( field ) : inputs ).forEach( function ( el ) {
			if ( on ) {
				el.setAttribute( 'aria-invalid', 'true' );
			} else {
				el.removeAttribute( 'aria-invalid' );
			}
		} );

		if ( ! error ) {
			return;
		}

		( fieldset ? [ field ] : inputs ).forEach( function ( el ) {
			var ids = ( el.getAttribute( 'aria-describedby' ) || '' ).split( ' ' ).filter( function ( id ) {
				return id && id !== error.id;
			} );
			if ( on ) {
				ids.push( error.id );
			}
			if ( ids.length ) {
				el.setAttribute( 'aria-describedby', ids.join( ' ' ) );
			} else {
				el.removeAttribute( 'aria-describedby' );
			}
		} );
	}

	function requiredMessage() {
		return i18n.required || 'This field is required.';
	}

	/* =========================================================
	 * Validation
	 * ======================================================= */

	function isActive( field ) {
		return ! field.hidden && ! field.closest( '[hidden]' ) && ! field.classList.contains( 'crforms-is-hidden' );
	}

	/**
	 * Validates one field wrapper. Returns true when valid.
	 */
	function validateField( field, shake ) {
		if ( ! isActive( field ) ) {
			clearError( field );
			return true;
		}

		var inputs = controls( field );
		var message = '';

		// Checkbox groups: browsers cannot express "at least one".
		if ( field.classList.contains( 'is-required' ) && field.tagName === 'FIELDSET' ) {
			var boxes = inputs.filter( function ( input ) {
				return input.type === 'checkbox' || input.type === 'radio';
			} );
			if ( boxes.length && ! boxes.some( function ( input ) { return input.checked; } ) ) {
				message = requiredMessage();
			}
		}

		if ( ! message ) {
			for ( var i = 0; i < inputs.length; i++ ) {
				// Visitors often leave out the scheme ("example.com"); the server adds it too.
				if ( inputs[ i ].type === 'url' && inputs[ i ].value && ! /^[a-z][a-z0-9+.\-]*:\/\//i.test( inputs[ i ].value.trim() ) ) {
					inputs[ i ].value = 'https://' + inputs[ i ].value.trim();
				}
				if ( inputs[ i ].willValidate && ! inputs[ i ].checkValidity() ) {
					message = inputs[ i ].validity.valueMissing ? ( i18n.required || inputs[ i ].validationMessage ) : inputs[ i ].validationMessage;
					break;
				}
			}
		}

		var detail = { field: field, message: message };
		dispatch( field, 'validatefield', detail );
		message = detail.message;

		if ( message ) {
			setError( field, message, shake );
			return false;
		}

		clearError( field );
		return true;
	}

	/**
	 * Validates every field inside a container. Returns the first invalid field, or null.
	 */
	function validateFields( container, shake ) {
		var first = null;

		all( container, '.crforms-field' ).forEach( function ( field ) {
			if ( ! validateField( field, shake !== false ) && ! first ) {
				first = field;
			}
		} );

		return first;
	}

	function focusField( field ) {
		var input = controls( field )[ 0 ];
		if ( input ) {
			input.focus( { preventScroll: true } );
		}
		scrollToEl( field );
	}

	/** Built-in checks the browser cannot make itself. */
	document.addEventListener( 'crforms:validatefield', function ( event ) {
		var detail = event.detail;
		var field = detail.field;

		if ( detail.message ) {
			return;
		}

		if ( field.dataset.type === 'signature' && field.classList.contains( 'is-required' ) ) {
			var data = field.querySelector( '.crforms-signature__data' );
			if ( data && ! data.value ) {
				detail.message = requiredMessage();
			}
		}

		// Repeater rows left empty are dropped, so a required cell only counts in a row with content,
		// and a required repeater needs its minimum number of filled rows. Same rules as the server.
		if ( field.dataset.type === 'repeater' ) {
			var box = field.querySelector( '.crforms-repeater' );
			var filled = 0;
			all( field, '.crforms-repeater__rows > .crforms-repeater__row' ).forEach( function ( row ) {
				var cells = all( row, 'input, select' );
				if ( detail.message || ! cells.some( function ( cell ) { return cell.value.trim() !== ''; } ) ) {
					return;
				}
				filled++;
				if ( cells.some( function ( cell ) { return cell.dataset.required && cell.value.trim() === ''; } ) ) {
					detail.message = requiredMessage();
				}
			} );
			var min = box ? parseInt( box.dataset.min, 10 ) || 1 : 1;
			if ( ! detail.message && field.classList.contains( 'is-required' ) && filled < min ) {
				detail.message = requiredMessage();
			}
		}

		// Same rules as Phone::validate(), Url::validate() and Product::validate().
		if ( field.dataset.type === 'phone' ) {
			var tel = field.querySelector( 'input[type=tel]' );
			var number = tel ? tel.value.trim() : '';
			var digits = number.replace( /\D/g, '' ).length;
			if ( number && ( ! /^[0-9+().\-\s]+$/.test( number ) || digits < 5 || digits > 20 ) ) {
				detail.message = i18n.phone || 'Please enter a valid phone number.';
			}
		}

		if ( field.dataset.type === 'url' ) {
			var link = field.querySelector( 'input[type=url]' );
			if ( link && link.value.trim() ) {
				var url = null;
				try {
					url = new URL( link.value.trim() );
				} catch ( e ) {}
				if ( ! url || ! /^https?:$/.test( url.protocol ) || url.hostname.indexOf( '.' ) === -1 ) {
					detail.message = i18n.url || 'Please enter a valid URL.';
				}
			}
		}

		if ( field.dataset.type === 'product' ) {
			var amount = field.querySelector( '.crforms-product[data-kind="user"] input[type=number]' );
			if ( amount && amount.value !== '' && ! ( parseFloat( amount.value ) > 0 ) ) {
				detail.message = i18n.amount || 'Please enter an amount.';
			}
		}

		if ( field.dataset.type === 'file' ) {
			var input = field.querySelector( 'input[type=file]' );
			if ( ! input || input.disabled ) {
				return;
			}
			detail.message = fileProblem( input, Array.prototype.slice.call( input.files || [] ) );
		}
	} );

	/* =========================================================
	 * Messages
	 * ======================================================= */

	function messageElement( form ) {
		var wrap = form.closest( '.crforms-wrap' );
		return wrap ? wrap.querySelector( '.crforms-message' ) : null;
	}

	function showMessage( form, html, type, isHtml, big ) {
		var box = messageElement( form );
		if ( ! box ) {
			return;
		}

		box.className = 'crforms-message crforms-message--' + type + ( big ? ' is-big' : '' );
		if ( isHtml ) {
			box.innerHTML = html;
		} else {
			box.textContent = html;
		}
		box.hidden = false;
		box.setAttribute( 'tabindex', '-1' );
		// Replay the entrance animation for repeated messages.
		box.style.animation = 'none';
		void box.offsetWidth;
		box.style.animation = '';
	}

	function hideMessage( form ) {
		var box = messageElement( form );
		if ( box ) {
			box.hidden = true;
			box.textContent = '';
		}
	}

	/* =========================================================
	 * Field visibility (used by conditional logic)
	 * ======================================================= */

	/**
	 * Shows or hides a field wrapper, disabling its inputs while hidden so
	 * they are neither validated nor sent.
	 */
	function setFieldHidden( wrap, hidden, animateIt ) {
		var want = hidden ? '1' : '0';
		if ( wrap.dataset.crWantHidden === want ) {
			return false;
		}
		wrap.dataset.crWantHidden = want;

		all( wrap, 'input, select, textarea, button' ).forEach( function ( input ) {
			if ( hidden ) {
				if ( ! input.disabled ) {
					input.disabled = true;
					input.dataset.crHiddenDisabled = '1';
				}
			} else if ( input.dataset.crHiddenDisabled ) {
				input.disabled = false;
				delete input.dataset.crHiddenDisabled;
			}
		} );

		if ( hidden ) {
			clearError( wrap );
		}

		if ( ! animateIt || reduceMotion || ! wrap.animate ) {
			wrap.classList.toggle( 'crforms-is-hidden', hidden );
			return true;
		}

		if ( hidden ) {
			var height = wrap.offsetHeight;
			wrap.style.overflow = 'hidden';
			animate( wrap, [ { opacity: 1, height: height + 'px' }, { opacity: 0, height: '0px' } ], { duration: 240 } ).finished.then( function () {
				wrap.style.overflow = '';
				// It may have been shown again while the animation ran.
				if ( wrap.dataset.crWantHidden === '1' ) {
					wrap.classList.add( 'crforms-is-hidden' );
				}
			} );
		} else {
			wrap.classList.remove( 'crforms-is-hidden' );
			var target = wrap.offsetHeight;
			wrap.style.overflow = 'hidden';
			animate( wrap, [ { opacity: 0, height: '0px', transform: 'translateY(-6px)' }, { opacity: 1, height: target + 'px', transform: 'none' } ], { duration: 300 } ).finished.then( function () {
				wrap.style.overflow = '';
			} );
		}
		return true;
	}

	/* =========================================================
	 * CAPTCHA
	 * ======================================================= */

	var captchaApis = {
		recaptcha_v2: function () { return window.grecaptcha; },
		hcaptcha: function () { return window.hcaptcha; },
		turnstile: function () { return window.turnstile; },
	};

	function renderCaptchas() {
		all( document, '.crforms-captcha' ).forEach( function ( el ) {
			var getApi = captchaApis[ el.dataset.provider ];
			var api = getApi && getApi();
			if ( ! api || el.dataset.widgetId !== undefined ) {
				return;
			}
			el.dataset.widgetId = String( api.render( el, { sitekey: el.dataset.sitekey } ) );
		} );
	}

	// The site CAPTCHA script (login and comment forms) may use the same callback.
	var previousCaptchaReady = window.crformsCaptchaReady;
	window.crformsCaptchaReady = function () {
		if ( typeof previousCaptchaReady === 'function' ) {
			previousCaptchaReady();
		}
		renderCaptchas();
	};

	function resetCaptcha( form ) {
		var el = form.querySelector( '.crforms-captcha' );
		if ( ! el || el.dataset.widgetId === undefined ) {
			return;
		}
		var getApi = captchaApis[ el.dataset.provider ];
		var api = getApi && getApi();
		if ( api && api.reset ) {
			api.reset( el.dataset.provider === 'turnstile' ? el.dataset.widgetId : Number( el.dataset.widgetId ) );
		}
	}

	function captchaToken( form ) {
		var el = form.querySelector( '.crforms-captcha[data-provider="recaptcha_v3"]' );

		if ( ! el || ! window.grecaptcha || ! window.grecaptcha.execute ) {
			return Promise.resolve( '' );
		}

		return new Promise( function ( resolve ) {
			window.grecaptcha.ready( function () {
				window.grecaptcha.execute( el.dataset.sitekey, { action: 'submit' } ).then( resolve, function () {
					resolve( '' );
				} );
			} );
		} );
	}

	/* =========================================================
	 * File drop zones
	 * ======================================================= */

	function sizeLabel( bytes ) {
		if ( bytes < 1024 ) {
			return bytes + ' B';
		}
		if ( bytes < 1048576 ) {
			return Math.round( bytes / 1024 ) + ' KB';
		}
		return ( bytes / 1048576 ).toFixed( 1 ).replace( /\.0$/, '' ) + ' MB';
	}

	function fileProblem( input, files ) {
		var maxSize = parseInt( input.dataset.maxSize, 10 ) || 0;
		var maxFiles = parseInt( input.dataset.maxFiles, 10 ) || 1;
		var accept = ( input.getAttribute( 'accept' ) || '' ).split( ',' ).filter( Boolean );

		if ( files.length > maxFiles ) {
			return format( i18n.tooMany || 'Please choose no more than %d files.', maxFiles );
		}

		for ( var i = 0; i < files.length; i++ ) {
			var ext = '.' + files[ i ].name.split( '.' ).pop().toLowerCase();
			if ( accept.length && accept.indexOf( ext ) === -1 ) {
				return i18n.wrongType || 'This file type is not allowed.';
			}
			if ( maxSize && files[ i ].size > maxSize ) {
				return format( i18n.tooLarge || 'This file is larger than %s.', sizeLabel( maxSize ) );
			}
		}

		return '';
	}

	function setupDropzone( wrap ) {
		var zone = wrap.querySelector( '.crforms-dropzone' );
		var input = wrap.querySelector( 'input[type=file]' );
		var list = wrap.querySelector( '.crforms-file-list' );
		var field = wrap.closest( '.crforms-field' );

		if ( ! zone || ! input || ! list ) {
			return;
		}

		function setFiles( files ) {
			if ( window.DataTransfer ) {
				var dt = new DataTransfer();
				files.forEach( function ( file ) {
					dt.items.add( file );
				} );
				input.files = dt.files;
			}
			draw();
			if ( field ) {
				validateField( field, false );
			}
		}

		function draw() {
			list.textContent = '';
			Array.prototype.forEach.call( input.files || [], function ( file, index ) {
				var item = document.createElement( 'li' );
				item.className = 'crforms-file-item';

				var icon = document.createElement( 'span' );
				icon.className = 'crforms-file-item__icon';
				icon.setAttribute( 'aria-hidden', 'true' );
				icon.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>';

				var name = document.createElement( 'span' );
				name.className = 'crforms-file-item__name';
				name.textContent = file.name;

				var size = document.createElement( 'span' );
				size.className = 'crforms-file-item__size';
				size.textContent = sizeLabel( file.size );

				item.appendChild( icon );
				item.appendChild( name );
				item.appendChild( size );

				if ( window.DataTransfer ) {
					var remove = document.createElement( 'button' );
					remove.type = 'button';
					remove.className = 'crforms-file-item__remove';
					remove.setAttribute( 'aria-label', ( i18n.remove || 'Remove file' ) + ': ' + file.name );
					remove.textContent = '×';
					remove.addEventListener( 'click', function () {
						animate( item, [ { opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateX(10px)' } ], { duration: 180, fill: 'forwards' } ).finished.then( function () {
							var files = Array.prototype.slice.call( input.files );
							files.splice( index, 1 );
							setFiles( files );
							input.focus();
						} );
					} );
					item.appendChild( remove );
				}

				list.appendChild( item );
			} );
		}

		[ 'dragenter', 'dragover' ].forEach( function ( type ) {
			zone.addEventListener( type, function ( event ) {
				event.preventDefault();
				zone.classList.add( 'is-over' );
			} );
		} );

		[ 'dragleave', 'dragend', 'drop' ].forEach( function ( type ) {
			zone.addEventListener( type, function ( event ) {
				if ( type === 'dragleave' && zone.contains( event.relatedTarget ) ) {
					return;
				}
				zone.classList.remove( 'is-over' );
			} );
		} );

		zone.addEventListener( 'drop', function ( event ) {
			event.preventDefault();
			var dropped = Array.prototype.slice.call( event.dataTransfer.files || [] );
			if ( ! dropped.length ) {
				return;
			}
			var keep = input.multiple ? Array.prototype.slice.call( input.files || [] ).concat( dropped ) : dropped.slice( 0, 1 );
			setFiles( keep );
		} );

		input.addEventListener( 'change', function () {
			draw();
			if ( field ) {
				validateField( field, false );
			}
		} );
		input.form.addEventListener( 'crforms:reset', function () {
			list.textContent = '';
		} );
	}

	/* =========================================================
	 * Signature pads
	 * ======================================================= */

	// Handwriting fonts most systems have, for a name typed instead of drawn.
	var SCRIPT_FONT = "'Segoe Script', 'Bradley Hand', 'Snell Roundhand', 'Brush Script MT', cursive";

	function setupSignature( wrap ) {
		var canvas = wrap.querySelector( 'canvas' );
		var input = wrap.querySelector( '.crforms-signature__data' );
		var clear = wrap.querySelector( '.crforms-signature__clear' );
		var typeBox = wrap.nextElementSibling && wrap.nextElementSibling.classList.contains( 'crforms-signature__type' ) ? wrap.nextElementSibling : null;
		var typed = typeBox ? typeBox.querySelector( 'input' ) : null;
		var ctx = canvas.getContext( '2d' );
		var drawing = false;
		var last = null;
		var lastWidth = 2.4;
		var size = { width: canvas.width, height: canvas.height, key: '' };

		// A canvas that is not shown yet (a later step, a field hidden by logic) has no size:
		// it is sized once it shows, or at the latest when the visitor starts drawing.
		function resize() {
			var ratio = window.devicePixelRatio || 1;
			var width = canvas.offsetWidth;
			var height = canvas.offsetHeight;
			var key = width + 'x' + height + '@' + ratio;
			if ( ! width || ! height || key === size.key ) {
				return;
			}
			var saved = input.value;
			size = { width: width, height: height, key: key };
			canvas.width = width * ratio;
			canvas.height = height * ratio;
			ctx.setTransform( ratio, 0, 0, ratio, 0, 0 );
			ctx.lineCap = 'round';
			ctx.lineJoin = 'round';
			ctx.strokeStyle = getComputedStyle( wrap ).color || '#0f172a';
			ctx.fillStyle = ctx.strokeStyle;
			if ( saved ) {
				var img = new Image();
				img.onload = function () {
					// Skip if a typed name or a clear replaced it meanwhile.
					if ( input.value === saved ) {
						ctx.drawImage( img, 0, 0, width, height );
					}
				};
				img.src = saved;
			}
		}

		function point( event ) {
			var rect = canvas.getBoundingClientRect();
			return { x: event.clientX - rect.left, y: event.clientY - rect.top, t: Date.now() };
		}

		/** Writes the typed name on the signature line and stores it as a drawing would be. */
		function drawName() {
			var name = typed.value.trim();
			resize();
			ctx.clearRect( 0, 0, canvas.width, canvas.height );

			if ( ! name ) {
				input.value = '';
				wrap.classList.remove( 'has-signature' );
				return;
			}

			var fontSize = Math.round( size.height * 0.36 );
			ctx.font = fontSize + 'px ' + SCRIPT_FONT;
			var fit = ( size.width - 36 ) / ctx.measureText( name ).width;
			if ( fit < 1 ) {
				ctx.font = Math.max( 10, Math.floor( fontSize * fit ) ) + 'px ' + SCRIPT_FONT;
			}
			ctx.fillStyle = getComputedStyle( wrap ).color || '#0f172a';
			ctx.textBaseline = 'alphabetic';
			ctx.fillText( name, 18, size.height * 0.72 - 6 );
			input.value = canvas.toDataURL( 'image/png' );
			wrap.classList.add( 'has-signature' );
		}

		canvas.addEventListener( 'pointerdown', function ( event ) {
			event.preventDefault();
			resize();
			// Drawing replaces a typed name.
			if ( typed && typed.value ) {
				typed.value = '';
				ctx.clearRect( 0, 0, canvas.width, canvas.height );
			}
			drawing = true;
			last = point( event );
			canvas.setPointerCapture( event.pointerId );
			wrap.classList.add( 'is-signing', 'has-signature' );
			ctx.beginPath();
			ctx.arc( last.x, last.y, 1.2, 0, Math.PI * 2 );
			ctx.fill();
		} );

		canvas.addEventListener( 'pointermove', function ( event ) {
			if ( ! drawing ) {
				return;
			}
			var p = point( event );
			// Faster strokes draw thinner lines, like real ink.
			var speed = Math.hypot( p.x - last.x, p.y - last.y ) / Math.max( 1, p.t - last.t );
			var width = Math.max( 1.2, Math.min( 3.2, 3.4 - speed * 0.9 ) );
			lastWidth = lastWidth * 0.6 + width * 0.4;
			ctx.lineWidth = lastWidth;
			ctx.beginPath();
			ctx.moveTo( last.x, last.y );
			ctx.lineTo( p.x, p.y );
			ctx.stroke();
			last = p;
		} );

		function end() {
			if ( ! drawing ) {
				return;
			}
			drawing = false;
			wrap.classList.remove( 'is-signing' );
			input.value = canvas.toDataURL( 'image/png' );
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			var field = wrap.closest( '.crforms-field' );
			if ( field && field.classList.contains( 'has-error' ) ) {
				validateField( field, false );
			}
		}

		canvas.addEventListener( 'pointerup', end );
		canvas.addEventListener( 'pointercancel', end );

		clear.addEventListener( 'click', function () {
			ctx.clearRect( 0, 0, canvas.width, canvas.height );
			input.value = '';
			if ( typed ) {
				typed.value = '';
			}
			wrap.classList.remove( 'has-signature' );
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );

		if ( typed ) {
			typeBox.hidden = false;
			// The form's own input listener re-checks the field afterwards.
			typed.addEventListener( 'input', function () {
				drawName();
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
		}

		wrap.closest( 'form' ).addEventListener( 'crforms:reset', function () {
			clear.click();
		} );

		resize();
		window.addEventListener( 'resize', resize );
		if ( window.ResizeObserver ) {
			new ResizeObserver( function () {
				resize();
			} ).observe( canvas );
		}
	}

	/* =========================================================
	 * Date limits
	 * ======================================================= */

	/** Sets a "today" limit from the visitor's date (the page may be cached) and drops crossed limits, as the server does. */
	function setupDate( input ) {
		var now = new Date();
		var local = now.getFullYear() + '-' + ( '0' + ( now.getMonth() + 1 ) ).slice( -2 ) + '-' + ( '0' + now.getDate() ).slice( -2 );
		// The server checks against the site's date (data-today), which can be a day off the visitor's
		// across timezones: take the stricter of the two so the browser never accepts a date the server
		// refuses. A site date further off than a day comes from a cached page and is ignored.
		var site = input.dataset.today || local;
		if ( Math.abs( Date.parse( site ) - Date.parse( local ) ) > 86400000 || isNaN( Date.parse( site ) ) ) {
			site = local;
		}

		if ( input.dataset.min === 'today' ) {
			input.min = site > local ? site : local;
		}
		if ( input.dataset.max === 'today' ) {
			input.max = site < local ? site : local;
		}
		if ( input.min && input.max && input.min > input.max ) {
			input.removeAttribute( 'min' );
			input.removeAttribute( 'max' );
		}
	}

	/* =========================================================
	 * Range sliders
	 * ======================================================= */

	function setupRange( wrap ) {
		var input = wrap.querySelector( 'input[type=range]' );
		var output = wrap.querySelector( 'output' );
		var timer;
		var update = function ( bump ) {
			output.textContent = ( output.dataset.prefix || '' ) + input.value + ( output.dataset.suffix || '' );
			var min = parseFloat( input.min ) || 0;
			var max = parseFloat( input.max ) || 100;
			input.style.setProperty( '--crforms-range-fill', ( ( input.value - min ) / ( max - min || 1 ) * 100 ) + '%' );
			if ( bump ) {
				output.classList.add( 'is-bumping' );
				clearTimeout( timer );
				timer = setTimeout( function () {
					output.classList.remove( 'is-bumping' );
				}, 120 );
			}
		};
		input.addEventListener( 'input', function () {
			update( true );
		} );
		wrap.closest( 'form' ).addEventListener( 'crforms:reset', function () {
			setTimeout( update );
		} );
		update( false );
	}

	/* =========================================================
	 * Calculations, products and totals
	 * Mirrors Formula.php and Calculations.php on the server.
	 * ======================================================= */

	function tokenize( formula ) {
		var tokens = [];
		var re = /\s+|\{field:(\d+)\}|(\d+\.?\d*|\.\d+)|([a-z]+)|([+\-*/%(),])/gi;
		var match;
		var last = 0;
		while ( ( match = re.exec( formula ) ) !== null ) {
			if ( match.index !== last ) {
				throw new Error( 'syntax' );
			}
			last = re.lastIndex;
			if ( match[ 1 ] ) {
				tokens.push( [ 'ref', match[ 1 ] ] );
			} else if ( match[ 2 ] ) {
				tokens.push( [ 'num', match[ 2 ] ] );
			} else if ( match[ 3 ] ) {
				tokens.push( [ 'name', match[ 3 ].toLowerCase() ] );
			} else if ( match[ 4 ] ) {
				tokens.push( [ 'op', match[ 4 ] ] );
			}
		}
		if ( last !== formula.length ) {
			throw new Error( 'syntax' );
		}
		return tokens;
	}

	function evaluate( formula, resolve ) {
		var tokens;
		var pos = 0;

		function peek() { return tokens[ pos ]; }
		function accept( op ) {
			var t = tokens[ pos ];
			if ( t && t[ 0 ] === 'op' && t[ 1 ] === op ) {
				pos++;
				return true;
			}
			return false;
		}
		function expect( op ) {
			if ( ! accept( op ) ) {
				throw new Error( 'syntax' );
			}
		}
		function expr() {
			var v = term();
			for ( ;; ) {
				if ( accept( '+' ) ) { v += term(); } else if ( accept( '-' ) ) { v -= term(); } else { return v; }
			}
		}
		function term() {
			var v = factor();
			var d;
			for ( ;; ) {
				if ( accept( '*' ) ) {
					v *= factor();
				} else if ( accept( '/' ) ) {
					d = factor();
					v = d === 0 ? 0 : v / d;
				} else if ( accept( '%' ) ) {
					d = factor();
					v = d === 0 ? 0 : v % d;
				} else {
					return v;
				}
			}
		}
		function factor() {
			if ( accept( '-' ) ) { return -factor(); }
			if ( accept( '+' ) ) { return factor(); }
			return primary();
		}
		function primary() {
			var t = peek();
			if ( ! t ) { throw new Error( 'syntax' ); }
			if ( t[ 0 ] === 'num' ) { pos++; return parseFloat( t[ 1 ] ); }
			if ( t[ 0 ] === 'ref' ) { pos++; return resolve( parseInt( t[ 1 ], 10 ) ) || 0; }
			if ( t[ 0 ] === 'name' ) {
				pos++;
				expect( '(' );
				var args = [ expr() ];
				while ( accept( ',' ) ) { args.push( expr() ); }
				expect( ')' );
				return call( t[ 1 ], args );
			}
			if ( accept( '(' ) ) {
				var v = expr();
				expect( ')' );
				return v;
			}
			throw new Error( 'syntax' );
		}
		function call( name, args ) {
			switch ( name ) {
				case 'round':
					var p = Math.pow( 10, Math.max( 0, Math.min( 10, parseInt( args[ 1 ] || 0, 10 ) ) ) );
					return Math.round( args[ 0 ] * p ) / p;
				case 'ceil': return Math.ceil( args[ 0 ] );
				case 'floor': return Math.floor( args[ 0 ] );
				case 'abs': return Math.abs( args[ 0 ] );
				case 'min': return Math.min.apply( null, args );
				case 'max': return Math.max.apply( null, args );
				case 'sqrt': return args[ 0 ] < 0 ? 0 : Math.sqrt( args[ 0 ] );
				case 'pow': return Math.pow( args[ 0 ], args.length > 1 ? args[ 1 ] : 1 );
			}
			throw new Error( 'syntax' );
		}

		try {
			tokens = tokenize( formula || '' );
			if ( ! tokens.length ) {
				return 0;
			}
			var value = expr();
			if ( pos !== tokens.length ) {
				return 0;
			}
			return isFinite( value ) ? value : 0;
		} catch ( e ) {
			return 0;
		}
	}

	function roundTo( value, decimals ) {
		var p = Math.pow( 10, decimals );
		return Math.round( value * p ) / p;
	}

	function money( amount ) {
		var c = config.currency || { symbol: '$', decimals: 2, after: false };
		var number = new Intl.NumberFormat( undefined, { minimumFractionDigits: c.decimals, maximumFractionDigits: c.decimals } ).format( amount );
		return c.after ? number + c.symbol : c.symbol + number;
	}

	function productTotal( wrap ) {
		var box = wrap.querySelector( '.crforms-product' );
		if ( ! box ) {
			return 0;
		}
		var kind = box.dataset.kind;
		var price = 0;

		if ( kind === 'single' ) {
			var tag = box.querySelector( '[data-price]' );
			price = tag ? parseFloat( tag.dataset.price ) : 0;
		} else if ( kind === 'radio' ) {
			var checked = box.querySelector( 'input[type=radio]:checked' );
			price = checked ? parseFloat( checked.dataset.price ) : 0;
		} else if ( kind === 'select' ) {
			var select = box.querySelector( 'select' );
			var option = select && select.options[ select.selectedIndex ];
			price = option && option.dataset.price ? parseFloat( option.dataset.price ) : 0;
		} else {
			var amount = box.querySelector( 'input[type=number]' );
			price = amount ? parseFloat( amount.value ) || 0 : 0;
		}

		var qtyInput = box.querySelector( '.crforms-product__quantity' );
		var qty = qtyInput ? Math.max( 0, parseInt( qtyInput.value, 10 ) || 0 ) : 1;
		var decimals = currencyDecimals();

		return roundTo( price * qty, decimals );
	}

	// 0 is a valid value (JPY, KRW), so no `|| 2` fallback.
	function currencyDecimals() {
		var decimals = ( config.currency || {} ).decimals;
		return typeof decimals === 'number' ? decimals : 2;
	}

	// Same rule as PHP's is_numeric(), so live totals match the ones the server stores.
	function strictNumber( value ) {
		value = String( value ).trim().replace( ',', '.' );
		return /^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i.test( value ) ? parseFloat( value ) : NaN;
	}

	// Mirrors Calculations::number(): a single value, or a list of checked choices / selected
	// options added up. Fields made of several text inputs (address, name, repeater) count as 0.
	function inputNumber( wrap ) {
		var sum = 0;
		var texts = 0;
		all( wrap, 'input, select' ).forEach( function ( input ) {
			if ( input.disabled || input.type === 'hidden' || input.type === 'file' ) {
				return;
			}
			if ( ( input.type === 'checkbox' || input.type === 'radio' ) && ! input.checked ) {
				return;
			}
			if ( input.tagName === 'SELECT' ) {
				Array.prototype.forEach.call( input.selectedOptions || [], function ( option ) {
					var n = strictNumber( option.value );
					if ( ! isNaN( n ) ) {
						sum += n;
					}
				} );
				return;
			}
			if ( input.type !== 'checkbox' && input.type !== 'radio' ) {
				texts++;
			}
			var n = strictNumber( input.value );
			if ( ! isNaN( n ) ) {
				sum += n;
			}
		} );
		return texts > 1 ? 0 : sum;
	}

	function recalculate( form ) {
		var calcs = all( form, '.crforms-field--calculation, .crforms-field--total' );
		if ( ! calcs.length ) {
			return;
		}

		var wraps = {};
		all( form, '.crforms-field[data-field-id]' ).forEach( function ( wrap ) {
			wraps[ wrap.dataset.fieldId ] = wrap;
		} );

		var cache = {};
		var visiting = {};
		var decimals = currencyDecimals();

		function hidden( wrap ) {
			return wrap.classList.contains( 'crforms-is-hidden' ) || wrap.dataset.crWantHidden === '1';
		}

		function resolve( id ) {
			if ( cache[ id ] !== undefined ) {
				return cache[ id ];
			}
			var wrap = wraps[ id ];
			if ( ! wrap ) {
				// Hidden fields have no wrapper; the server counts their value, so count it here too.
				var bare = form.querySelector( 'input[type=hidden][name="crforms[' + parseInt( id, 10 ) + ']"]' );
				var n = bare ? strictNumber( bare.value ) : NaN;
				return isNaN( n ) ? 0 : n;
			}
			if ( hidden( wrap ) || visiting[ id ] ) {
				return 0;
			}
			visiting[ id ] = true;
			var type = wrap.dataset.type;
			var value = 0;

			if ( type === 'calculation' ) {
				var out = wrap.querySelector( '.crforms-calc__value' );
				value = evaluate( out.dataset.formula, resolve );
				value = out.dataset.format === 'currency' ? roundTo( value, decimals ) : roundTo( value, parseInt( out.dataset.decimals, 10 ) || 0 );
			} else if ( type === 'total' ) {
				Object.keys( wraps ).forEach( function ( other ) {
					var w = wraps[ other ];
					if ( hidden( w ) ) {
						return;
					}
					if ( w.dataset.type === 'product' ) {
						value += resolve( other );
					} else if ( w.dataset.type === 'calculation' && w.querySelector( '.crforms-calc__value[data-total]' ) ) {
						value += resolve( other );
					}
				} );
				value = roundTo( Math.max( 0, value ), decimals );
			} else if ( type === 'product' ) {
				value = productTotal( wrap );
			} else {
				value = inputNumber( wrap );
			}

			delete visiting[ id ];
			cache[ id ] = value;
			return value;
		}

		calcs.forEach( function ( wrap ) {
			var value = resolve( wrap.dataset.fieldId );
			var out = wrap.querySelector( 'output' );
			var text;

			if ( wrap.dataset.type === 'total' || out.dataset.format === 'currency' ) {
				text = money( value );
			} else {
				var d = parseInt( out.dataset.decimals, 10 ) || 0;
				text = ( out.dataset.prefix || '' ) + new Intl.NumberFormat( undefined, { minimumFractionDigits: d, maximumFractionDigits: d } ).format( value ) + ( out.dataset.suffix || '' );
			}

			if ( out.textContent !== text ) {
				out.textContent = text;
				out.classList.remove( 'is-changed' );
				void out.offsetWidth;
				out.classList.add( 'is-changed' );
			}
		} );
	}

	/* =========================================================
	 * Repeater rows
	 * ======================================================= */

	function setupRepeater( box ) {
		var rows = box.querySelector( '.crforms-repeater__rows' );
		var add = box.querySelector( '.crforms-repeater__add' );
		var template = box.querySelector( '.crforms-repeater__template' );
		var min = parseInt( box.dataset.min, 10 ) || 1;
		var max = parseInt( box.dataset.max, 10 ) || 10;
		var counter = rows.children.length;

		function update() {
			var count = rows.children.length;
			add.hidden = count >= max;
			all( rows, '.crforms-repeater__remove' ).forEach( function ( button ) {
				button.hidden = count <= min;
			} );
		}

		add.addEventListener( 'click', function () {
			if ( rows.children.length >= max ) {
				return;
			}
			var html = template.innerHTML.replace( /__INDEX__/g, String( counter++ ) );
			var holder = document.createElement( 'div' );
			holder.innerHTML = html;
			var row = holder.firstElementChild;
			rows.appendChild( row );
			animate( row, [ { opacity: 0, transform: 'translateY(-8px)' }, { opacity: 1, transform: 'none' } ], { duration: 280 } );
			var first = row.querySelector( 'input, select' );
			if ( first ) {
				first.focus();
			}
			update();
		} );

		rows.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '.crforms-repeater__remove' );
			if ( ! button || rows.children.length <= min ) {
				return;
			}
			var row = button.closest( '.crforms-repeater__row' );
			animate( row, [ { opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateX(12px)' } ], { duration: 200, fill: 'forwards' } ).finished.then( function () {
				row.remove();
				update();
				add.focus();
				box.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
		} );

		box.closest( 'form' ).addEventListener( 'crforms:reset', function () {
			while ( rows.children.length > min ) {
				rows.lastElementChild.remove();
			}
			update();
		} );

		update();
	}

	/* =========================================================
	 * Multi-step forms
	 * ======================================================= */

	function setupSteps( form ) {
		var container = form.querySelector( '.crforms-fields' );
		var breaks = container ? all( container, ':scope > .crforms-field--page_break' ) : [];

		if ( ! breaks.length ) {
			return;
		}

		var style = form.dataset.progressStyle || 'bar';
		var steps = [];
		var step = { el: document.createElement( 'div' ), title: form.dataset.firstTitle || '' };

		Array.prototype.slice.call( container.children ).forEach( function ( child ) {
			if ( child.classList.contains( 'crforms-field--page_break' ) ) {
				var marker = child.querySelector( '.crforms-page-break' );
				step.next = marker ? marker.dataset.next : '';
				steps.push( step );
				step = { el: document.createElement( 'div' ), title: marker ? marker.dataset.title : '', prev: marker ? marker.dataset.prev : '' };
				child.remove();
				return;
			}
			step.el.appendChild( child );
		} );
		steps.push( step );

		var submitWrap = form.querySelector( '.crforms-submit-wrap' );
		var current = 0;

		steps.forEach( function ( s, index ) {
			s.el.className = 'crforms-step';
			s.el.dataset.step = String( index );
			s.el.setAttribute( 'role', 'group' );
			s.el.setAttribute( 'aria-label', s.title || format( i18n.step || 'Step %1$d of %2$d', index + 1, steps.length ) );
			container.appendChild( s.el );

			var nav = document.createElement( 'div' );
			nav.className = 'crforms-step-nav';

			if ( index > 0 ) {
				var prev = document.createElement( 'button' );
				prev.type = 'button';
				prev.className = 'crforms-prev';
				prev.textContent = s.prev || i18n.previous || 'Previous';
				prev.addEventListener( 'click', function () {
					go( index - 1, true );
				} );
				nav.appendChild( prev );
			}

			if ( index < steps.length - 1 ) {
				var next = document.createElement( 'button' );
				next.type = 'button';
				next.className = 'crforms-next';
				next.textContent = s.next || i18n.next || 'Next';
				next.addEventListener( 'click', advance );
				nav.appendChild( next );
				s.el.appendChild( nav );
			} else if ( submitWrap && nav.firstChild ) {
				submitWrap.insertBefore( nav.firstChild, submitWrap.firstChild );
			}
		} );

		var progress = document.createElement( 'div' );
		progress.className = 'crforms-progress crforms-progress--' + style;
		if ( style !== 'none' ) {
			form.insertBefore( progress, form.firstChild );
		}

		var bar = null;
		var fill = null;
		var text = null;
		var list = null;

		if ( style === 'steps' ) {
			list = document.createElement( 'ol' );
			list.className = 'crforms-progress__steps';
			steps.forEach( function ( s, index ) {
				var item = document.createElement( 'li' );
				item.textContent = s.title || String( index + 1 );
				list.appendChild( item );
			} );
			progress.appendChild( list );
		} else {
			text = document.createElement( 'div' );
			text.className = 'crforms-progress__text';
			bar = document.createElement( 'div' );
			bar.className = 'crforms-progress__bar';
			bar.setAttribute( 'role', 'progressbar' );
			bar.setAttribute( 'aria-valuemin', '1' );
			bar.setAttribute( 'aria-valuemax', String( steps.length ) );
			fill = document.createElement( 'span' );
			bar.appendChild( fill );
			progress.appendChild( text );
			progress.appendChild( bar );
		}

		function renderProgress() {
			var label = format( i18n.step || 'Step %1$d of %2$d', current + 1, steps.length );

			if ( list ) {
				all( list, 'li' ).forEach( function ( item, index ) {
					item.className = index < current ? 'is-done' : ( index === current ? 'is-current' : '' );
					if ( index === current ) {
						item.setAttribute( 'aria-current', 'step' );
					} else {
						item.removeAttribute( 'aria-current' );
					}
				} );
			} else if ( bar ) {
				text.textContent = '';
				var left = document.createElement( 'span' );
				left.textContent = steps[ current ].title || '';
				var right = document.createElement( 'span' );
				right.textContent = label;
				text.appendChild( left );
				text.appendChild( right );
				bar.setAttribute( 'aria-valuenow', String( current + 1 ) );
				bar.setAttribute( 'aria-valuetext', label );
				fill.style.width = ( ( current + 1 ) / steps.length * 100 ) + '%';
			}
		}

		function go( index, focus ) {
			var target = Math.max( 0, Math.min( steps.length - 1, index ) );
			var direction = target >= current ? 'next' : 'prev';
			current = target;

			steps.forEach( function ( s, i ) {
				s.el.hidden = i !== current;
				s.el.classList.remove( 'is-entering-next', 'is-entering-prev' );
			} );

			if ( focus && ! reduceMotion ) {
				void steps[ current ].el.offsetWidth;
				steps[ current ].el.classList.add( 'is-entering-' + direction );
			}

			if ( submitWrap ) {
				submitWrap.hidden = current !== steps.length - 1;
			}
			renderProgress();

			if ( focus ) {
				var first = all( steps[ current ].el, 'input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea:not([disabled])' )[ 0 ];
				if ( first ) {
					first.focus( { preventScroll: true } );
				}
				var top = form.closest( '.crforms-wrap' ) || form;
				if ( top.getBoundingClientRect().top < 0 ) {
					scrollToEl( top, 'start' );
				}
			}
			dispatch( form, 'step', { step: current, total: steps.length } );
		}

		function advance() {
			var invalid = validateFields( steps[ current ].el );
			if ( invalid ) {
				focusField( invalid );
				return;
			}
			go( current + 1, true );
		}

		form.addEventListener( 'crforms:beforesubmit', function ( event ) {
			if ( current < steps.length - 1 ) {
				event.preventDefault();
				advance();
			}
		} );

		form.addEventListener( 'crforms:error', function ( event ) {
			var field = event.detail && event.detail.firstField;
			var stepEl = field && field.closest( '.crforms-step' );
			if ( stepEl && parseInt( stepEl.dataset.step, 10 ) !== current ) {
				go( parseInt( stepEl.dataset.step, 10 ), false );
				focusField( field );
			}
		} );

		form.addEventListener( 'crforms:reset', function () {
			go( 0, false );
		} );

		form.classList.add( 'crforms-is-multistep' );
		go( 0, false );
	}

	/* =========================================================
	 * Submission
	 * ======================================================= */

	function setBusy( form, busy ) {
		var button = form.querySelector( '.crforms-submit' );
		form.classList.toggle( 'is-submitting', busy );
		form.setAttribute( 'aria-busy', busy ? 'true' : 'false' );

		if ( ! button ) {
			return;
		}
		if ( busy ) {
			button.dataset.label = button.textContent;
			button.textContent = form.dataset.progress || button.textContent;
			button.disabled = true;
		} else {
			button.textContent = button.dataset.label || button.textContent;
			button.disabled = false;
		}
	}

	function handleSuccess( form, data ) {
		dispatch( form, 'success', data );

		if ( data.redirect ) {
			window.location.href = data.redirect;
			return;
		}

		resetCaptcha( form );

		if ( ! data.hideForm ) {
			showMessage( form, data.message || '', 'success', true, false );
			form.reset();
			all( form, '.crforms-field' ).forEach( clearError );
			dispatch( form, 'reset' );
			var box = messageElement( form );
			if ( box ) {
				box.focus( { preventScroll: true } );
				scrollToEl( box );
			}
			return;
		}

		// Collapse the form, then reveal the confirmation in its place.
		var height = form.offsetHeight;
		form.classList.add( 'is-leaving' );
		animate( form, [ { opacity: 1, height: height + 'px' }, { opacity: 0, height: '0px' } ], { duration: 380 } ).finished.then( function () {
			form.hidden = true;
			showMessage( form, data.message || '', 'success', true, true );
			var message = messageElement( form );
			if ( message ) {
				message.focus( { preventScroll: true } );
				scrollToEl( message );
			}
		} );
	}

	function handleResponse( form, data ) {
		if ( data && data.success ) {
			handleSuccess( form, data );
			return;
		}

		var token = data && data.token && form.querySelector( 'input[name="crforms_ts"]' );
		if ( token ) {
			token.value = data.token;
		}

		var errors = ( data && data.errors ) || {};
		var first = null;

		Object.keys( errors ).forEach( function ( id ) {
			var field = form.querySelector( '.crforms-field[data-field-id="' + id + '"]' );
			if ( field ) {
				setError( field, errors[ id ], true );
				first = first || field;
			}
		} );

		showMessage( form, ( data && data.message ) || i18n.error || 'Error', 'error', false );
		dispatch( form, 'error', { response: data, firstField: first } );
		resetCaptcha( form );

		if ( first ) {
			focusField( first );
		} else {
			scrollToEl( messageElement( form ) );
		}
	}

	function submit( form ) {
		if ( form.classList.contains( 'is-submitting' ) ) {
			return;
		}

		hideMessage( form );

		var invalid = validateFields( form );
		if ( invalid ) {
			showMessage( form, i18n.fix || 'Please correct the highlighted fields.', 'error', false );
			dispatch( form, 'error', { firstField: invalid } );
			focusField( invalid );
			return;
		}

		setBusy( form, true );

		// The server refuses forms sent within config.minSeconds of being shown, to stop bots.
		// A quick visitor (say, with autofill) waits out the rest behind the spinner instead.
		var wait = ( ( config.minSeconds || 0 ) + 0.25 ) * 1000 - ( Date.now() - form.crformsShownAt );

		// Taken now, so what is sent is what was just checked, even if the visitor edits while waiting.
		var data = new FormData( form );

		new Promise( function ( resolve ) {
			setTimeout( resolve, Math.max( 0, wait ) );
		} ).then( function () {
			return captchaToken( form );
		} ).then( function ( token ) {
			data.append( 'action', 'crforms_submit' );
			data.set( 'crforms_page_url', window.location.href );
			if ( token ) {
				data.set( 'g-recaptcha-response', token );
			}

			return request( data );
		} ).then( function ( data ) {
			setBusy( form, false );
			handleResponse( form, data );
		} ).catch( function () {
			setBusy( form, false );
			showMessage( form, i18n.error || 'Something went wrong. Please try again.', 'error', false );
			resetCaptcha( form );
		} );
	}

	/* =========================================================
	 * Save and continue later
	 * ======================================================= */

	/** Posts form data to admin-ajax.php and reads the JSON reply. */
	function request( data ) {
		return fetch( config.ajaxUrl, {
			method: 'POST',
			body: data,
			credentials: 'same-origin',
			headers: { Accept: 'application/json' },
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	function post( fields ) {
		var data = new FormData();
		Object.keys( fields ).forEach( function ( key ) {
			data.append( key, fields[ key ] );
		} );

		return request( data );
	}

	/** The form's answers as name/value pairs. Files and signatures are left out. */
	function draftPairs( form ) {
		var pairs = [];

		Array.prototype.forEach.call( form.elements, function ( el ) {
			if ( ! el.name || el.name.indexOf( 'crforms[' ) !== 0 || el.disabled || el.type === 'file' || el.classList.contains( 'crforms-signature__data' ) || el.closest( '.crforms-repeater__template' ) ) {
				return;
			}
			if ( ( el.type === 'checkbox' || el.type === 'radio' ) && ! el.checked ) {
				return;
			}
			if ( el.tagName === 'SELECT' && el.multiple ) {
				Array.prototype.forEach.call( el.selectedOptions, function ( option ) {
					pairs.push( [ el.name, option.value ] );
				} );
				return;
			}
			pairs.push( [ el.name, el.value ] );
		} );

		return pairs;
	}

	/** Adds repeater rows until each repeater has as many rows as the saved answers, and maps their row numbers. */
	function prepareRepeaters( form, pairs ) {
		var map = {};
		var focused = document.activeElement;
		var scrollY = window.scrollY;

		all( form, '.crforms-repeater' ).forEach( function ( box ) {
			var field = box.closest( '.crforms-field' );
			var id = field ? field.dataset.fieldId : '';
			var rows = box.querySelector( '.crforms-repeater__rows' );
			var add = box.querySelector( '.crforms-repeater__add' );
			var prefix = 'crforms[' + id + '][';
			var saved = [];

			pairs.forEach( function ( pair ) {
				if ( pair[ 0 ].indexOf( prefix ) === 0 ) {
					var index = pair[ 0 ].slice( prefix.length ).split( ']' )[ 0 ];
					if ( saved.indexOf( index ) === -1 ) {
						saved.push( index );
					}
				}
			} );

			while ( add && rows.children.length < saved.length && ! add.hidden ) {
				add.click();
			}

			saved.forEach( function ( index, position ) {
				var row = rows.children[ position ];
				if ( row ) {
					map[ prefix + index + ']' ] = prefix + row.dataset.index + ']';
				}
			} );
		} );

		// Adding a row focuses it; put focus and scroll back where the visitor left them.
		if ( focused !== document.activeElement ) {
			if ( focused && focused !== document.body && focused.focus ) {
				focused.focus( { preventScroll: true } );
			} else if ( document.activeElement && form.contains( document.activeElement ) ) {
				document.activeElement.blur();
			}
		}
		window.scrollTo( window.scrollX, scrollY );

		return map;
	}

	function restoreDraft( form, pairs ) {
		var map = prepareRepeaters( form, pairs );
		var touched = [];

		// The draft lists every box that was ticked, so start from none: a pre-selected
		// choice the visitor had cleared must stay cleared.
		all( form, 'input[type=checkbox], select[multiple] option' ).forEach( function ( el ) {
			if ( ! el.closest( '.crforms-repeater__template' ) ) {
				el[ el.tagName === 'OPTION' ? 'selected' : 'checked' ] = false;
			}
		} );

		pairs.forEach( function ( pair ) {
			var name = pair[ 0 ];
			Object.keys( map ).forEach( function ( from ) {
				if ( name.indexOf( from ) === 0 ) {
					name = map[ from ] + name.slice( from.length );
				}
			} );

			all( form, '[name="' + ( window.CSS && CSS.escape ? CSS.escape( name ) : name ) + '"]' ).forEach( function ( el ) {
				if ( el.closest( '.crforms-repeater__template' ) || el.type === 'file' ) {
					return;
				}
				if ( el.type === 'checkbox' || el.type === 'radio' ) {
					if ( el.value === pair[ 1 ] ) {
						el.checked = true;
					}
				} else if ( el.tagName === 'SELECT' && el.multiple ) {
					Array.prototype.forEach.call( el.options, function ( option ) {
						if ( option.value === pair[ 1 ] ) {
							option.selected = true;
						}
					} );
				} else {
					el.value = pair[ 1 ];
				}
				if ( touched.indexOf( el ) === -1 ) {
					touched.push( el );
				}
			} );
		} );

		touched.forEach( function ( el ) {
			el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
	}

	/** Remembers the resume token in the form, so sending it deletes the draft. */
	function setResumeToken( form, token ) {
		var input = form.querySelector( 'input[name="crforms_resume"]' );
		if ( ! input ) {
			input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = 'crforms_resume';
			form.appendChild( input );
		}
		input.value = token;
	}

	function resumeToken( form ) {
		var input = form.querySelector( 'input[name="crforms_resume"]' );
		return input ? input.value : '';
	}

	function pageUrl() {
		var url = new URL( window.location.href );
		url.searchParams.delete( config.resumeArg || 'crforms_resume' );
		url.hash = '';
		return url.toString();
	}

	function el( tag, attrs, text ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			node.setAttribute( key, attrs[ key ] );
		} );
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function showSavePanel( form, panel, data ) {
		var id = form.closest( '.crforms-wrap' ).id + '-save';
		panel.textContent = '';
		panel.appendChild( el( 'p', { class: 'crforms-save-panel__message' }, data.message || '' ) );

		var linkRow = el( 'div', { class: 'crforms-save-panel__row' } );
		linkRow.appendChild( el( 'label', { class: 'crforms-sr-only', for: id + '-link' }, i18n.linkLabel || 'Your private link' ) );
		var link = el( 'input', { type: 'text', id: id + '-link', class: 'crforms-save-panel__link', readonly: 'readonly' } );
		link.value = data.url;
		var copy = el( 'button', { type: 'button', class: 'crforms-save-panel__button' }, i18n.copy || 'Copy link' );
		copy.addEventListener( 'click', function () {
			link.select();
			var done = function () {
				copy.textContent = i18n.copied || 'Copied!';
				setTimeout( function () {
					copy.textContent = i18n.copy || 'Copy link';
				}, 2000 );
			};
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( data.url ).then( done, function () {} );
			} else {
				document.execCommand( 'copy' );
				done();
			}
		} );
		linkRow.appendChild( link );
		linkRow.appendChild( copy );
		panel.appendChild( linkRow );

		var emailRow = el( 'div', { class: 'crforms-save-panel__row' } );
		emailRow.appendChild( el( 'label', { class: 'crforms-save-panel__label', for: id + '-email' }, i18n.emailMe || 'Email me the link' ) );
		var email = el( 'input', { type: 'email', id: id + '-email', class: 'crforms-save-panel__email', autocomplete: 'email', placeholder: i18n.emailLabel || 'Your email address' } );
		var send = el( 'button', { type: 'button', class: 'crforms-save-panel__button' }, i18n.send || 'Send' );
		var status = el( 'p', { class: 'crforms-save-panel__status', role: 'status', 'aria-live': 'polite' } );
		send.addEventListener( 'click', function () {
			if ( ! email.value || ! email.checkValidity() ) {
				email.focus();
				return;
			}
			send.disabled = true;
			post( { action: 'crforms_draft_email', form_id: form.dataset.formId, token: data.token, email: email.value } ).then( function ( reply ) {
				status.textContent = reply.message || '';
				status.classList.toggle( 'is-error', ! reply.success );
				send.disabled = !! reply.success;
			} ).catch( function () {
				status.textContent = i18n.error || 'Something went wrong. Please try again.';
				status.classList.add( 'is-error' );
				send.disabled = false;
			} );
		} );
		var emailWrap = el( 'div', { class: 'crforms-save-panel__email-wrap' } );
		emailWrap.appendChild( email );
		emailWrap.appendChild( send );
		emailRow.appendChild( emailWrap );
		panel.appendChild( emailRow );
		panel.appendChild( status );

		panel.hidden = false;
		link.focus();
		link.select();
	}

	function setupSaveResume( form ) {
		var wrap = form.querySelector( '.crforms-save-wrap' );
		if ( ! wrap ) {
			return;
		}

		var button = wrap.querySelector( '.crforms-save-later' );
		var panel = wrap.querySelector( '.crforms-save-panel' );
		wrap.hidden = false;

		button.addEventListener( 'click', function () {
			var label = button.textContent;
			var hp = form.querySelector( 'input[name="crforms_hp"]' );
			button.disabled = true;
			button.textContent = i18n.saving || 'Saving…';

			post( {
				action: 'crforms_draft_save',
				form_id: form.dataset.formId,
				token: resumeToken( form ),
				page_url: pageUrl(),
				crforms_hp: hp ? hp.value : '',
				draft: JSON.stringify( draftPairs( form ) ),
			} ).then( function ( data ) {
				button.disabled = false;
				button.textContent = label;
				if ( ! data.success ) {
					showMessage( form, data.message || i18n.error, 'error', false );
					return;
				}
				hideMessage( form );
				setResumeToken( form, data.token );
				showSavePanel( form, panel, data );
				dispatch( form, 'draftsaved', data );
			} ).catch( function () {
				button.disabled = false;
				button.textContent = label;
				showMessage( form, i18n.error || 'Something went wrong. Please try again.', 'error', false );
			} );
		} );

		form.addEventListener( 'crforms:success', function () {
			panel.hidden = true;
			panel.textContent = '';
			var input = form.querySelector( 'input[name="crforms_resume"]' );
			if ( input ) {
				input.remove();
			}
		} );

		var token = new URLSearchParams( window.location.search ).get( config.resumeArg || 'crforms_resume' );
		if ( ! token ) {
			return;
		}

		post( { action: 'crforms_draft_load', form_id: form.dataset.formId, token: token } ).then( function ( data ) {
			if ( ! data.success ) {
				// Other forms on the page get the same token; only speak up when no form took it.
				if ( ! document.querySelector( 'form.crforms-form.crforms-resumed' ) ) {
					showMessage( form, data.message || '', 'error', false );
				}
				return;
			}
			form.classList.add( 'crforms-resumed' );
			restoreDraft( form, data.pairs || [] );
			setResumeToken( form, token );
			showMessage( form, data.message || '', 'success', false );
			dispatch( form, 'draftloaded', data );
		} ).catch( function () {} );
	}

	/* =========================================================
	 * Boot
	 * ======================================================= */

	function init( form ) {
		if ( form.dataset.crformsReady ) {
			return;
		}
		form.dataset.crformsReady = '1';
		form.crformsShownAt = Date.now();
		form.noValidate = true;
		form.classList.add( 'crforms-js' );

		all( form, '.crforms-file-wrap' ).forEach( setupDropzone );
		all( form, '.crforms-signature' ).forEach( setupSignature );
		all( form, 'input[type=date][data-min], input[type=date][data-max]' ).forEach( setupDate );
		all( form, '.crforms-range' ).forEach( setupRange );
		all( form, '.crforms-repeater' ).forEach( setupRepeater );

		var calc = function () {
			recalculate( form );
		};
		form.addEventListener( 'input', calc );
		form.addEventListener( 'change', calc );
		form.addEventListener( 'crforms:logic', calc );
		form.addEventListener( 'crforms:reset', function () {
			setTimeout( calc );
		} );
		calc();

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			// Multi-step forms and add-ons can cancel this to handle the step themselves.
			if ( ! dispatch( form, 'beforesubmit', {}, true ) ) {
				return;
			}

			submit( form );
		} );

		// Re-check a field once the visitor fixes it.
		var recheck = function ( event ) {
			var field = event.target.closest( '.crforms-field' );
			if ( field && field.classList.contains( 'has-error' ) ) {
				validateField( field, false );
			}
		};
		form.addEventListener( 'input', recheck );
		form.addEventListener( 'change', recheck );

		// Validate a field when the visitor leaves it, once they have typed something.
		form.addEventListener( 'focusout', function ( event ) {
			var input = event.target;
			var field = input.closest && input.closest( '.crforms-field' );
			if ( field && input.value && ( input.type === 'email' || input.type === 'url' || input.type === 'tel' || input.type === 'number' ) ) {
				validateField( field, false );
			}
		} );

		dispatch( form, 'init' );
		setupSteps( form );
		setupSaveResume( form );
	}

	CRForms.init = init;
	CRForms.validateField = validateField;
	CRForms.validateFields = validateFields;
	CRForms.setError = setError;
	CRForms.clearError = clearError;
	CRForms.focusField = focusField;
	CRForms.setFieldHidden = setFieldHidden;
	CRForms.animate = animate;
	CRForms.evaluate = evaluate;
	CRForms.recalculate = recalculate;
	CRForms.submit = submit;

	function boot() {
		all( document, 'form.crforms-form' ).forEach( init );
		renderCaptchas();

		// A no-JavaScript result is on the page: move focus to it.
		var message = document.querySelector( '.crforms-message:not([hidden])' );
		if ( message ) {
			message.focus( { preventScroll: false } );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
