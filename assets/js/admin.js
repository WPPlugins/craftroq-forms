/**
 * CraftRoq Forms admin interactions: copy buttons, star toggles, status switches,
 * template search, animated settings, SMTP presets and stat counters.
 */
( function () {
	'use strict';

	var i18n = window.crformsAdmin || {};
	var reduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	function all( selector, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( selector ) );
	}

	function setStar( star, starred ) {
		star.classList.toggle( 'is-starred', starred );
		star.setAttribute( 'aria-pressed', starred ? 'true' : 'false' );
		star.href = starred ? star.dataset.unstar : star.dataset.star;
		var label = star.querySelector( '.crforms-star__label' );
		if ( label ) {
			label.textContent = starred ? label.dataset.on : label.dataset.off;
		}
	}

	function toast( message ) {
		var el = document.querySelector( '.crf-toast' );
		if ( ! el ) {
			el = document.createElement( 'div' );
			el.className = 'crf-toast';
			el.setAttribute( 'role', 'status' );
			document.body.appendChild( el );
		}
		el.textContent = message;
		requestAnimationFrame( function () {
			el.classList.add( 'is-visible' );
		} );
		clearTimeout( toast.timer );
		toast.timer = setTimeout( function () {
			el.classList.remove( 'is-visible' );
		}, 2200 );
	}

	function copy( text ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( text );
		}
		var area = document.createElement( 'textarea' );
		area.value = text;
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild( area );
		area.select();
		document.execCommand( 'copy' );
		area.remove();
		return Promise.resolve();
	}

	// Deleting forms deletes their entries too, so say how many.
	function bulkDeleteMessage( form ) {
		var boxes = form ? all( 'input[name="form[]"]:checked', form ) : [];
		if ( ! boxes.length || ! i18n.confirmDeleteForms ) {
			return i18n.confirmDelete || 'Are you sure?';
		}
		var entries = boxes.reduce( function ( sum, box ) {
			return sum + ( parseInt( box.dataset.entries, 10 ) || 0 );
		}, 0 );
		var formatter = window.Intl ? new Intl.NumberFormat() : null;
		var format = function ( n ) {
			return formatter ? formatter.format( n ) : String( n );
		};
		return i18n.confirmDeleteForms.replace( '%1$s', format( boxes.length ) ).replace( '%2$s', format( entries ) );
	}

	/* ---------- Clicks ---------- */

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.crforms-copy' );
		if ( button ) {
			event.preventDefault();
			copy( button.dataset.copy ).then( function () {
				button.classList.add( 'is-copied' );
				toast( i18n.copied || 'Copied!' );
				setTimeout( function () {
					button.classList.remove( 'is-copied' );
				}, 1600 );
			} );
			return;
		}

		// Star and unstar in place, without reloading the list.
		var star = event.target.closest( '.crforms-star[data-star]' );
		if ( star && window.fetch ) {
			event.preventDefault();
			var starred = ! star.classList.contains( 'is-starred' );
			setStar( star, starred );
			star.classList.remove( 'is-popping' );
			void star.offsetWidth;
			star.classList.add( 'is-popping' );
			// Put it back if the change was not saved (expired link, logged out, server error).
			fetch( starred ? star.dataset.star : star.dataset.unstar, { credentials: 'same-origin' } ).then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( response.status );
				}
			} ).catch( function () {
				setStar( star, ! starred );
			} );
			return;
		}

		// Flip the switch first, then follow the link.
		var toggle = event.target.closest( '.crf-switch' );
		if ( toggle && ! event.metaKey && ! event.ctrlKey ) {
			event.preventDefault();
			var on = ! toggle.classList.contains( 'is-on' );
			toggle.classList.toggle( 'is-on', on );
			toggle.setAttribute( 'aria-checked', on ? 'true' : 'false' );
			var text = toggle.querySelector( '.crf-switch__text' );
			if ( text ) {
				text.textContent = on ? toggle.dataset.on : toggle.dataset.off;
			}
			setTimeout( function () {
				window.location.href = toggle.href;
			}, reduceMotion ? 0 : 280 );
			return;
		}

		var confirmLink = event.target.closest( '.crforms-confirm' );
		if ( confirmLink && ! window.confirm( confirmLink.dataset.confirm || i18n.confirmDelete || 'Are you sure?' ) ) {
			event.preventDefault();
			return;
		}

		var bulkApply = event.target.closest( '#doaction, #doaction2' );
		if ( bulkApply ) {
			var select = document.getElementById( bulkApply.id === 'doaction' ? 'bulk-action-selector-top' : 'bulk-action-selector-bottom' );
			if ( select && select.value === 'delete' && ! window.confirm( bulkDeleteMessage( bulkApply.form ) ) ) {
				event.preventDefault();
			}
		}

		var template = event.target.closest( 'button.crforms-template' );
		if ( template ) {
			// The form submits normally; show progress on the chosen card.
			setTimeout( function () {
				template.classList.add( 'is-loading' );
			} );
		}
	} );

	document.addEventListener( 'submit', function ( event ) {
		var button = event.target.querySelector( '.crf-submit-loading, .crf-settings__foot .crf-btn--primary' );
		if ( button ) {
			button.classList.add( 'is-loading' );
		}
		if ( event.target.classList.contains( 'crf-settings-form' ) ) {
			window.removeEventListener( 'beforeunload', warnUnsaved );
		}
	} );

	document.addEventListener( 'change', function ( event ) {
		if ( event.target.matches( '.crforms-autosubmit' ) ) {
			event.target.form.submit();
		}

		if ( event.target.matches( '.crforms-check-all' ) ) {
			var list = event.target.closest( '.crforms-checklist' );
			all( 'input[name="form_ids[]"]', list ).forEach( function ( box ) {
				box.checked = event.target.checked;
			} );
		}

		if ( event.target.matches( '[data-setting]' ) ) {
			updateVisibility( true );
		}

		if ( event.target.matches( '[data-presets]' ) ) {
			applyPreset( event.target );
		}
	} );

	/* ---------- Settings ---------- */

	function settingValue( key ) {
		var input = document.querySelector( '[data-setting="' + key + '"]' );
		if ( ! input ) {
			return null;
		}
		return input.type === 'checkbox' ? ( input.checked ? 'true' : 'false' ) : input.value;
	}

	function updateVisibility( animate ) {
		all( '[data-show]' ).forEach( function ( row ) {
			var rules;
			try {
				rules = JSON.parse( row.dataset.show );
			} catch ( e ) {
				return;
			}
			var visible = Object.keys( rules ).every( function ( key ) {
				var value = settingValue( key );
				return value === null || [].concat( rules[ key ] ).map( String ).indexOf( value ) !== -1;
			} );
			var wasHidden = row.hidden;
			row.hidden = ! visible;
			if ( animate && wasHidden && visible ) {
				row.classList.remove( 'is-revealing' );
				void row.offsetWidth;
				row.classList.add( 'is-revealing' );
			}
		} );
	}

	function applyPreset( select ) {
		var presets;
		try {
			presets = JSON.parse( select.dataset.presets );
		} catch ( e ) {
			return;
		}
		var preset = presets[ select.value ];
		if ( ! preset || ! preset.host ) {
			return;
		}
		[ [ 'smtp_host', preset.host ], [ 'smtp_port', preset.port ], [ 'smtp_encryption', preset.encryption ] ].forEach( function ( pair ) {
			var input = document.querySelector( '[data-setting="' + pair[ 0 ] + '"]' );
			if ( input ) {
				input.value = pair[ 1 ];
				input.classList.add( 'is-filled' );
				setTimeout( function () {
					input.classList.remove( 'is-filled' );
				}, 900 );
			}
		} );
		updateVisibility( true );
	}

	var dirty = false;
	function warnUnsaved( event ) {
		if ( dirty ) {
			event.preventDefault();
			event.returnValue = '';
		}
	}

	var settingsForm = document.querySelector( '.crf-settings-form' );
	if ( settingsForm ) {
		var markDirty = function () {
			if ( ! dirty ) {
				dirty = true;
				var foot = settingsForm.querySelector( '.crf-settings__foot' );
				if ( foot ) {
					foot.classList.add( 'is-dirty' );
				}
				window.addEventListener( 'beforeunload', warnUnsaved );
			}
		};
		settingsForm.addEventListener( 'input', markDirty );
		settingsForm.addEventListener( 'change', markDirty );
	}

	updateVisibility( false );

	/* ---------- Template search ---------- */

	var search = document.getElementById( 'crforms-template-search' );
	if ( search ) {
		search.addEventListener( 'input', function () {
			var term = search.value.trim().toLowerCase();
			var shown = 0;
			all( '.crforms-template' ).forEach( function ( card ) {
				var match = ! term || ( card.dataset.search || '' ).indexOf( term ) !== -1;
				card.hidden = ! match;
				shown += match ? 1 : 0;
			} );
			var empty = document.getElementById( 'crforms-template-empty' );
			if ( empty ) {
				empty.hidden = shown > 0;
			}
		} );

		// Enter in the name or search box would submit with the first button, always the blank
		// template, even when it is filtered out. Move to the first matching template instead.
		[ search, document.getElementById( 'crforms-new-title' ) ].forEach( function ( input ) {
			if ( input ) {
				input.addEventListener( 'keydown', function ( event ) {
					if ( event.key === 'Enter' ) {
						event.preventDefault();
						var first = all( '.crforms-template' ).filter( function ( card ) { return ! card.hidden; } )[ 0 ];
						if ( first ) {
							first.focus();
						}
					}
				} );
			}
		} );
	}

	/* ---------- Import drop zone ---------- */

	all( '.crf-dropzone' ).forEach( function ( zone ) {
		var input = zone.querySelector( 'input[type=file]' );
		var name = zone.querySelector( '.crf-dropzone__name' );
		[ 'dragenter', 'dragover' ].forEach( function ( type ) {
			zone.addEventListener( type, function ( event ) {
				event.preventDefault();
				zone.classList.add( 'is-over' );
			} );
		} );
		[ 'dragleave', 'drop' ].forEach( function ( type ) {
			zone.addEventListener( type, function () {
				zone.classList.remove( 'is-over' );
			} );
		} );
		zone.addEventListener( 'drop', function ( event ) {
			event.preventDefault();
			if ( event.dataTransfer.files.length ) {
				input.files = event.dataTransfer.files;
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		} );
		input.addEventListener( 'change', function () {
			if ( input.files.length && name ) {
				name.textContent = input.files[ 0 ].name;
			}
		} );
	} );

	/* ---------- Count-up stats ---------- */

	if ( ! reduceMotion ) {
		all( '.crf-stat__value[data-count]' ).forEach( function ( el ) {
			var target = parseInt( el.dataset.count, 10 ) || 0;
			if ( target < 2 ) {
				return;
			}
			var formatter = window.Intl ? new Intl.NumberFormat() : null;
			var start = performance.now();
			var duration = Math.min( 1200, 400 + target * 8 );
			var step = function ( now ) {
				var t = Math.min( 1, ( now - start ) / duration );
				var eased = 1 - Math.pow( 1 - t, 3 );
				var value = Math.round( target * eased );
				el.textContent = formatter ? formatter.format( value ) : value;
				if ( t < 1 ) {
					requestAnimationFrame( step );
				}
			};
			requestAnimationFrame( step );
		} );
	}

	/* ---------- Entry paging with arrow keys ---------- */

	document.addEventListener( 'keydown', function ( event ) {
		// The status switch is a link, so give it the Space key a switch is expected to take.
		if ( event.key === ' ' && event.target.closest && event.target.closest( '.crf-switch' ) ) {
			event.preventDefault();
			if ( ! event.repeat ) {
				event.target.closest( '.crf-switch' ).click();
			}
			return;
		}
		if ( event.target.closest( 'input, textarea, select, [contenteditable]' ) || event.metaKey || event.ctrlKey || event.altKey ) {
			return;
		}
		var target = null;
		if ( event.key === 'ArrowLeft' ) {
			target = document.querySelector( '[data-pager="newer"]' );
		} else if ( event.key === 'ArrowRight' ) {
			target = document.querySelector( '[data-pager="older"]' );
		}
		if ( target ) {
			window.location.href = target.href;
		}
	} );
}() );
