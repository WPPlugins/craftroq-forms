/**
 * CraftRoq Forms builder.
 *
 * A small schema-driven app: field types and settings sections arrive from
 * PHP with their controls, and this script renders the palette, the canvas
 * and the option panels from them. Add-ons extend it through
 * window.CRFormsBuilder: registerControl(), registerPreview() and on().
 *
 * Everything is built with DOM APIs (never innerHTML with user data), except
 * HTML content previews, which go through safeHtml().
 */
( function ( $ ) {
	'use strict';

	var data = window.crformsBuilderData;
	if ( ! data ) {
		return;
	}

	var __ = window.wp && window.wp.i18n ? window.wp.i18n.__ : function ( text ) { return text; };
	var apiFetch = window.wp.apiFetch;
	var reduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var EASE = 'cubic-bezier(0.2, 0.8, 0.2, 1)';
	var FLIP_LIMIT = 60;

	var state = {
		form: clone( data.form ),
		tab: 'fields',
		panel: 'add',
		fieldTab: 'general',
		selected: null,
		section: 'general',
		device: 'desktop',
		dirty: false,
		saving: false,
		collapsed: {},
	};

	var history = { stack: [], index: -1, timer: null };
	var listeners = {};
	var root;

	/* =========================================================
	 * Utilities
	 * ======================================================= */

	function clone( value ) {
		return JSON.parse( JSON.stringify( value ) );
	}

	/**
	 * Creates an element. attrs: properties or attributes; 'class', 'text',
	 * 'on' (event map), 'dataset', 'style' (object). Children: nodes or strings.
	 */
	function h( tag, attrs, children ) {
		var el = document.createElement( tag );
		attrs = attrs || {};

		Object.keys( attrs ).forEach( function ( key ) {
			var value = attrs[ key ];
			if ( value === null || value === undefined || value === false ) {
				return;
			}
			if ( key === 'class' ) {
				el.className = value;
			} else if ( key === 'text' ) {
				el.textContent = value;
			} else if ( key === 'on' ) {
				Object.keys( value ).forEach( function ( name ) {
					el.addEventListener( name, value[ name ] );
				} );
			} else if ( key === 'dataset' ) {
				Object.keys( value ).forEach( function ( name ) {
					el.dataset[ name ] = value[ name ];
				} );
			} else if ( key === 'style' && typeof value === 'object' ) {
				Object.assign( el.style, value );
			} else if ( key in el && typeof value !== 'string' ) {
				el[ key ] = value;
			} else if ( key === 'value' ) {
				el.value = value;
			} else {
				el.setAttribute( key, value === true ? '' : value );
			}
		} );

		( children || [] ).forEach( function ( child ) {
			if ( child === null || child === undefined || child === false ) {
				return;
			}
			el.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
		} );

		return el;
	}

	var SVG_NS = 'http://www.w3.org/2000/svg';

	/**
	 * An icon: a name from the shared SVG set, or a Dashicons class.
	 */
	function icon( name, size ) {
		var icons = data.icons || {};
		if ( icons[ name ] ) {
			var svg = document.createElementNS( SVG_NS, 'svg' );
			svg.setAttribute( 'class', 'crb-icon' );
			svg.setAttribute( 'width', String( size || 18 ) );
			svg.setAttribute( 'height', String( size || 18 ) );
			svg.setAttribute( 'viewBox', '0 0 24 24' );
			svg.setAttribute( 'fill', 'none' );
			svg.setAttribute( 'stroke', 'currentColor' );
			svg.setAttribute( 'stroke-width', '2' );
			svg.setAttribute( 'stroke-linecap', 'round' );
			svg.setAttribute( 'stroke-linejoin', 'round' );
			svg.setAttribute( 'aria-hidden', 'true' );
			svg.setAttribute( 'focusable', 'false' );
			// The icon bodies are static markup shipped with the plugin.
			svg.innerHTML = icons[ name ];
			return svg;
		}
		var legacy = String( name || '' ).indexOf( 'dashicons-' ) === 0 ? name : 'dashicons-forms';
		return h( 'span', { class: 'dashicons ' + legacy, 'aria-hidden': 'true' } );
	}

	var ALLOWED_TAGS = [ 'A', 'B', 'BLOCKQUOTE', 'BR', 'CODE', 'DIV', 'EM', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'HR', 'I', 'IMG', 'LI', 'OL', 'P', 'SMALL', 'SPAN', 'STRONG', 'U', 'UL' ];
	var ALLOWED_ATTRS = [ 'href', 'src', 'alt', 'title', 'target', 'rel', 'class', 'width', 'height' ];

	/**
	 * Previews HTML content with a tag allowlist. The server cleans it with wp_kses_post on save.
	 */
	function safeHtml( html ) {
		var doc = new DOMParser().parseFromString( '<div>' + ( html || '' ) + '</div>', 'text/html' );
		var wrap = doc.body.firstChild;

		( function walk( node ) {
			Array.prototype.slice.call( node.childNodes ).forEach( function ( child ) {
				if ( child.nodeType === 1 ) {
					if ( ALLOWED_TAGS.indexOf( child.tagName ) === -1 ) {
						child.replaceWith( document.createTextNode( child.textContent ) );
						return;
					}
					Array.prototype.slice.call( child.attributes ).forEach( function ( attr ) {
						var name = attr.name.toLowerCase();
						var bad = ALLOWED_ATTRS.indexOf( name ) === -1 || ( ( name === 'href' || name === 'src' ) && /^\s*(javascript|data|vbscript):/i.test( attr.value ) );
						if ( bad ) {
							child.removeAttribute( attr.name );
						}
					} );
					walk( child );
				} else if ( child.nodeType !== 3 ) {
					child.remove();
				}
			} );
		}( wrap ) );

		var out = h( 'div', { class: 'crb-html' } );
		// appendChild moves (and adopts) each node, which empties wrap.
		while ( wrap.firstChild ) {
			out.appendChild( wrap.firstChild );
		}
		return out;
	}

	function all( rootEl, selector ) {
		return Array.prototype.slice.call( rootEl.querySelectorAll( selector ) );
	}

	function on( event, callback ) {
		( listeners[ event ] = listeners[ event ] || [] ).push( callback );
	}

	function emit( event, payload ) {
		( listeners[ event ] || [] ).forEach( function ( callback ) {
			callback( payload );
		} );
	}

	function animate( el, keyframes, options ) {
		if ( reduceMotion || ! el || ! el.animate ) {
			return { finished: Promise.resolve() };
		}
		return el.animate( keyframes, Object.assign( { duration: 220, easing: EASE }, options || {} ) );
	}

	/**
	 * FLIP: records field positions, runs a DOM change, then animates each
	 * field from its old position to its new one.
	 */
	function flip( change ) {
		// Measuring every field twice forces layout; on long forms that costs more than the animation is worth.
		if ( reduceMotion || state.form.fields.length > FLIP_LIMIT ) {
			change();
			return;
		}

		var before = {};
		all( root, '.crb-field[data-id]' ).forEach( function ( el ) {
			before[ el.dataset.id ] = el.getBoundingClientRect();
		} );

		change();

		all( root, '.crb-field[data-id]' ).forEach( function ( el ) {
			var old = before[ el.dataset.id ];
			if ( ! old ) {
				return;
			}
			var now = el.getBoundingClientRect();
			var dx = old.left - now.left;
			var dy = old.top - now.top;
			if ( Math.abs( dx ) < 1 && Math.abs( dy ) < 1 ) {
				return;
			}
			animate( el, [ { transform: 'translate(' + dx + 'px,' + dy + 'px)' }, { transform: 'none' } ], { duration: 320 } );
		} );
	}

	/* =========================================================
	 * State helpers
	 * ======================================================= */

	function fieldType( type ) {
		return data.fieldTypes[ type ] || null;
	}

	function findField( id ) {
		for ( var i = 0; i < state.form.fields.length; i++ ) {
			if ( state.form.fields[ i ].id === id ) {
				return state.form.fields[ i ];
			}
		}
		return null;
	}

	function fieldIndex( id ) {
		for ( var i = 0; i < state.form.fields.length; i++ ) {
			if ( state.form.fields[ i ].id === id ) {
				return i;
			}
		}
		return -1;
	}

	function nextFieldId() {
		var max = parseInt( state.form.settings.field_counter, 10 ) || 0;
		state.form.fields.forEach( function ( field ) {
			max = Math.max( max, parseInt( field.id, 10 ) || 0 );
		} );
		state.form.settings.field_counter = max + 1;
		return max + 1;
	}

	function newField( type ) {
		var config = fieldType( type );
		var field = clone( config.defaults || {} );
		field.id = nextFieldId();
		field.type = type;
		return field;
	}

	function inputFields( types ) {
		return state.form.fields.filter( function ( field ) {
			var config = fieldType( field.type );
			if ( ! config || ! config.isInput ) {
				return false;
			}
			return ! types || ! types.length || types.indexOf( field.type ) !== -1;
		} );
	}

	function fieldLabel( field ) {
		var config = fieldType( field.type );
		return field.label || ( config ? config.label : field.type ) || '#' + field.id;
	}

	/** Whether a control's "show" rule matches the values it is shown with. */
	function isShown( control, values ) {
		if ( ! control.show ) {
			return true;
		}
		return Object.keys( control.show ).every( function ( key ) {
			var allowed = control.show[ key ];
			var value = values[ key ];
			allowed = Array.isArray( allowed ) ? allowed : [ allowed ];
			return allowed.map( String ).indexOf( String( value ) ) !== -1;
		} );
	}

	/* =========================================================
	 * History (undo / redo)
	 * ======================================================= */

	function snapshot() {
		return JSON.stringify( { title: state.form.title, status: state.form.status, fields: state.form.fields, settings: state.form.settings } );
	}

	function record() {
		clearTimeout( history.timer );
		history.timer = null;
		var snap = snapshot();
		if ( history.stack[ history.index ] !== snap ) {
			history.stack = history.stack.slice( 0, history.index + 1 );
			history.stack.push( snap );
			if ( history.stack.length > 80 ) {
				history.stack.shift();
			}
			history.index = history.stack.length - 1;
		}
		updateHistoryButtons();
	}

	function scheduleRecord() {
		clearTimeout( history.timer );
		history.timer = setTimeout( record, 450 );
	}

	function restore( index ) {
		var snap = JSON.parse( history.stack[ index ] );
		history.index = index;
		state.form.title = snap.title;
		state.form.status = snap.status;
		state.form.fields = snap.fields;
		state.form.settings = snap.settings;
		if ( state.selected !== null && ! findField( state.selected ) ) {
			state.selected = null;
			state.panel = 'add';
		}
		state.dirty = true;
		var title = root.querySelector( '.crb-title' );
		if ( title ) {
			title.value = state.form.title;
		}
		var status = root.querySelector( '#crb-status' );
		if ( status ) {
			status.checked = state.form.status === 'publish';
		}
		flip( render );
		updateSaveState();
		updateHistoryButtons();
	}

	function undo() {
		if ( history.timer ) {
			record();
		}
		if ( history.index > 0 ) {
			restore( history.index - 1 );
			toast( __( 'Undone', 'craftroq-forms' ), { icon: 'undo' } );
		}
	}

	function redo() {
		if ( history.index < history.stack.length - 1 ) {
			restore( history.index + 1 );
			toast( __( 'Redone', 'craftroq-forms' ), { icon: 'redo' } );
		}
	}

	function updateHistoryButtons() {
		var u = root && root.querySelector( '[data-action="undo"]' );
		var r = root && root.querySelector( '[data-action="redo"]' );
		if ( u ) {
			u.disabled = history.index <= 0 && ! history.timer;
		}
		if ( r ) {
			r.disabled = history.index >= history.stack.length - 1;
		}
	}

	/**
	 * Records a change. Typing settles into one undo step; pass true for
	 * discrete actions (add, delete, move) to record at once.
	 */
	function markDirty( immediate ) {
		state.dirty = true;
		updateSaveState();
		if ( immediate === true ) {
			record();
		} else {
			scheduleRecord();
			updateHistoryButtons();
		}
		emit( 'change', state.form );
	}

	/* =========================================================
	 * Toasts
	 * ======================================================= */

	function toast( message, options ) {
		options = options || {};
		var isError = options.type === 'error';
		var stack = root.querySelector( '.crb-toasts' );
		var item = h( 'div', { class: 'crb-toast is-' + ( options.type || 'info' ), role: isError ? 'alert' : 'status' }, [
			icon( options.icon || ( options.type === 'error' ? 'alert' : 'check-circle' ), 18 ),
			h( 'span', { text: message } ),
		] );

		function dismiss() {
			if ( ! item.parentNode ) {
				return;
			}
			item.classList.add( 'is-leaving' );
			setTimeout( function () {
				item.remove();
			}, 220 );
		}

		if ( options.action ) {
			item.appendChild( h( 'button', {
				type: 'button',
				class: 'crb-toast__action',
				text: options.action.label,
				on: {
					click: function () {
						options.action.fn();
						dismiss();
					},
				},
			} ) );
		}

		// Errors stay until dismissed, so they can be read at any pace.
		if ( isError ) {
			item.appendChild( h( 'button', {
				type: 'button',
				class: 'crb-toast__close',
				title: __( 'Dismiss', 'craftroq-forms' ),
				'aria-label': __( 'Dismiss', 'craftroq-forms' ),
				on: { click: dismiss },
			}, [ icon( 'x', 15 ) ] ) );
		}

		stack.appendChild( item );
		while ( stack.children.length > 3 ) {
			stack.firstChild.remove();
		}
		if ( ! isError ) {
			setTimeout( dismiss, options.duration || ( options.action ? 6000 : 2600 ) );
		}
	}

	function clearErrorToasts() {
		all( root, '.crb-toast.is-error' ).forEach( function ( item ) {
			item.remove();
		} );
	}

	/* =========================================================
	 * Smart tags
	 * ======================================================= */

	function insertAtCursor( input, text ) {
		// A caret at 0 is a real position, so test the type rather than truthiness.
		var start = typeof input.selectionStart === 'number' ? input.selectionStart : input.value.length;
		var end = typeof input.selectionEnd === 'number' ? input.selectionEnd : input.value.length;
		input.value = input.value.slice( 0, start ) + text + input.value.slice( end );
		input.focus();
		input.selectionStart = input.selectionEnd = start + text.length;
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	}

	function tagPicker( input, context ) {
		var menu = h( 'div', { class: 'crb-tags-menu', role: 'listbox' } );
		var button = h( 'button', {
			type: 'button',
			class: 'crb-tags-button',
			title: __( 'Insert smart tag', 'craftroq-forms' ),
			'aria-haspopup': 'listbox',
			'aria-expanded': 'false',
			text: '{ }',
		} );
		var wrap = h( 'div', { class: 'crb-tags' }, [ button, menu ] );

		function close() {
			wrap.classList.remove( 'is-open' );
			button.setAttribute( 'aria-expanded', 'false' );
		}

		function add( tag, label ) {
			menu.appendChild( h( 'button', {
				type: 'button',
				class: 'crb-tags-item',
				role: 'option',
				on: {
					click: function () {
						insertAtCursor( input, tag );
						close();
					},
				},
			}, [ h( 'code', { text: tag } ), h( 'span', { text: label } ) ] ) );
		}

		button.addEventListener( 'click', function () {
			if ( wrap.classList.contains( 'is-open' ) ) {
				close();
				return;
			}
			menu.textContent = '';

			if ( context === 'entry' || context === 'fields' ) {
				var fields = inputFields();
				if ( fields.length ) {
					menu.appendChild( h( 'div', { class: 'crb-tags-group', text: __( 'Form fields', 'craftroq-forms' ) } ) );
					fields.forEach( function ( field ) {
						add( '{field:' + field.id + '}', fieldLabel( field ) );
					} );
				}
			}

			var tags = data.smartTags[ context ] || {};
			if ( Object.keys( tags ).length ) {
				menu.appendChild( h( 'div', { class: 'crb-tags-group', text: __( 'General', 'craftroq-forms' ) } ) );
			}
			Object.keys( tags ).forEach( function ( tag ) {
				add( tag, tags[ tag ] );
			} );
			if ( ! menu.children.length ) {
				menu.appendChild( h( 'div', { class: 'crb-tags-group', text: __( 'Add a field first', 'craftroq-forms' ) } ) );
			}
			wrap.classList.add( 'is-open' );
			button.setAttribute( 'aria-expanded', 'true' );
		} );

		return wrap;
	}

	// One listener for every picker: one per picker would pile up, since panels are redrawn often.
	document.addEventListener( 'click', function ( event ) {
		Array.prototype.forEach.call( document.querySelectorAll( '.crb-tags.is-open' ), function ( wrap ) {
			if ( ! wrap.contains( event.target ) ) {
				wrap.classList.remove( 'is-open' );
				wrap.querySelector( '.crb-tags-button' ).setAttribute( 'aria-expanded', 'false' );
			}
		} );
	} );

	/* =========================================================
	 * Controls
	 * ======================================================= */

	var controls = {};

	function withTags( control, input ) {
		if ( control.tags ) {
			return h( 'div', { class: 'crb-with-tags' }, [ input, tagPicker( input, control.tags === true ? 'entry' : control.tags ) ] );
		}
		return input;
	}

	function textInput( type ) {
		return function ( control, value, change ) {
			var input = h( 'input', {
				type: type,
				class: 'crb-input',
				value: value === undefined || value === null ? '' : String( value ),
				placeholder: control.placeholder || '',
				min: control.min,
				max: control.max,
				step: control.step,
				on: {
					input: function () {
						change( type === 'number' ? ( input.value === '' ? '' : Number( input.value ) ) : input.value );
					},
				},
			} );
			return withTags( control, input );
		};
	}

	controls.text = textInput( 'text' );
	controls.url = textInput( 'url' );
	controls.email = textInput( 'email' );
	controls.number = textInput( 'number' );

	controls.textarea = function ( control, value, change ) {
		var input = h( 'textarea', {
			class: 'crb-input',
			rows: control.rows || 3,
			placeholder: control.placeholder || '',
			on: {
				input: function () {
					change( input.value );
				},
			},
		} );
		input.value = value || '';
		return withTags( control, input );
	};

	controls.html = controls.textarea;

	controls.checkbox = function ( control, value, change, ctx ) {
		var input = h( 'input', {
			type: 'checkbox',
			id: ctx.id,
			checked: !! value,
			on: {
				change: function () {
					change( input.checked );
				},
			},
		} );
		return h( 'label', { class: 'crb-toggle', for: ctx.id }, [ input, h( 'span', { class: 'crb-toggle__track', 'aria-hidden': 'true' } ), h( 'span', { class: 'crb-toggle__label', text: control.label } ) ] );
	};

	function selectFrom( options, value, change, empty ) {
		var select = h( 'select', {
			class: 'crb-input crb-select',
			on: {
				change: function () {
					change( select.value );
				},
			},
		} );
		if ( empty ) {
			select.appendChild( h( 'option', { value: '', text: empty } ) );
		}
		options.forEach( function ( option ) {
			select.appendChild( h( 'option', { value: String( option.value ), text: option.label } ) );
		} );
		select.value = value === undefined || value === null ? '' : String( value );
		return select;
	}

	/** Segmented control: buttons with a sliding highlight. */
	function segmented( options, value, change ) {
		var group = h( 'div', { class: 'crb-segmented', role: 'radiogroup' } );
		var pill = h( 'span', { class: 'crb-segmented__pill', 'aria-hidden': 'true' } );
		group.appendChild( pill );

		function move() {
			var active = group.querySelector( '.is-active' );
			if ( active && active.offsetWidth ) {
				pill.style.width = active.offsetWidth + 'px';
				pill.style.transform = 'translateX(' + ( active.offsetLeft - 3 ) + 'px)';
			}
		}

		options.forEach( function ( option ) {
			var activeNow = String( value ) === String( option.value );
			var button = h( 'button', {
				type: 'button',
				role: 'radio',
				class: 'crb-segmented__item' + ( activeNow ? ' is-active' : '' ),
				'aria-checked': activeNow ? 'true' : 'false',
				text: option.label,
				on: {
					click: function () {
						all( group, '.crb-segmented__item' ).forEach( function ( b ) {
							b.classList.toggle( 'is-active', b === button );
							b.setAttribute( 'aria-checked', b === button ? 'true' : 'false' );
						} );
						move();
						change( option.value );
					},
				},
			} );
			group.appendChild( button );
		} );

		group.classList.add( 'no-anim' );
		requestAnimationFrame( function () {
			move();
			requestAnimationFrame( function () {
				group.classList.remove( 'no-anim' );
			} );
		} );

		return group;
	}

	/** A select with two or three short options renders as a segmented control. */
	controls.select = function ( control, value, change ) {
		var options = control.options || [];
		var short = options.length > 1 && options.length <= 3 && options.every( function ( o ) { return String( o.label ).length <= 14; } );

		return short ? segmented( options, value, change ) : selectFrom( options, value, change );
	};

	controls.page_select = function ( control, value, change ) {
		var options = data.pages.map( function ( page ) {
			return { value: page.id, label: page.title };
		} );
		return selectFrom( options, value || '', function ( v ) {
			change( parseInt( v, 10 ) || 0 );
		}, __( '— Select a page —', 'craftroq-forms' ) );
	};

	controls.field_select = function ( control, value, change ) {
		var options = inputFields( control.fieldTypes ).map( function ( field ) {
			return { value: field.id, label: fieldLabel( field ) + ' (#' + field.id + ')' };
		} );
		return selectFrom( options, value || '', function ( v ) {
			change( parseInt( v, 10 ) || 0 );
		}, __( '— Select a field —', 'craftroq-forms' ) );
	};

	controls.color = function ( control, value, change ) {
		var fallback = control.placeholder || '#4f46e5';
		var text = h( 'input', { type: 'text', class: 'crb-input crb-color__text', value: value || '', placeholder: fallback } );
		var picker = h( 'input', { type: 'color', class: 'crb-color__picker', value: /^#[0-9a-f]{6}$/i.test( value || '' ) ? value : fallback } );
		var swatch = h( 'label', { class: 'crb-color__swatch', style: { background: value || fallback } }, [ picker ] );
		picker.addEventListener( 'input', function () {
			text.value = picker.value;
			swatch.style.background = picker.value;
			change( picker.value );
		} );
		text.addEventListener( 'input', function () {
			if ( /^#[0-9a-f]{6}$/i.test( text.value ) ) {
				picker.value = text.value;
				swatch.style.background = text.value;
			}
			change( text.value );
		} );
		return h( 'div', { class: 'crb-color' }, [ swatch, text ] );
	};

	controls.notice = function ( control ) {
		return h( 'p', { class: 'crb-notice', text: control.text || '' } );
	};

	/**
	 * Move up / down buttons for a row in a list, so rows can be reordered
	 * without dragging. move is called with (index, -1 or 1).
	 */
	function moveButtons( index, count, upLabel, downLabel, move ) {
		return h( 'span', { class: 'crb-move' }, [
			h( 'button', {
				type: 'button',
				class: 'crb-move__button',
				title: upLabel,
				'aria-label': upLabel,
				disabled: index === 0,
				dataset: { move: 'up' },
				on: { click: function () { move( index, -1 ); } },
			}, [ icon( 'chevron-up', 13 ) ] ),
			h( 'button', {
				type: 'button',
				class: 'crb-move__button',
				title: downLabel,
				'aria-label': downLabel,
				disabled: index === count - 1,
				dataset: { move: 'down' },
				on: { click: function () { move( index, 1 ); } },
			}, [ icon( 'chevron-down', 13 ) ] ),
		] );
	}

	/** After a redraw, puts focus back on the move button just used (or its pair at either end). */
	function focusMoveButton( rowEl, delta ) {
		if ( ! rowEl ) {
			return;
		}
		var button = rowEl.querySelector( '[data-move="' + ( delta < 0 ? 'up' : 'down' ) + '"]' );
		if ( ! button || button.disabled ) {
			button = rowEl.querySelector( '[data-move="' + ( delta < 0 ? 'down' : 'up' ) + '"]' );
		}
		if ( button ) {
			button.focus();
		}
	}

	controls.choices = function ( control, value, change, ctx ) {
		var choices = Array.isArray( value ) ? clone( value ) : [];
		var list = h( 'ul', { class: 'crb-choices' } );
		var multiple = !! ( control.multiple || ( ctx.field && ctx.field.multiple ) );

		function commit() {
			change( clone( choices ) );
		}

		function insertAfter( index ) {
			choices.splice( index + 1, 0, { label: '', value: '', selected: false } );
			commit();
			draw();
			var newRow = list.children[ index + 1 ];
			animate( newRow, [ { opacity: 0, transform: 'translateY(-6px)' }, { opacity: 1, transform: 'none' } ] );
			newRow.querySelector( 'input[type=text]' ).focus();
		}

		function row( choice, index ) {
			var def = h( 'input', {
				type: multiple ? 'checkbox' : 'radio',
				class: 'crb-choices__default',
				name: ctx.id + '-default',
				checked: !! choice.selected,
				title: __( 'Selected by default', 'craftroq-forms' ),
				'aria-label': __( 'Selected by default', 'craftroq-forms' ),
				on: {
					click: function () {
						if ( ! multiple ) {
							var was = choice.selected;
							choices.forEach( function ( c ) { c.selected = false; } );
							choice.selected = ! was;
							all( list, '.crb-choices__default' ).forEach( function ( radio, i ) {
								radio.checked = !! choices[ i ].selected;
							} );
						} else {
							choice.selected = def.checked;
						}
						commit();
					},
				},
			} );

			var label = h( 'input', {
				type: 'text',
				class: 'crb-input',
				value: choice.label || '',
				placeholder: __( 'Label', 'craftroq-forms' ),
				'aria-label': __( 'Choice label', 'craftroq-forms' ),
				on: {
					input: function () {
						choice.label = label.value;
						commit();
					},
					keydown: function ( event ) {
						if ( event.key === 'Enter' ) {
							event.preventDefault();
							insertAfter( index );
						}
					},
				},
			} );

			var val = h( 'input', {
				type: 'text',
				class: 'crb-input crb-choices__value',
				value: choice.value || '',
				placeholder: __( 'Value', 'craftroq-forms' ),
				title: __( 'Stored value. Leave empty to store the label.', 'craftroq-forms' ),
				'aria-label': __( 'Choice value', 'craftroq-forms' ),
				on: {
					input: function () {
						choice.value = val.value;
						commit();
					},
				},
			} );

			return h( 'li', { class: 'crb-choices__row', dataset: { index: String( index ) } }, [
				h( 'span', { class: 'crb-handle', 'aria-hidden': 'true' }, [ icon( 'grip', 16 ) ] ),
				moveButtons( index, choices.length, __( 'Move choice up', 'craftroq-forms' ), __( 'Move choice down', 'craftroq-forms' ), move ),
				def,
				label,
				val,
				h( 'button', {
					type: 'button',
					class: 'crb-icon-button',
					title: __( 'Remove choice', 'craftroq-forms' ),
					'aria-label': __( 'Remove choice', 'craftroq-forms' ),
					disabled: choices.length <= 1,
					on: {
						click: function ( event ) {
							event.currentTarget.disabled = true;
							var rowEl = list.children[ index ];
							animate( rowEl, [ { opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateX(12px)' } ], { duration: 160, fill: 'forwards' } ).finished.then( function () {
								choices.splice( index, 1 );
								commit();
								draw();
							} );
						},
					},
				}, [ icon( 'x', 15 ) ] ),
			] );
		}

		function draw() {
			list.textContent = '';
			choices.forEach( function ( choice, index ) {
				list.appendChild( row( choice, index ) );
			} );
		}

		function move( index, delta ) {
			var target = index + delta;
			if ( target < 0 || target >= choices.length ) {
				return;
			}
			choices.splice( target, 0, choices.splice( index, 1 )[ 0 ] );
			commit();
			draw();
			focusMoveButton( list.children[ target ], delta );
		}

		draw();

		$( list ).sortable( {
			handle: '.crb-handle',
			axis: 'y',
			tolerance: 'pointer',
			placeholder: 'crb-choices__placeholder',
			revert: reduceMotion ? false : 150,
			update: function () {
				choices = all( list, '.crb-choices__row' ).map( function ( li ) {
					return choices[ parseInt( li.dataset.index, 10 ) ];
				} );
				commit();
				draw();
			},
		} );

		var bulk = h( 'textarea', { class: 'crb-input crb-choices__bulk', rows: 6, hidden: true, placeholder: __( 'One choice per line', 'craftroq-forms' ) } );
		var bulkButton = h( 'button', {
			type: 'button',
			class: 'crb-link',
			text: __( 'Bulk edit', 'craftroq-forms' ),
			on: {
				click: function () {
					if ( bulk.hidden ) {
						bulk.value = choices.map( function ( c ) { return c.label; } ).join( '\n' );
						bulk.hidden = false;
						animate( bulk, [ { opacity: 0, transform: 'translateY(-4px)' }, { opacity: 1, transform: 'none' } ] );
						bulk.focus();
						bulkButton.textContent = __( 'Apply', 'craftroq-forms' );
						return;
					}
					choices = bulk.value.split( '\n' ).map( function ( line ) { return line.trim(); } ).filter( Boolean ).map( function ( line ) {
						var existing = choices.filter( function ( c ) { return c.label === line; } )[ 0 ];
						// Copy, so two identical lines don't end up sharing one choice.
						return existing ? Object.assign( {}, existing ) : { label: line, value: '', selected: false };
					} );
					if ( ! choices.length ) {
						choices = [ { label: '', value: '', selected: false } ];
					}
					bulk.hidden = true;
					bulkButton.textContent = __( 'Bulk edit', 'craftroq-forms' );
					commit();
					draw();
				},
			},
		} );

		var addButton = h( 'button', {
			type: 'button',
			class: 'crb-link',
			on: {
				click: function () {
					insertAfter( choices.length - 1 );
				},
			},
		}, [ icon( 'plus', 14 ), __( 'Add choice', 'craftroq-forms' ) ] );

		return h( 'div', { class: 'crb-choices-wrap' }, [ list, bulk, h( 'div', { class: 'crb-choices__footer' }, [ addButton, bulkButton ] ) ] );
	};

	controls.repeater = function ( control, value, change, ctx ) {
		var rows = Array.isArray( value ) ? clone( value ) : [];
		var wrap = h( 'div', { class: 'crb-repeater' } );
		var open = rows.length ? 0 : -1;

		function commit() {
			change( clone( rows ) );
		}

		function draw( animateIndex ) {
			wrap.textContent = '';

			rows.forEach( function ( row, index ) {
				var title = row[ control.title_key ] || ( control.label + ' ' + ( index + 1 ) );
				var isOpen = open === index;
				var inner = h( 'div', { class: 'crb-repeater__inner' } );
				var body = h( 'div', { class: 'crb-repeater__body' }, [ inner ] );
				var titleEl = h( 'span', { class: 'crb-repeater__title', text: title } );
				var hasEnabled = Object.prototype.hasOwnProperty.call( row, 'enabled' );
				var stateEl = hasEnabled ? h( 'span', { class: 'crb-repeater__state' + ( row.enabled ? ' is-on' : '' ), text: row.enabled ? __( 'On', 'craftroq-forms' ) : __( 'Off', 'craftroq-forms' ) } ) : null;
				var rowEl;

				renderControls( inner, control.controls, row, function ( key, v ) {
					row[ key ] = v;
					if ( key === control.title_key ) {
						titleEl.textContent = v || control.label;
					}
					if ( key === 'enabled' && stateEl ) {
						rowEl.classList.toggle( 'is-disabled', ! v );
						stateEl.classList.toggle( 'is-on', !! v );
						stateEl.textContent = v ? __( 'On', 'craftroq-forms' ) : __( 'Off', 'craftroq-forms' );
					}
					commit();
				}, { prefix: ctx.id + '-' + index } );

				rowEl = h( 'div', { class: 'crb-repeater__row' + ( isOpen ? ' is-open' : '' ) + ( hasEnabled && ! row.enabled ? ' is-disabled' : '' ) }, [
					h( 'div', { class: 'crb-repeater__head' }, [
						h( 'button', {
							type: 'button',
							class: 'crb-repeater__toggle',
							'aria-expanded': isOpen ? 'true' : 'false',
							on: {
								click: function () {
									open = open === index ? -1 : index;
									all( wrap, '.crb-repeater__row' ).forEach( function ( el, i ) {
										el.classList.toggle( 'is-open', i === open );
										el.querySelector( '.crb-repeater__toggle' ).setAttribute( 'aria-expanded', i === open ? 'true' : 'false' );
									} );
								},
							},
						}, [ h( 'span', { class: 'crb-repeater__chevron' }, [ icon( 'chevron-right', 16 ) ] ), titleEl ] ),
						stateEl,
						moveButtons( index, rows.length, __( 'Move up', 'craftroq-forms' ), __( 'Move down', 'craftroq-forms' ), move ),
						h( 'button', {
							type: 'button',
							class: 'crb-icon-button',
							title: __( 'Duplicate', 'craftroq-forms' ),
							'aria-label': __( 'Duplicate', 'craftroq-forms' ),
							on: {
								click: function () {
									rows.splice( index + 1, 0, clone( row ) );
									open = index + 1;
									commit();
									draw( index + 1 );
								},
							},
						}, [ icon( 'copy', 15 ) ] ),
						h( 'button', {
							type: 'button',
							class: 'crb-icon-button is-danger',
							title: __( 'Delete', 'craftroq-forms' ),
							'aria-label': __( 'Delete', 'craftroq-forms' ),
							on: {
								click: function ( event ) {
									event.currentTarget.disabled = true;
									animate( rowEl, [ { opacity: 1, transform: 'none' }, { opacity: 0, transform: 'scale(0.98)' } ], { duration: 180, fill: 'forwards' } ).finished.then( function () {
										var removed = rows.splice( index, 1 )[ 0 ];
										open = -1;
										commit();
										draw();
										toast( __( 'Item deleted', 'craftroq-forms' ), {
											icon: 'trash',
											action: {
												label: __( 'Undo', 'craftroq-forms' ),
												fn: function () {
													rows.splice( index, 0, removed );
													open = index;
													commit();
													draw( index );
												},
											},
										} );
									} );
								},
							},
						}, [ icon( 'trash', 15 ) ] ),
					] ),
					body,
				] );

				wrap.appendChild( rowEl );

				if ( animateIndex === index ) {
					animate( rowEl, [ { opacity: 0, transform: 'translateY(-8px)' }, { opacity: 1, transform: 'none' } ], { duration: 260 } );
				}
			} );

			wrap.appendChild( h( 'button', {
				type: 'button',
				class: 'crb-add-row',
				on: {
					click: function () {
						rows.push( clone( control.defaults || {} ) );
						open = rows.length - 1;
						commit();
						draw( open );
					},
				},
			}, [ icon( 'plus', 16 ), control.add_label || __( 'Add', 'craftroq-forms' ) ] ) );
		}

		function move( index, delta ) {
			var target = index + delta;
			if ( target < 0 || target >= rows.length ) {
				return;
			}
			rows.splice( target, 0, rows.splice( index, 1 )[ 0 ] );
			if ( open === index ) {
				open = target;
			} else if ( open === target ) {
				open = index;
			}
			commit();
			draw();
			focusMoveButton( wrap.children[ target ], delta );
		}

		draw();
		return wrap;
	};

	/**
	 * Renders a set of controls bound to an object. Every control is built
	 * once; "show" rules only hide and reveal them, so typing never loses focus.
	 *
	 * @param {Element}  container Where to render.
	 * @param {Object}   defs      Control definitions keyed by property.
	 * @param {Object}   values    Object holding the values.
	 * @param {Function} onChange  Called with (key, value).
	 * @param {Object}   ctx       prefix (unique ID prefix), field, filter (function(def) → bool).
	 */
	function renderControls( container, defs, values, onChange, ctx ) {
		var keys = Object.keys( defs || {} );
		var dependencies = {};
		var wrappers = {};

		keys.forEach( function ( key ) {
			if ( defs[ key ].show ) {
				Object.keys( defs[ key ].show ).forEach( function ( dep ) {
					dependencies[ dep ] = true;
				} );
			}
		} );

		function refreshVisibility() {
			keys.forEach( function ( key ) {
				var el = wrappers[ key ];
				if ( ! el ) {
					return;
				}
				var visible = isShown( defs[ key ], values );
				if ( visible && el.hidden ) {
					el.hidden = false;
					animate( el, [ { opacity: 0, transform: 'translateY(-6px)' }, { opacity: 1, transform: 'none' } ], { duration: 240 } );
				} else if ( ! visible ) {
					el.hidden = true;
				}
			} );
		}

		function build( key ) {
			var def = defs[ key ];
			var render = controls[ def.type ] || controls.text;
			var id = ( ctx.prefix || 'crb' ) + '-' + key;
			var input = render( def, values[ key ], function ( value ) {
				values[ key ] = value;
				onChange( key, value );
				if ( dependencies[ key ] ) {
					refreshVisibility();
				}
			}, { id: id, key: key, field: ctx.field, values: values } );

			var wrap = h( 'div', { class: 'crb-control crb-control--' + def.type, dataset: { control: key } } );

			if ( def.type !== 'checkbox' && def.type !== 'notice' && def.label ) {
				wrap.appendChild( h( 'label', { class: 'crb-control__label', for: id, text: def.label } ) );
				var focusable = input.matches && input.matches( 'input, select, textarea' ) ? input : input.querySelector( 'input, select, textarea' );
				if ( focusable && ! focusable.id ) {
					focusable.id = id;
				}
			}

			wrap.appendChild( input );

			if ( def.help ) {
				wrap.appendChild( h( 'p', { class: 'crb-control__help', text: def.help } ) );
			}

			return wrap;
		}

		container.textContent = '';
		keys.forEach( function ( key ) {
			if ( ctx.filter && ! ctx.filter( defs[ key ] ) ) {
				return;
			}
			wrappers[ key ] = build( key );
			wrappers[ key ].hidden = ! isShown( defs[ key ], values );
			container.appendChild( wrappers[ key ] );
		} );
	}

	/* =========================================================
	 * Previews
	 * ======================================================= */

	var previews = {};

	function fakeInput( field, type ) {
		return h( 'input', { type: type || 'text', class: 'crb-preview-input', placeholder: field.placeholder || '', value: field.default_value || '', disabled: true, tabindex: '-1' } );
	}

	function iconInput( text, iconName ) {
		return h( 'div', { class: 'crb-preview-input crb-preview-input--icon' }, [ h( 'span', { text: text } ), icon( iconName, 16 ) ] );
	}

	previews.text = function ( field ) { return fakeInput( field ); };
	previews.email = function ( field ) { return fakeInput( field, 'email' ); };
	previews.number = function ( field ) { return fakeInput( field, 'number' ); };
	previews.phone = function ( field ) { return fakeInput( field, 'tel' ); };
	previews.url = function ( field ) { return fakeInput( field, 'url' ); };
	previews.date = function () { return iconInput( 'mm / dd / yyyy', 'calendar' ); };

	previews.textarea = function ( field ) {
		return h( 'textarea', { class: 'crb-preview-input', rows: Math.min( 6, field.rows || 4 ), placeholder: field.placeholder || '', disabled: true, tabindex: '-1' } );
	};

	previews.select = function ( field ) {
		var choices = field.choices || [];
		if ( field.multiple ) {
			return h( 'div', { class: 'crb-preview-input crb-preview-list' }, choices.slice( 0, 4 ).map( function ( c ) {
				return h( 'div', { text: c.label } );
			} ) );
		}
		var selected = choices.filter( function ( c ) { return c.selected; } )[ 0 ];
		return iconInput( selected ? selected.label : ( field.placeholder || __( '— Select —', 'craftroq-forms' ) ), 'chevron-down' );
	};

	function choicePreview( type ) {
		return function ( field ) {
			return h( 'ul', { class: 'crb-preview-choices crb-preview-choices--' + ( field.layout || 'vertical' ) }, ( field.choices || [] ).map( function ( c ) {
				return h( 'li', null, [ h( 'span', { class: 'crb-fake-' + type + ( c.selected ? ' is-checked' : '' ) } ), h( 'span', { text: c.label } ) ] );
			} ) );
		};
	}

	previews.radio = choicePreview( 'radio' );
	previews.checkbox = choicePreview( 'checkbox' );

	function subFields( parts, wide ) {
		return h( 'div', { class: 'crb-preview-row' }, parts.map( function ( part, index ) {
			return h( 'div', { class: 'crb-preview-sub' + ( index < ( wide || 0 ) ? ' is-wide' : '' ) }, [
				h( 'input', { type: 'text', class: 'crb-preview-input', placeholder: part[ 1 ] || '', disabled: true, tabindex: '-1' } ),
				h( 'small', { text: part[ 0 ] } ),
			] );
		} ) );
	}

	previews.name = function ( field ) {
		var parts = {
			simple: [],
			first_last: [ [ __( 'First', 'craftroq-forms' ), field.first_placeholder ], [ __( 'Last', 'craftroq-forms' ), field.last_placeholder ] ],
			first_middle_last: [ [ __( 'First', 'craftroq-forms' ), field.first_placeholder ], [ __( 'Middle', 'craftroq-forms' ), field.middle_placeholder ], [ __( 'Last', 'craftroq-forms' ), field.last_placeholder ] ],
		}[ field.format || 'first_last' ] || [];

		return parts.length ? subFields( parts ) : fakeInput( field );
	};

	previews.address = function ( field ) {
		var parts = [ [ __( 'Street address', 'craftroq-forms' ) ] ];
		if ( field.show_line2 ) {
			parts.push( [ __( 'Address line 2', 'craftroq-forms' ) ] );
		}
		parts.push( [ __( 'City', 'craftroq-forms' ) ] );
		if ( field.show_state ) {
			parts.push( [ __( 'State / Region', 'craftroq-forms' ) ] );
		}
		parts.push( [ __( 'Postal code', 'craftroq-forms' ) ] );
		if ( field.show_country ) {
			parts.push( [ __( 'Country', 'craftroq-forms' ) ] );
		}
		return subFields( parts, field.show_line2 ? 2 : 1 );
	};

	previews.hidden = function ( field ) {
		return h( 'div', { class: 'crb-preview-ghost' }, [
			icon( 'eye-off', 16 ),
			h( 'span', { text: __( 'Hidden field', 'craftroq-forms' ) + ( field.default_value ? ' · ' + field.default_value : '' ) } ),
		] );
	};

	previews.consent = function ( field ) {
		var text = safeHtml( field.consent_text );
		text.classList.add( 'crb-preview-consent__text' );
		return h( 'div', { class: 'crb-preview-consent' }, [ h( 'span', { class: 'crb-fake-checkbox' } ), text ] );
	};

	previews.html = function ( field ) {
		return safeHtml( field.content );
	};

	previews.section = function ( field ) {
		return h( 'div', { class: 'crb-preview-section' + ( field.divider ? ' has-divider' : '' ) }, [
			h( 'h3', { text: field.label || '', title: __( 'Double-click to rename', 'craftroq-forms' ) } ),
			field.description ? h( 'p', { text: field.description } ) : null,
		] );
	};

	previews.file = function ( field ) {
		return h( 'div', { class: 'crb-preview-drop' }, [
			h( 'span', { class: 'crb-preview-drop__icon' }, [ icon( 'upload', 20 ) ] ),
			h( 'strong', { text: field.multiple ? __( 'Drop files here or browse', 'craftroq-forms' ) : __( 'Drop a file here or browse', 'craftroq-forms' ) } ),
			h( 'small', { text: ( field.extensions || '' ) + ( field.max_size ? ' · ' + __( 'max', 'craftroq-forms' ) + ' ' + field.max_size + ' MB' : '' ) } ),
		] );
	};

	previews.rating = function ( field ) {
		var stars = Math.min( 10, Math.max( 2, parseInt( field.stars, 10 ) || 5 ) );
		var row = h( 'div', { class: 'crb-preview-rating' } );
		for ( var i = 0; i < stars; i++ ) {
			row.appendChild( icon( 'star', 26 ) );
		}
		return row;
	};

	previews.range = function ( field ) {
		var min = Number( field.min ) || 0;
		var max = Number( field.max ) || 100;
		var value = field.default_value === '' || field.default_value === undefined ? min : Number( field.default_value );
		var pct = Math.max( 0, Math.min( 100, ( value - min ) / ( ( max - min ) || 1 ) * 100 ) );
		return h( 'div', { class: 'crb-preview-range' }, [
			h( 'div', { class: 'crb-preview-range__track' }, [ h( 'span', { style: { width: pct + '%' } } ), h( 'i', { style: { left: pct + '%' } } ) ] ),
			h( 'span', { class: 'crb-preview-range__value', text: ( field.prefix || '' ) + value + ( field.suffix || '' ) } ),
		] );
	};

	previews.signature = function () {
		return h( 'div', { class: 'crb-preview-signature' }, [ icon( 'pen', 18 ), h( 'span', { text: __( 'Sign here', 'craftroq-forms' ) } ) ] );
	};

	previews.page_break = function ( field ) {
		return h( 'div', { class: 'crb-preview-break' }, [
			h( 'span', { class: 'crb-preview-break__line' } ),
			h( 'span', { class: 'crb-preview-break__label' }, [ icon( 'page-break', 15 ), __( 'Page break', 'craftroq-forms' ) + ( field.label ? ' · ' + field.label : '' ) ] ),
			h( 'span', { class: 'crb-preview-break__line' } ),
		] );
	};

	function money( amount ) {
		var c = data.currency || { symbol: '$', decimals: 2, after: false };
		var number = Number( amount || 0 ).toFixed( c.decimals );
		return c.after ? number + c.symbol : c.symbol + number;
	}

	/** Mirrors Calculation::affix(): a space before words, none before symbols. */
	function affix( text, suffix ) {
		text = text || '';
		if ( ! text ) {
			return '';
		}
		var edge = suffix ? text.charAt( 0 ) : text.charAt( text.length - 1 );
		if ( ! /[\p{L}\p{N}]/u.test( edge ) ) {
			return text;
		}
		return suffix ? ' ' + text : text + ' ';
	}

	previews.calculation = function ( field ) {
		return h( 'div', { class: 'crb-preview-calc' }, [
			h( 'span', { class: 'crb-preview-calc__value', text: field.format === 'currency' ? money( 0 ) : affix( field.prefix, false ) + '0' + affix( field.suffix, true ) } ),
			h( 'code', { text: field.formula || __( 'No formula yet', 'craftroq-forms' ) } ),
		] );
	};

	previews.total = function () {
		return h( 'div', { class: 'crb-preview-total' }, [ h( 'span', { text: __( 'Calculated from the products above', 'craftroq-forms' ) } ), h( 'strong', { text: money( 0 ) } ) ] );
	};

	previews.product = function ( field ) {
		var kind = field.product_type || 'single';
		var body;
		if ( kind === 'single' ) {
			body = h( 'strong', { class: 'crb-preview-price', text: money( field.price ) } );
		} else if ( kind === 'user' ) {
			body = h( 'div', { class: 'crb-preview-input', text: ( data.currency || {} ).symbol + ' ' + __( 'Amount', 'craftroq-forms' ) } );
		} else {
			body = h( 'ul', { class: 'crb-preview-choices' }, ( field.choices || [] ).map( function ( c ) {
				return h( 'li', { class: 'crb-preview-product-option' }, [ h( 'span', { class: kind === 'radio' ? 'crb-fake-radio' + ( c.selected ? ' is-checked' : '' ) : 'crb-pill' } ), h( 'span', { text: c.label } ), h( 'strong', { text: money( c.value ) } ) ] );
			} ) );
		}
		return h( 'div', { class: 'crb-preview-product' }, [ body, field.show_quantity ? h( 'span', { class: 'crb-preview-qty', text: __( 'Qty', 'craftroq-forms' ) + ' 1' } ) : null ] );
	};

	previews.repeater = function ( field ) {
		var columns = field.columns || [];
		return h( 'div', { class: 'crb-preview-repeater' }, [
			h( 'div', { class: 'crb-preview-repeater__row' }, columns.map( function ( col ) {
				return h( 'div', { class: 'crb-preview-sub' }, [ h( 'small', { text: ( col.label || '' ) + ( col.required ? ' *' : '' ) } ), h( 'div', { class: 'crb-preview-input' } ) ] );
			} ) ),
			h( 'span', { class: 'crb-preview-repeater__add', text: '+ ' + ( field.add_text || __( 'Add another', 'craftroq-forms' ) ) } ),
		] );
	};

	/** Types without a label or description of their own in the preview. */
	var BARE_PREVIEW = [ 'section', 'html', 'hidden', 'page_break' ];

	function fieldPreview( field ) {
		var config = fieldType( field.type );

		if ( ! config ) {
			return h( 'div', { class: 'crb-preview-ghost is-warning' }, [
				icon( 'lock', 16 ),
				h( 'span', { text: __( 'This field needs an add-on that is not active. It is kept but not shown on the site.', 'craftroq-forms' ) } ),
			] );
		}

		var render = previews[ field.type ];
		var body = render ? render( field ) : h( 'div', { class: 'crb-preview-input', text: config.label } );

		if ( BARE_PREVIEW.indexOf( field.type ) !== -1 || ! config.isInput ) {
			return body;
		}

		return h( 'div', { class: 'crb-preview' }, [
			h( 'div', { class: 'crb-preview-label' + ( field.hide_label ? ' is-hidden-label' : '' ) }, [
				h( 'span', { class: 'crb-preview-label__text', text: field.label || '', title: __( 'Double-click to rename', 'craftroq-forms' ) } ),
				field.required ? h( 'span', { class: 'crb-required', text: '*' } ) : null,
				field.hide_label ? h( 'span', { class: 'crb-pill', text: __( 'label hidden', 'craftroq-forms' ) } ) : null,
			] ),
			body,
			field.description ? h( 'p', { class: 'crb-preview-description', text: field.description } ) : null,
		] );
	}

	/* =========================================================
	 * Shell
	 * ======================================================= */

	function iconButton( name, label, action, extra ) {
		return h( 'button', Object.assign( {
			type: 'button',
			class: 'crb-tool',
			title: label,
			'aria-label': label,
			dataset: { action: action },
		}, extra || {} ), [ icon( name, 18 ) ] );
	}

	function renderShell() {
		root.textContent = '';
		root.classList.add( 'is-ready' );

		var title = h( 'input', {
			type: 'text',
			class: 'crb-title',
			value: state.form.title,
			'aria-label': __( 'Form name', 'craftroq-forms' ),
			on: {
				input: function () {
					state.form.title = title.value;
					var canvasTitle = root.querySelector( '.crb-canvas__title' );
					if ( canvasTitle ) {
						canvasTitle.textContent = title.value;
					}
					markDirty();
				},
				keydown: function ( event ) {
					if ( event.key === 'Enter' ) {
						title.blur();
					}
				},
			},
		} );

		var statusText = h( 'span', { text: state.form.status === 'publish' ? __( 'Active', 'craftroq-forms' ) : __( 'Inactive', 'craftroq-forms' ) } );
		var status = h( 'input', {
			type: 'checkbox',
			id: 'crb-status',
			checked: state.form.status === 'publish',
			on: {
				change: function () {
					state.form.status = status.checked ? 'publish' : 'draft';
					statusText.textContent = status.checked ? __( 'Active', 'craftroq-forms' ) : __( 'Inactive', 'craftroq-forms' );
					markDirty( true );
				},
			},
		} );

		var shortcode = '[crforms id="' + state.form.id + '"]';
		var copyButton = h( 'button', {
			type: 'button',
			class: 'crb-shortcode',
			title: __( 'Copy shortcode', 'craftroq-forms' ),
			on: {
				click: function () {
					copy( shortcode );
					copyButton.classList.add( 'is-copied' );
					setTimeout( function () {
						copyButton.classList.remove( 'is-copied' );
					}, 1600 );
					toast( __( 'Shortcode copied', 'craftroq-forms' ), { icon: 'copy' } );
				},
			},
		}, [ h( 'code', { text: shortcode } ), h( 'span', { class: 'crb-shortcode__icon' }, [ icon( 'copy', 14 ), icon( 'check', 14 ) ] ) ] );

		var tabs = h( 'nav', { class: 'crb-tabs', 'aria-label': __( 'Builder sections', 'craftroq-forms' ) }, [
			h( 'span', { class: 'crb-tabs__pill', 'aria-hidden': 'true' } ),
			tabButton( 'fields', __( 'Fields', 'craftroq-forms' ), 'layout' ),
			tabButton( 'settings', __( 'Settings', 'craftroq-forms' ), 'settings' ),
		] );

		var devices = h( 'div', { class: 'crb-devices', role: 'group', 'aria-label': __( 'Preview width', 'craftroq-forms' ) }, [
			deviceButton( 'desktop', 'monitor', __( 'Desktop', 'craftroq-forms' ) ),
			deviceButton( 'tablet', 'tablet', __( 'Tablet', 'craftroq-forms' ) ),
			deviceButton( 'mobile', 'smartphone', __( 'Mobile', 'craftroq-forms' ) ),
		] );

		var topbar = h( 'header', { class: 'crb-topbar' }, [
			h( 'div', { class: 'crb-topbar__left' }, [
				h( 'a', { href: data.formsUrl, class: 'crb-back', title: __( 'All forms', 'craftroq-forms' ) }, [ icon( 'arrow-left', 18 ), h( 'span', { class: 'screen-reader-text', text: __( 'All forms', 'craftroq-forms' ) } ) ] ),
				h( 'div', { class: 'crb-title-wrap' }, [ title, h( 'span', { class: 'crb-save-state', 'aria-live': 'polite' } ) ] ),
			] ),
			tabs,
			h( 'div', { class: 'crb-topbar__right' }, [
				h( 'div', { class: 'crb-tool-group' }, [
					iconButton( 'undo', __( 'Undo (Ctrl+Z)', 'craftroq-forms' ), 'undo', { on: { click: undo } } ),
					iconButton( 'redo', __( 'Redo (Ctrl+Shift+Z)', 'craftroq-forms' ), 'redo', { on: { click: redo } } ),
				] ),
				devices,
				h( 'label', { class: 'crb-toggle crb-status', for: 'crb-status' }, [ status, h( 'span', { class: 'crb-toggle__track', 'aria-hidden': 'true' } ), statusText ] ),
				copyButton,
				iconButton( 'keyboard', __( 'Keyboard shortcuts (?)', 'craftroq-forms' ), 'shortcuts', { on: { click: toggleShortcuts } } ),
				h( 'a', { href: data.entriesUrl, class: 'crb-btn crb-btn--ghost' }, [ icon( 'inbox', 16 ), h( 'span', { class: 'crb-btn__text', text: __( 'Entries', 'craftroq-forms' ) } ) ] ),
				h( 'button', { type: 'button', class: 'crb-btn crb-btn--secondary', on: { click: preview } }, [ icon( 'eye', 16 ), h( 'span', { class: 'crb-btn__text', text: __( 'Preview', 'craftroq-forms' ) } ) ] ),
				h( 'button', { type: 'button', class: 'crb-btn crb-btn--primary crb-save', on: { click: function () { save().catch( function () {} ); } } }, [
					h( 'span', { class: 'crb-save__spinner', 'aria-hidden': 'true' } ),
					h( 'span', { class: 'crb-save__check', 'aria-hidden': 'true' }, [ icon( 'check', 16 ) ] ),
					h( 'span', { class: 'crb-save__text', text: __( 'Save', 'craftroq-forms' ) } ),
				] ),
			] ),
		] );

		root.appendChild( topbar );
		root.appendChild( h( 'div', { class: 'crb-body' }, [
			h( 'aside', { class: 'crb-sidebar', 'aria-label': __( 'Builder panel', 'craftroq-forms' ) } ),
			h( 'main', { class: 'crb-main' } ),
		] ) );
		root.appendChild( h( 'div', { class: 'crb-toasts', 'aria-live': 'polite' } ) );

		requestAnimationFrame( moveTabPill );
		window.addEventListener( 'resize', moveTabPill );
		updateSaveState();
		updateHistoryButtons();
	}

	function moveTabPill() {
		var pill = root.querySelector( '.crb-tabs__pill' );
		var active = root.querySelector( '.crb-tab.is-active' );
		if ( pill && active ) {
			pill.style.width = active.offsetWidth + 'px';
			pill.style.transform = 'translateX(' + ( active.offsetLeft - 4 ) + 'px)';
		}
	}

	function tabButton( tab, label, iconName ) {
		return h( 'button', {
			type: 'button',
			class: 'crb-tab' + ( state.tab === tab ? ' is-active' : '' ),
			'aria-pressed': state.tab === tab ? 'true' : 'false',
			dataset: { tab: tab },
			on: {
				click: function () {
					if ( state.tab === tab ) {
						return;
					}
					state.tab = tab;
					all( root, '.crb-tab' ).forEach( function ( button ) {
						var active = button.dataset.tab === tab;
						button.classList.toggle( 'is-active', active );
						button.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
					} );
					moveTabPill();
					render( true );
				},
			},
		}, [ icon( iconName, 16 ), h( 'span', { text: label } ) ] );
	}

	function deviceButton( device, iconName, label ) {
		return h( 'button', {
			type: 'button',
			class: 'crb-device' + ( state.device === device ? ' is-active' : '' ),
			title: label,
			'aria-label': label,
			'aria-pressed': state.device === device ? 'true' : 'false',
			dataset: { device: device },
			on: {
				click: function () {
					state.device = device;
					all( root, '.crb-device' ).forEach( function ( b ) {
						b.classList.toggle( 'is-active', b.dataset.device === device );
						b.setAttribute( 'aria-pressed', b.dataset.device === device ? 'true' : 'false' );
					} );
					var canvas = root.querySelector( '.crb-canvas' );
					if ( canvas ) {
						canvas.dataset.device = device;
					}
				},
			},
		}, [ icon( iconName, 17 ) ] );
	}

	function render( transition ) {
		var sidebar = root.querySelector( '.crb-sidebar' );
		var main = root.querySelector( '.crb-main' );
		var scroll = main.scrollTop;
		sidebar.textContent = '';
		main.textContent = '';
		root.classList.toggle( 'is-settings', state.tab === 'settings' );

		if ( state.tab === 'settings' ) {
			renderSettingsNav( sidebar );
			renderSettings( main );
		} else {
			renderSidebar( sidebar );
			renderCanvas( main );
			main.scrollTop = scroll;
		}

		if ( transition ) {
			animate( main.firstChild, [ { opacity: 0, transform: 'translateY(8px)' }, { opacity: 1, transform: 'none' } ], { duration: 280 } );
			animate( sidebar.firstChild, [ { opacity: 0 }, { opacity: 1 } ], { duration: 220 } );
		}
	}

	/* =========================================================
	 * Fields tab: palette and options
	 * ======================================================= */

	function renderSidebar( sidebar, direction ) {
		var tabs = h( 'div', { class: 'crb-panel-tabs' + ( state.panel === 'options' ? ' is-second' : '' ), role: 'tablist' }, [
			panelTab( 'add', __( 'Add fields', 'craftroq-forms' ), 'plus' ),
			panelTab( 'options', __( 'Field options', 'craftroq-forms' ), 'sliders' ),
			h( 'span', { class: 'crb-panel-tabs__line', 'aria-hidden': 'true' } ),
		] );
		sidebar.appendChild( tabs );

		var body = h( 'div', { class: 'crb-panel' } );
		sidebar.appendChild( body );

		if ( state.panel === 'options' ) {
			renderOptions( body );
		} else {
			renderPalette( body );
		}

		if ( direction ) {
			animate( body, [ { opacity: 0, transform: 'translateX(' + ( direction * 18 ) + 'px)' }, { opacity: 1, transform: 'none' } ], { duration: 260 } );
		}
	}

	function panelTab( panel, label, iconName ) {
		return h( 'button', {
			type: 'button',
			role: 'tab',
			class: 'crb-panel-tab' + ( state.panel === panel ? ' is-active' : '' ),
			'aria-selected': state.panel === panel ? 'true' : 'false',
			on: {
				click: function () {
					if ( state.panel === panel ) {
						return;
					}
					state.panel = panel;
					renderSidebar( clear( root.querySelector( '.crb-sidebar' ) ), panel === 'options' ? 1 : -1 );
				},
			},
		}, [ icon( iconName, 15 ), h( 'span', { text: label } ) ] );
	}

	function clear( el ) {
		el.textContent = '';
		return el;
	}

	function renderPalette( body ) {
		var search = h( 'input', {
			type: 'search',
			class: 'crb-input',
			placeholder: __( 'Search fields…', 'craftroq-forms' ),
			'aria-label': __( 'Search fields', 'craftroq-forms' ),
		} );
		body.appendChild( h( 'div', { class: 'crb-palette-search' }, [ icon( 'search', 16 ), search, h( 'kbd', { text: '/' } ) ] ) );

		var groups = {};
		Object.keys( data.groups ).forEach( function ( group ) {
			groups[ group ] = [];
		} );

		Object.keys( data.fieldTypes ).forEach( function ( type ) {
			var config = data.fieldTypes[ type ];
			( groups[ config.group ] = groups[ config.group ] || [] ).push( config );
		} );

		// Stagger the palette in once; later re-renders must not flicker.
		var delay = 0;
		if ( state.paletteShown ) {
			body.classList.add( 'no-stagger' );
		}
		state.paletteShown = true;

		Object.keys( groups ).forEach( function ( group ) {
			var items = groups[ group ].sort( function ( a, b ) {
				return ( a.order || 0 ) - ( b.order || 0 );
			} );
			if ( ! items.length ) {
				return;
			}

			var grid = h( 'div', { class: 'crb-palette' } );
			items.forEach( function ( config ) {
				var item = paletteItem( config );
				item.style.animationDelay = ( delay++ * 14 ) + 'ms';
				grid.appendChild( item );
			} );

			var collapsed = !! state.collapsed[ group ];
			var section;
			var heading = h( 'button', {
				type: 'button',
				class: 'crb-palette-group__title',
				'aria-expanded': collapsed ? 'false' : 'true',
				on: {
					click: function () {
						var nowCollapsed = ! state.collapsed[ group ];
						state.collapsed[ group ] = nowCollapsed;
						section.classList.toggle( 'is-collapsed', nowCollapsed );
						heading.setAttribute( 'aria-expanded', nowCollapsed ? 'false' : 'true' );
					},
				},
			}, [ h( 'span', { text: data.groups[ group ] || group } ), h( 'span', { class: 'crb-palette-group__count', text: String( items.length ) } ), icon( 'chevron-down', 15 ) ] );

			section = h( 'div', { class: 'crb-palette-group' + ( collapsed ? ' is-collapsed' : '' ), dataset: { group: group } }, [
				heading,
				h( 'div', { class: 'crb-palette-group__body' }, [ h( 'div', { class: 'crb-palette-group__inner' }, [ grid ] ) ] ),
			] );
			body.appendChild( section );
		} );

		var empty = h( 'p', { class: 'crb-palette-empty', hidden: true, text: __( 'No fields match your search.', 'craftroq-forms' ) } );
		body.appendChild( empty );

		search.addEventListener( 'input', function () {
			var term = search.value.trim().toLowerCase();
			var anyShown = false;
			all( body, '.crb-palette-item' ).forEach( function ( item ) {
				item.hidden = term !== '' && item.textContent.toLowerCase().indexOf( term ) === -1;
			} );
			all( body, '.crb-palette-group' ).forEach( function ( group ) {
				var shown = all( group, '.crb-palette-item' ).some( function ( item ) { return ! item.hidden; } );
				group.hidden = ! shown;
				group.classList.toggle( 'is-searching', term !== '' );
				anyShown = anyShown || shown;
			} );
			empty.hidden = anyShown;
		} );

		search.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' ) {
				var first = body.querySelector( '.crb-palette-item:not([hidden])' );
				if ( first ) {
					first.click();
				}
			} else if ( event.key === 'Escape' ) {
				search.value = '';
				search.dispatchEvent( new Event( 'input' ) );
				search.blur();
			}
		} );

		$( body ).find( '.crb-palette-item' ).draggable( {
			// The items are buttons, which jQuery UI refuses to drag by default.
			cancel: false,
			connectToSortable: '.crb-fields',
			// jQuery UI drops this helper into the list, so it carries the type.
			helper: function () {
				var config = fieldType( this.dataset.type );
				return $( h( 'div', { class: 'crb-drag-helper', dataset: { newType: this.dataset.type } }, [ h( 'span', { class: 'crb-drag-helper__icon' }, [ icon( config.icon, 16 ) ] ), h( 'span', { text: config.label } ) ] ) );
			},
			revert: 'invalid',
			revertDuration: 200,
			cursorAt: { left: 24, top: 20 },
			appendTo: root,
			zIndex: 100000,
			start: function () {
				root.classList.add( 'is-dragging' );
			},
			stop: function () {
				root.classList.remove( 'is-dragging' );
			},
		} );
	}

	function paletteItem( config ) {
		return h( 'button', {
			type: 'button',
			class: 'crb-palette-item',
			dataset: { type: config.type },
			title: __( 'Click or drag to add', 'craftroq-forms' ),
			on: {
				click: function ( event ) {
					addField( config.type, undefined, event.currentTarget );
				},
			},
		}, [ h( 'span', { class: 'crb-palette-item__icon' }, [ icon( config.icon, 18 ) ] ), h( 'span', { class: 'crb-palette-item__label', text: config.label } ) ] );
	}

	/** Flies a ghost of the palette item to the new field. */
	function fly( from, to ) {
		if ( reduceMotion || ! from || ! to || ! document.body.animate ) {
			return;
		}
		var a = from.getBoundingClientRect();
		var b = to.getBoundingClientRect();
		var ghost = from.cloneNode( true );
		ghost.classList.add( 'crb-fly' );
		Object.assign( ghost.style, { left: a.left + 'px', top: a.top + 'px', width: a.width + 'px', height: a.height + 'px' } );
		document.body.appendChild( ghost );
		ghost.animate( [
			{ transform: 'none', opacity: 1 },
			{ transform: 'translate(' + ( b.left + 16 - a.left ) + 'px,' + ( b.top + 12 - a.top ) + 'px) scale(0.9)', opacity: 0 },
		], { duration: 450, easing: EASE } ).finished.then( function () {
			ghost.remove();
		} );
	}

	function addField( type, index, source ) {
		var field = newField( type );

		if ( index === undefined ) {
			var selectedIndex = state.selected !== null ? fieldIndex( state.selected ) : -1;
			index = selectedIndex >= 0 ? selectedIndex + 1 : state.form.fields.length;
		}

		state.form.fields.splice( index, 0, field );
		markDirty( true );
		state.selected = field.id;
		state.panel = 'options';
		state.fieldTab = 'general';

		flip( render );

		var el = root.querySelector( '.crb-field[data-id="' + field.id + '"]' );
		if ( el ) {
			el.classList.add( 'is-new' );
			if ( el.scrollIntoView ) {
				el.scrollIntoView( { block: 'nearest', behavior: reduceMotion ? 'auto' : 'smooth' } );
			}
			fly( source, el );
		}
		emit( 'fieldAdded', field );
	}

	function select( id, scroll ) {
		var panel = id === null ? 'add' : 'options';
		var direction = state.panel !== panel ? ( id === null ? -1 : 1 ) : 0;
		state.selected = id;
		state.panel = panel;
		state.fieldTab = 'general';

		all( root, '.crb-field' ).forEach( function ( el ) {
			var selected = parseInt( el.dataset.id, 10 ) === id;
			el.classList.toggle( 'is-selected', selected );
			var button = el.querySelector( '.crb-field__select' );
			if ( button ) {
				button.setAttribute( 'aria-pressed', selected ? 'true' : 'false' );
			}
		} );
		renderSidebar( clear( root.querySelector( '.crb-sidebar' ) ), direction );

		if ( scroll && id !== null ) {
			var el = root.querySelector( '.crb-field[data-id="' + id + '"]' );
			if ( el && el.scrollIntoView ) {
				el.scrollIntoView( { block: 'nearest', behavior: reduceMotion ? 'auto' : 'smooth' } );
			}
		}
	}

	function renderOptions( body ) {
		var field = state.selected !== null ? findField( state.selected ) : null;

		if ( ! field ) {
			body.appendChild( h( 'div', { class: 'crb-empty-panel' }, [
				h( 'span', { class: 'crb-empty-panel__icon' }, [ icon( 'sliders', 24 ) ] ),
				h( 'strong', { text: __( 'No field selected', 'craftroq-forms' ) } ),
				h( 'p', { text: __( 'Click a field in your form to change its label, options and behaviour.', 'craftroq-forms' ) } ),
			] ) );
			return;
		}

		var config = fieldType( field.type );

		body.appendChild( h( 'div', { class: 'crb-options-head' }, [
			h( 'span', { class: 'crb-type-tile' }, [ icon( config ? config.icon : 'lock', 18 ) ] ),
			h( 'div', { class: 'crb-options-head__text' }, [
				h( 'strong', { text: config ? config.label : field.type } ),
				h( 'span', { text: __( 'Field ID', 'craftroq-forms' ) + ' ' + field.id } ),
			] ),
			config ? iconButton( 'copy', __( 'Duplicate (Ctrl+D)', 'craftroq-forms' ), 'duplicate-field', { on: { click: function () { duplicateField( field.id ); } } } ) : null,
			iconButton( 'trash', __( 'Delete (Del)', 'craftroq-forms' ), 'delete-field', { class: 'crb-tool is-danger', on: { click: function () { removeField( field.id ); } } } ),
			iconButton( 'x', __( 'Close (Esc)', 'craftroq-forms' ), 'close-field', { on: { click: function () { select( null ); } } } ),
		] ) );

		if ( ! config ) {
			body.appendChild( h( 'p', { class: 'crb-control__help', text: __( 'Activate the add-on that provides this field to edit it.', 'craftroq-forms' ) } ) );
			return;
		}

		var tabsUsed = Object.keys( data.fieldTabs ).filter( function ( tab ) {
			return Object.keys( config.controls ).some( function ( key ) {
				return ( config.controls[ key ].tab || 'general' ) === tab;
			} );
		} );

		if ( tabsUsed.indexOf( state.fieldTab ) === -1 ) {
			state.fieldTab = tabsUsed[ 0 ] || 'general';
		}

		var container = h( 'div', { class: 'crb-controls' } );
		var warning = h( 'div', { class: 'crb-callout crb-field-warning', 'aria-live': 'polite' } );

		function checkField() {
			var problem = fieldProblem( field );
			warning.hidden = ! problem;
			warning.textContent = '';
			if ( problem ) {
				warning.appendChild( icon( 'alert', 18 ) );
				warning.appendChild( h( 'span', { text: problem } ) );
			}
		}

		function draw() {
			renderControls( container, config.controls, field, function () {
				markDirty();
				refreshField( field.id );
				checkField();
			}, {
				prefix: 'crb-field-' + field.id,
				field: field,
				filter: function ( def ) {
					return ( def.tab || 'general' ) === state.fieldTab;
				},
			} );
			emit( 'optionsRendered', { field: field, container: container, tab: state.fieldTab } );
		}

		if ( tabsUsed.length > 1 ) {
			var seg = segmented( tabsUsed.map( function ( tab ) {
				return { value: tab, label: data.fieldTabs[ tab ] };
			} ), state.fieldTab, function ( tab ) {
				state.fieldTab = tab;
				draw();
				animate( container, [ { opacity: 0, transform: 'translateY(6px)' }, { opacity: 1, transform: 'none' } ], { duration: 220 } );
			} );
			seg.classList.add( 'crb-subtabs' );
			body.appendChild( seg );
		}

		body.appendChild( warning );
		body.appendChild( container );
		checkField();
		draw();
	}

	/**
	 * A setup mistake the visitor would trip over, or ''.
	 */
	function fieldProblem( field ) {
		function blank( value ) {
			return value === undefined || value === null || String( value ).trim() === '';
		}

		if ( field.type === 'number' && ! blank( field.min ) && ! blank( field.max ) && Number( field.min ) > Number( field.max ) ) {
			return __( 'The minimum is larger than the maximum, so no number can be entered.', 'craftroq-forms' );
		}

		if ( field.type === 'date' && ! blank( field.min_date ) && ! blank( field.max_date ) ) {
			var now = new Date();
			var today = now.getFullYear() + '-' + ( '0' + ( now.getMonth() + 1 ) ).slice( -2 ) + '-' + ( '0' + now.getDate() ).slice( -2 );
			var min = String( field.min_date ).trim().toLowerCase() === 'today' ? today : String( field.min_date ).trim();
			var max = String( field.max_date ).trim().toLowerCase() === 'today' ? today : String( field.max_date ).trim();
			// YYYY-MM-DD strings compare in date order.
			if ( /^\d{4}-\d{2}-\d{2}$/.test( min ) && /^\d{4}-\d{2}-\d{2}$/.test( max ) && min > max ) {
				return __( 'The earliest date is after the latest date, so no date can be picked.', 'craftroq-forms' );
			}
		}

		var hasChoices = [ 'radio', 'checkbox', 'select' ].indexOf( field.type ) !== -1 || ( field.type === 'product' && [ 'radio', 'select' ].indexOf( field.product_type ) !== -1 );
		if ( hasChoices ) {
			var filled = ( Array.isArray( field.choices ) ? field.choices : [] ).some( function ( choice ) {
				return choice && ( ! blank( choice.label ) || ! blank( choice.value ) );
			} );
			if ( ! filled ) {
				return __( 'Add at least one choice, or visitors will have nothing to pick.', 'craftroq-forms' );
			}
		}

		return '';
	}

	/* =========================================================
	 * Canvas
	 * ======================================================= */

	function renderCanvas( main ) {
		var canvas = h( 'div', { class: 'crb-canvas', dataset: { device: state.device } } );
		var list = h( 'div', { class: 'crb-fields' } );

		canvas.appendChild( h( 'div', { class: 'crb-canvas__head' }, [
			h( 'h2', { class: 'crb-canvas__title', text: state.form.title } ),
			state.form.settings.description ? h( 'p', { class: 'crb-canvas__description', text: state.form.settings.description } ) : null,
		] ) );

		state.form.fields.forEach( function ( field ) {
			list.appendChild( canvasField( field ) );
		} );

		if ( ! state.form.fields.length ) {
			list.appendChild( h( 'div', { class: 'crb-empty' }, [
				h( 'span', { class: 'crb-empty__icon' }, [ icon( 'plus', 26 ) ] ),
				h( 'strong', { text: __( 'Your form is empty', 'craftroq-forms' ) } ),
				h( 'p', { text: __( 'Drag fields here, or click a field on the left to add it.', 'craftroq-forms' ) } ),
			] ) );
		}

		canvas.appendChild( list );
		canvas.appendChild( h( 'div', { class: 'crb-canvas__submit' }, [
			h( 'span', { class: 'crb-submit-preview', text: state.form.settings.submit_text || __( 'Submit', 'craftroq-forms' ) } ),
		] ) );

		var stage = h( 'div', { class: 'crb-stage' }, [ canvas ] );
		stage.addEventListener( 'click', function ( event ) {
			if ( ( event.target === stage || event.target === canvas ) && state.selected !== null ) {
				select( null );
			}
		} );
		main.appendChild( stage );

		$( list ).sortable( {
			items: '> .crb-field, > .crb-drag-helper',
			handle: '.crb-field__body, .crb-field__drag',
			cancel: '.crb-field__actions button, [contenteditable="true"]',
			placeholder: 'crb-sort-placeholder',
			tolerance: 'pointer',
			forcePlaceholderSize: true,
			revert: reduceMotion ? false : 180,
			scroll: true,
			start: function ( event, ui ) {
				root.classList.add( 'is-dragging' );
				ui.item.addClass( 'is-lifted' );
				ui.placeholder.attr( 'class', 'crb-sort-placeholder ' + ( ui.item.attr( 'class' ) || '' ).split( ' ' ).filter( function ( c ) {
					return c.indexOf( 'crb-w-' ) === 0;
				} ).join( ' ' ) );
			},
			stop: function ( event, ui ) {
				root.classList.remove( 'is-dragging' );
				ui.item.removeClass( 'is-lifted' );
				var fields = [];
				var added = null;
				var before = state.form.fields.map( function ( f ) { return f.id; } ).join( ',' );

				$( list ).children().each( function () {
					if ( this.dataset.newType && fieldType( this.dataset.newType ) ) {
						added = newField( this.dataset.newType );
						fields.push( added );
					} else if ( this.dataset.id ) {
						var field = findField( parseInt( this.dataset.id, 10 ) );
						if ( field ) {
							fields.push( field );
						}
					}
				} );

				state.form.fields = fields;

				if ( added ) {
					markDirty( true );
					state.selected = added.id;
					state.panel = 'options';
					state.fieldTab = 'general';
					render();
					var el = root.querySelector( '.crb-field[data-id="' + added.id + '"]' );
					if ( el ) {
						el.classList.add( 'is-new' );
					}
					emit( 'fieldAdded', added );
				} else if ( before !== fields.map( function ( f ) { return f.id; } ).join( ',' ) ) {
					markDirty( true );
					render();
				}
			},
		} );
	}

	function canvasField( field ) {
		var config = fieldType( field.type );
		var width = ( config && config.controls && config.controls.width ) ? ( field.width || '100' ) : '100';
		var selected = state.selected === field.id;
		var index = fieldIndex( field.id );

		var actions = h( 'div', { class: 'crb-field__actions' }, [
			h( 'span', { class: 'crb-field__drag', title: __( 'Drag to reorder', 'craftroq-forms' ) }, [ icon( 'grip', 15 ) ] ),
			h( 'button', {
				type: 'button',
				title: __( 'Move up (Alt+↑)', 'craftroq-forms' ),
				'aria-label': __( 'Move up', 'craftroq-forms' ),
				disabled: index === 0,
				on: { click: function () { moveField( field.id, -1 ); } },
			}, [ icon( 'chevron-up', 15 ) ] ),
			h( 'button', {
				type: 'button',
				title: __( 'Move down (Alt+↓)', 'craftroq-forms' ),
				'aria-label': __( 'Move down', 'craftroq-forms' ),
				disabled: index === state.form.fields.length - 1,
				on: { click: function () { moveField( field.id, 1 ); } },
			}, [ icon( 'chevron-down', 15 ) ] ),
			config ? h( 'button', {
				type: 'button',
				title: __( 'Duplicate (Ctrl+D)', 'craftroq-forms' ),
				'aria-label': __( 'Duplicate field', 'craftroq-forms' ),
				on: { click: function () { duplicateField( field.id ); } },
			}, [ icon( 'copy', 15 ) ] ) : null,
			h( 'button', {
				type: 'button',
				class: 'is-danger',
				title: __( 'Delete (Del)', 'craftroq-forms' ),
				'aria-label': __( 'Delete field', 'craftroq-forms' ),
				on: { click: function () { removeField( field.id ); } },
			}, [ icon( 'trash', 15 ) ] ),
		] );

		// The field is a group so its action buttons are not nested in another
		// button. Keyboard users select it with this button, which covers the
		// field but lets mouse clicks through (pointer-events: none).
		var selectButton = h( 'button', {
			type: 'button',
			class: 'crb-field__select',
			'aria-label': fieldLabel( field ) + ' (' + ( config ? config.label : field.type ) + ')',
			'aria-pressed': selected ? 'true' : 'false',
		} );

		var el = h( 'div', {
			class: 'crb-field crb-w-' + width + ( selected ? ' is-selected' : '' ) + ( config ? '' : ' is-missing' ),
			dataset: { id: String( field.id ), type: field.type },
			role: 'group',
			'aria-label': fieldLabel( field ),
			on: {
				click: function ( event ) {
					if ( event.target.closest( '.crb-field__actions' ) || event.target.isContentEditable ) {
						return;
					}
					if ( state.selected !== field.id ) {
						select( field.id );
					}
					// Keep focus on the canvas so Delete and the arrow keys act on this field.
					if ( event.target !== selectButton ) {
						selectButton.focus( { preventScroll: true } );
					}
				},
				dblclick: function ( event ) {
					var labelEl = event.target.closest( '.crb-preview-label__text, .crb-preview-section h3' );
					if ( labelEl ) {
						editLabel( field, labelEl );
					}
				},
			},
		}, [
			selectButton,
			h( 'span', { class: 'crb-field__badge' }, [ icon( config ? config.icon : 'lock', 12 ), h( 'span', { text: config ? config.label : field.type } ) ] ),
			h( 'div', { class: 'crb-field__body' }, [ fieldPreview( field ) ] ),
			actions,
		] );

		emit( 'canvasField', { field: field, element: el } );
		return el;
	}

	/** Inline label editing on the canvas. */
	function editLabel( field, labelEl ) {
		labelEl.contentEditable = 'true';
		labelEl.classList.add( 'is-editing' );
		labelEl.focus();
		var range = document.createRange();
		range.selectNodeContents( labelEl );
		var sel = window.getSelection();
		sel.removeAllRanges();
		sel.addRange( range );

		function finish( keep ) {
			labelEl.removeEventListener( 'blur', onBlur );
			labelEl.removeEventListener( 'keydown', onKey );
			labelEl.contentEditable = 'false';
			labelEl.classList.remove( 'is-editing' );
			var text = labelEl.textContent.trim();
			if ( keep && text !== ( field.label || '' ) ) {
				field.label = text;
				markDirty( true );
				if ( state.selected === field.id ) {
					var input = root.querySelector( '.crb-control[data-control="label"] input' );
					if ( input ) {
						input.value = text;
					}
				}
			}
			refreshField( field.id );
		}

		function onBlur() {
			finish( true );
		}

		function onKey( event ) {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
				finish( true );
			} else if ( event.key === 'Escape' ) {
				event.preventDefault();
				event.stopPropagation();
				finish( false );
			}
		}

		labelEl.addEventListener( 'blur', onBlur );
		labelEl.addEventListener( 'keydown', onKey );
	}

	function refreshField( id ) {
		var field = findField( id );
		var old = root.querySelector( '.crb-field[data-id="' + id + '"]' );
		if ( field && old ) {
			var hadFocus = old.querySelector( '.crb-field__select' ) === document.activeElement;
			old.replaceWith( canvasField( field ) );
			if ( hadFocus ) {
				focusField( id );
			}
		}
	}

	function duplicateField( id ) {
		var field = findField( id );
		if ( ! field ) {
			return;
		}
		var copyField = clone( field );
		copyField.id = nextFieldId();
		state.form.fields.splice( fieldIndex( id ) + 1, 0, copyField );
		markDirty( true );
		state.selected = copyField.id;
		state.panel = 'options';
		flip( render );
		var el = root.querySelector( '.crb-field[data-id="' + copyField.id + '"]' );
		if ( el ) {
			el.classList.add( 'is-new' );
			el.scrollIntoView( { block: 'nearest', behavior: reduceMotion ? 'auto' : 'smooth' } );
		}
		toast( __( 'Field duplicated', 'craftroq-forms' ), { icon: 'copy' } );
	}

	/**
	 * Where a field is referenced: {field:ID} tags in other fields and in the
	 * form settings, and field pickers set to it. Returns readable places.
	 */
	function fieldUsage( id ) {
		var tag = '{field:' + id + '}';
		var places = [];

		function uses( def, value ) {
			if ( def && def.type === 'field_select' && parseInt( value, 10 ) === id ) {
				return true;
			}
			return value !== undefined && JSON.stringify( value ).indexOf( tag ) !== -1;
		}

		function quote( text ) {
			return '“' + text + '”';
		}

		state.form.fields.forEach( function ( other ) {
			if ( other.id === id ) {
				return;
			}
			var defs = ( fieldType( other.type ) || {} ).controls || {};
			Object.keys( other ).forEach( function ( key ) {
				if ( key !== 'id' && uses( defs[ key ], other[ key ] ) ) {
					places.push( quote( fieldLabel( other ) ) + ': ' + ( defs[ key ] && defs[ key ].label ? defs[ key ].label : key ) );
				}
			} );
		} );

		var known = {};
		Object.keys( data.settingsSections ).forEach( function ( sectionId ) {
			var section = data.settingsSections[ sectionId ];
			var defs = section.controls || {};
			Object.keys( defs ).forEach( function ( key ) {
				var def = defs[ key ];
				var value = state.form.settings[ key ];
				known[ key ] = true;
				if ( def.type === 'repeater' && Array.isArray( value ) ) {
					value.forEach( function ( row, index ) {
						var name = row[ def.title_key ] || ( def.label + ' ' + ( index + 1 ) );
						Object.keys( row ).forEach( function ( sub ) {
							var subDef = ( def.controls || {} )[ sub ];
							if ( uses( subDef, row[ sub ] ) ) {
								places.push( def.label + ' ' + quote( name ) + ': ' + ( subDef && subDef.label ? subDef.label : sub ) );
							}
						} );
					} );
				} else if ( uses( def, value ) ) {
					places.push( section.label + ': ' + ( def.label || key ) );
				}
			} );
		} );

		// Settings no section shows, e.g. from an add-on that is switched off.
		Object.keys( state.form.settings ).forEach( function ( key ) {
			if ( ! known[ key ] && uses( null, state.form.settings[ key ] ) ) {
				places.push( __( 'Settings', 'craftroq-forms' ) + ': ' + key );
			}
		} );

		return places;
	}

	function removeField( id, confirmed ) {
		var field = findField( id );
		if ( ! field ) {
			return;
		}

		var places = confirmed ? [] : fieldUsage( id );
		if ( places.length ) {
			openDialog( 'delete-field', __( 'Delete a field that is in use?', 'craftroq-forms' ), h( 'div', { class: 'crb-dialog__body' }, [
				h( 'p', { text: __( 'Other parts of this form use this field. They will stop working until you update them.', 'craftroq-forms' ) } ),
				h( 'p', { class: 'crb-dialog__label', text: __( 'Used in:', 'craftroq-forms' ) } ),
				h( 'ul', { class: 'crb-dialog__list' }, places.map( function ( place ) {
					return h( 'li', { text: place } );
				} ) ),
			] ), [
				{ label: __( 'Cancel', 'craftroq-forms' ) },
				{ label: __( 'Delete field', 'craftroq-forms' ), danger: true, fn: function () { removeField( id, true ); } },
			] );
			return;
		}

		var el = root.querySelector( '.crb-field[data-id="' + id + '"]' );
		var index = fieldIndex( id );

		var done = function () {
			// A second delete of the same field (double-click, key repeat) lands here after the first removed it.
			if ( fieldIndex( id ) < 0 ) {
				return;
			}
			state.form.fields.splice( fieldIndex( id ), 1 );
			if ( state.selected === id ) {
				state.selected = null;
				state.panel = 'add';
			}
			markDirty( true );
			flip( render );
			emit( 'fieldRemoved', field );
			toast( __( 'Field deleted', 'craftroq-forms' ), {
				icon: 'trash',
				action: {
					label: __( 'Undo', 'craftroq-forms' ),
					fn: function () {
						// Ctrl+Z may already have brought it back.
						if ( findField( field.id ) ) {
							return;
						}
						state.form.fields.splice( Math.min( index, state.form.fields.length ), 0, field );
						markDirty( true );
						state.selected = field.id;
						state.panel = 'options';
						flip( render );
						var back = root.querySelector( '.crb-field[data-id="' + field.id + '"]' );
						if ( back ) {
							back.classList.add( 'is-new' );
						}
					},
				},
			} );
		};

		if ( el && ! reduceMotion ) {
			el.style.pointerEvents = 'none';
			animate( el, [ { opacity: 1, transform: 'none' }, { opacity: 0, transform: 'scale(0.96)' } ], { duration: 180, fill: 'forwards' } ).finished.then( done );
		} else {
			done();
		}
	}

	function moveField( id, delta ) {
		var index = fieldIndex( id );
		var target = index + delta;
		if ( index < 0 || target < 0 || target >= state.form.fields.length ) {
			return;
		}
		var moved = state.form.fields.splice( index, 1 )[ 0 ];
		state.form.fields.splice( target, 0, moved );
		markDirty( true );
		flip( render );
		var el = focusField( id );
		if ( el ) {
			el.scrollIntoView( { block: 'nearest', behavior: reduceMotion ? 'auto' : 'smooth' } );
		}
	}

	/** Focuses a canvas field's select button. Returns the field element. */
	function focusField( id ) {
		var el = root.querySelector( '.crb-field[data-id="' + id + '"]' );
		var button = el && el.querySelector( '.crb-field__select' );
		if ( button ) {
			button.focus( { preventScroll: true } );
		}
		return el;
	}

	/* =========================================================
	 * Settings tab
	 * ======================================================= */

	function renderSettingsNav( sidebar ) {
		var nav = h( 'nav', { class: 'crb-settings-nav', 'aria-label': __( 'Form settings', 'craftroq-forms' ) } );
		var ids = Object.keys( data.settingsSections );

		nav.appendChild( h( 'div', { class: 'crb-settings-nav__title', text: __( 'Form settings', 'craftroq-forms' ) } ) );

		ids.forEach( function ( id ) {
			var section = data.settingsSections[ id ];
			nav.appendChild( h( 'button', {
				type: 'button',
				class: 'crb-settings-nav__item' + ( state.section === id ? ' is-active' : '' ) + ( section.locked ? ' is-locked' : '' ),
				'aria-current': state.section === id ? 'true' : null,
				dataset: { section: id },
				on: {
					click: function () {
						if ( state.section === id ) {
							return;
						}
						state.section = id;
						all( nav, '.crb-settings-nav__item' ).forEach( function ( b ) {
							var active = b.dataset.section === id;
							b.classList.toggle( 'is-active', active );
							if ( active ) {
								b.setAttribute( 'aria-current', 'true' );
							} else {
								b.removeAttribute( 'aria-current' );
							}
						} );
						var main = root.querySelector( '.crb-main' );
						main.textContent = '';
						renderSettings( main );
						animate( main.firstChild, [ { opacity: 0, transform: 'translateY(8px)' }, { opacity: 1, transform: 'none' } ], { duration: 260 } );
					},
				},
			}, [
				h( 'span', { class: 'crb-settings-nav__icon' }, [ icon( section.icon || 'settings', 17 ) ] ),
				h( 'span', { text: section.label } ),
				section.locked ? h( 'span', { class: 'crb-pro-tag', text: 'Pro' } ) : null,
			] ) );
		} );

		sidebar.appendChild( nav );
	}

	function renderSettings( main ) {
		var section = data.settingsSections[ state.section ] || data.settingsSections.general;
		var panel = h( 'div', { class: 'crb-settings' } );

		panel.appendChild( h( 'div', { class: 'crb-settings__head' }, [
			h( 'span', { class: 'crb-type-tile is-large' }, [ icon( section.icon || 'settings', 20 ) ] ),
			h( 'h2', { class: 'crb-settings__title', text: section.label } ),
		] ) );

		if ( section.locked ) {
			panel.appendChild( h( 'div', { class: 'crb-locked' }, [
				h( 'span', { class: 'crb-locked__icon' }, [ icon( 'lock', 26 ) ] ),
				h( 'p', { text: section.description || '' } ),
				h( 'a', { href: data.upgradeUrl, target: '_blank', class: 'crb-btn crb-btn--primary' }, [ icon( 'sparkles', 16 ), h( 'span', { text: __( 'Upgrade to CraftRoq Forms Pro', 'craftroq-forms' ) } ) ] ),
			] ) );
			main.appendChild( h( 'div', { class: 'crb-stage' }, [ panel ] ) );
			return;
		}

		if ( state.section === 'spam' && data.captchaProvider === 'none' ) {
			panel.appendChild( h( 'div', { class: 'crb-callout' }, [
				icon( 'alert', 18 ),
				h( 'span', null, [ __( 'No CAPTCHA provider is set up yet. ', 'craftroq-forms' ), h( 'a', { href: data.settingsUrl, text: __( 'Add your keys in Settings.', 'craftroq-forms' ) } ) ] ),
			] ) );
		}

		var container = h( 'div', { class: 'crb-controls crb-controls--wide' } );
		panel.appendChild( container );

		renderControls( container, section.controls || {}, state.form.settings, function () {
			markDirty();
		}, { prefix: 'crb-setting' } );

		emit( 'settingsRendered', { section: state.section, container: container } );
		main.appendChild( h( 'div', { class: 'crb-stage' }, [ panel ] ) );
	}

	/* =========================================================
	 * Dialogs
	 * ======================================================= */

	var activeDialog = null;

	function closeDialog() {
		if ( ! activeDialog ) {
			return;
		}
		var current = activeDialog;
		activeDialog = null;
		document.removeEventListener( 'keydown', current.onKey, true );
		current.backdrop.classList.add( 'is-leaving' );
		setTimeout( function () {
			current.backdrop.remove();
		}, 180 );
		// Back to what opened it, unless that is gone (a deleted field, a redrawn panel).
		if ( current.trigger && current.trigger.focus && document.body.contains( current.trigger ) ) {
			current.trigger.focus( { preventScroll: true } );
		}
	}

	/**
	 * A modal dialog: keeps focus inside while open, closes on Escape or a
	 * click outside, and returns focus to the element that opened it.
	 *
	 * @param {string}  name    Identifies the dialog (e.g. 'shortcuts').
	 * @param {string}  title   Heading.
	 * @param {Element} content Body.
	 * @param {Array}   actions Buttons: { label, primary, danger, fn }. Each closes the dialog, then runs fn.
	 */
	function openDialog( name, title, content, actions ) {
		closeDialog();

		var trigger = document.activeElement;
		var titleId = 'crb-dialog-title-' + name;
		var box = h( 'div', { class: 'crb-dialog', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': titleId }, [
			h( 'div', { class: 'crb-dialog__head' }, [
				h( 'h2', { id: titleId, text: title } ),
				iconButton( 'x', __( 'Close', 'craftroq-forms' ), 'close-dialog', { on: { click: closeDialog } } ),
			] ),
			content,
			actions && actions.length ? h( 'div', { class: 'crb-dialog__actions' }, actions.map( function ( action ) {
				return h( 'button', {
					type: 'button',
					class: 'crb-btn ' + ( action.danger ? 'crb-btn--danger' : ( action.primary ? 'crb-btn--primary' : 'crb-btn--secondary' ) ),
					text: action.label,
					on: {
						click: function () {
							closeDialog();
							if ( action.fn ) {
								action.fn();
							}
						},
					},
				} );
			} ) ) : null,
		] );

		var backdrop = h( 'div', {
			class: 'crb-dialog-backdrop',
			on: {
				click: function ( event ) {
					if ( event.target === backdrop ) {
						closeDialog();
					}
				},
			},
		}, [ box ] );

		function onKey( event ) {
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				event.stopPropagation();
				closeDialog();
				return;
			}
			if ( event.key !== 'Tab' ) {
				return;
			}
			var focusable = all( box, 'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])' );
			if ( ! focusable.length ) {
				return;
			}
			var first = focusable[ 0 ];
			var last = focusable[ focusable.length - 1 ];
			if ( ! box.contains( document.activeElement ) ) {
				event.preventDefault();
				first.focus();
			} else if ( event.shiftKey && document.activeElement === first ) {
				event.preventDefault();
				last.focus();
			} else if ( ! event.shiftKey && document.activeElement === last ) {
				event.preventDefault();
				first.focus();
			}
		}

		activeDialog = { name: name, backdrop: backdrop, trigger: trigger, onKey: onKey };
		// Capture phase, so Escape closes the dialog before the builder's own shortcuts see it.
		document.addEventListener( 'keydown', onKey, true );
		root.appendChild( backdrop );

		var initial = box.querySelector( '.crb-dialog__actions .crb-btn--primary, .crb-dialog__actions .crb-btn--secondary' ) || box.querySelector( '.crb-tool' );
		initial.focus();
	}

	function toggleShortcuts() {
		if ( activeDialog && activeDialog.name === 'shortcuts' ) {
			closeDialog();
			return;
		}

		var mod = /Mac|iPhone|iPad/.test( navigator.platform ) ? '⌘' : 'Ctrl';
		var rows = [
			[ [ mod, 'S' ], __( 'Save', 'craftroq-forms' ) ],
			[ [ mod, 'Z' ], __( 'Undo', 'craftroq-forms' ) ],
			[ [ mod, '⇧', 'Z' ], __( 'Redo', 'craftroq-forms' ) ],
			[ [ mod, 'D' ], __( 'Duplicate selected field', 'craftroq-forms' ) ],
			[ [ 'Del' ], __( 'Delete selected field', 'craftroq-forms' ) ],
			[ [ '↑', '↓' ], __( 'Select previous / next field', 'craftroq-forms' ) ],
			[ [ 'Alt', '↑', '↓' ], __( 'Move selected field', 'craftroq-forms' ) ],
			[ [ __( 'Double-click', 'craftroq-forms' ) ], __( 'Rename a field on the canvas', 'craftroq-forms' ) ],
			[ [ '/' ], __( 'Search fields', 'craftroq-forms' ) ],
			[ [ 'Esc' ], __( 'Deselect / close', 'craftroq-forms' ) ],
		];

		openDialog( 'shortcuts', __( 'Keyboard shortcuts', 'craftroq-forms' ), h( 'dl', { class: 'crb-shortcuts' }, rows.map( function ( row ) {
			return h( 'div', null, [ h( 'dt', null, row[ 0 ].map( function ( key ) { return h( 'kbd', { text: key } ); } ) ), h( 'dd', { text: row[ 1 ] } ) ] );
		} ) ) );
	}

	/* =========================================================
	 * Saving
	 * ======================================================= */

	function updateSaveState() {
		if ( ! root ) {
			return;
		}
		var button = root.querySelector( '.crb-save' );
		var label = root.querySelector( '.crb-save-state' );

		if ( button ) {
			button.disabled = !! state.saving;
			button.classList.toggle( 'is-saving', !! state.saving );
			button.classList.toggle( 'is-dirty', state.dirty );
			button.querySelector( '.crb-save__text' ).textContent = state.saving ? __( 'Saving', 'craftroq-forms' ) : ( state.dirty ? __( 'Save', 'craftroq-forms' ) : __( 'Saved', 'craftroq-forms' ) );
		}

		if ( label ) {
			label.className = 'crb-save-state' + ( state.saving ? ' is-saving' : ( state.dirty ? ' is-dirty' : ' is-saved' ) );
			label.textContent = state.saving ? __( 'Saving…', 'craftroq-forms' ) : ( state.dirty ? __( 'Unsaved changes', 'craftroq-forms' ) : __( 'All changes saved', 'craftroq-forms' ) );
		}
	}

	/**
	 * Saves the form. Pass { overwrite: true } to save over changes made
	 * elsewhere since this builder loaded the form.
	 */
	function save( options ) {
		if ( state.saving ) {
			return state.saving;
		}

		var sent = snapshot();
		state.saving = apiFetch( {
			path: data.restPath,
			method: 'POST',
			data: {
				title: state.form.title,
				status: state.form.status,
				fields: state.form.fields,
				settings: state.form.settings,
				// The version this builder started from; the server refuses the save if it has moved on.
				updated_at: state.form.updated_at || '',
				force: !! ( options && options.overwrite === true ),
			},
		} ).then( function ( form ) {
			if ( ! form || ! Array.isArray( form.fields ) ) {
				throw new Error( __( 'The form could not be saved.', 'craftroq-forms' ) );
			}
			state.saving = false;
			// The stored version is now this one, whatever happens to the local edits below.
			state.form.updated_at = form.updated_at;
			clearErrorToasts();
			// Keep what the server stored (it cleans every value), unless something was edited while
			// the request was out: then keep those edits and stay unsaved.
			if ( snapshot() === sent ) {
				// Copy into the existing objects: the open options and settings panels are bound to them.
				form.fields.forEach( function ( field, index ) {
					if ( state.form.fields[ index ] ) {
						replaceContents( state.form.fields[ index ], field );
					} else {
						state.form.fields.push( field );
					}
				} );
				state.form.fields.length = form.fields.length;
				replaceContents( state.form.settings, form.settings );
				state.form.title = form.title;
				state.dirty = false;
			}
			updateSaveState();

			var button = root.querySelector( '.crb-save' );
			button.classList.add( 'is-success' );
			setTimeout( function () {
				button.classList.remove( 'is-success' );
			}, 1400 );

			if ( state.tab === 'fields' ) {
				// Refresh the canvas only, so focus stays in the options panel.
				var main = root.querySelector( '.crb-main' );
				var scroll = main.scrollTop;
				main.textContent = '';
				renderCanvas( main );
				main.scrollTop = scroll;
			}
			emit( 'saved', form );
			toast( __( 'Form saved', 'craftroq-forms' ), { type: 'success' } );
		} ).catch( function ( error ) {
			state.saving = false;
			updateSaveState();
			if ( error && error.code === 'crforms_conflict' ) {
				showConflict();
			} else {
				toast( ( error && error.message ) || __( 'The form could not be saved.', 'craftroq-forms' ), { type: 'error' } );
			}
			throw error;
		} );
		updateSaveState();

		return state.saving;
	}

	/** Someone saved this form in another tab or session: reload theirs, or keep ours. */
	function showConflict() {
		openDialog( 'conflict', __( 'This form was changed elsewhere', 'craftroq-forms' ), h( 'div', { class: 'crb-dialog__body' }, [
			h( 'p', { text: __( 'Someone saved this form in another tab or browser after you opened it. Your changes have not been saved.', 'craftroq-forms' ) } ),
			h( 'p', { text: __( 'Reload to get the latest version (your unsaved changes here will be lost), or overwrite it with your version (their changes will be lost).', 'craftroq-forms' ) } ),
		] ), [
			{
				label: __( 'Reload latest version', 'craftroq-forms' ),
				primary: true,
				fn: function () {
					// Leaving on purpose: skip the unsaved-changes prompt.
					state.dirty = false;
					window.location.reload();
				},
			},
			{
				label: __( 'Overwrite with my version', 'craftroq-forms' ),
				danger: true,
				fn: function () {
					save( { overwrite: true } ).catch( function () {} );
				},
			},
		] );
	}

	function replaceContents( target, source ) {
		Object.keys( target ).forEach( function ( key ) {
			delete target[ key ];
		} );
		Object.assign( target, source );
	}

	function preview() {
		var win = window.open( 'about:blank', '_blank' );
		var go = function () {
			if ( win ) {
				win.location = data.previewUrl;
			}
		};

		if ( state.dirty ) {
			save().then( go, function () {
				if ( win ) {
					win.close();
				}
			} );
		} else {
			go();
		}
	}

	function copy( text ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text );
			return;
		}
		var area = h( 'textarea', { value: text, style: { position: 'fixed', opacity: '0' } } );
		document.body.appendChild( area );
		area.select();
		document.execCommand( 'copy' );
		area.remove();
	}

	/* =========================================================
	 * Keyboard
	 * ======================================================= */

	function isTyping( target ) {
		return target.closest && target.closest( 'input, textarea, select, [contenteditable="true"]' );
	}

	function onKeydown( event ) {
		var mod = event.ctrlKey || event.metaKey;
		var key = event.key.toLowerCase();

		if ( mod && key === 's' ) {
			event.preventDefault();
			save().catch( function () {} ); // The error toast is already shown.
			return;
		}

		// An open dialog handles its own keys (Escape, Tab); the builder waits behind it.
		if ( activeDialog ) {
			if ( key === '?' && activeDialog.name === 'shortcuts' ) {
				closeDialog();
			}
			return;
		}

		if ( isTyping( event.target ) ) {
			return;
		}

		if ( mod && key === 'z' ) {
			event.preventDefault();
			if ( event.shiftKey ) {
				redo();
			} else {
				undo();
			}
			return;
		}

		if ( mod && key === 'y' ) {
			event.preventDefault();
			redo();
			return;
		}

		if ( key === '?' ) {
			toggleShortcuts();
			return;
		}

		if ( key === 'escape' ) {
			if ( state.selected !== null ) {
				select( null );
			}
			return;
		}

		if ( state.tab !== 'fields' ) {
			return;
		}

		if ( key === '/' ) {
			event.preventDefault();
			if ( state.panel !== 'add' ) {
				state.panel = 'add';
				renderSidebar( clear( root.querySelector( '.crb-sidebar' ) ), -1 );
			}
			var search = root.querySelector( '.crb-palette-search input' );
			if ( search ) {
				search.focus();
			}
			return;
		}

		// Delete and the arrow keys act on the canvas only, never on a focused button in the side panel.
		// Redrawing the canvas (duplicate, save, undo, sorting) drops focus to <body>; the keys still belong to the canvas then.
		var onCanvas = event.target === document.body || !! ( event.target.closest && event.target.closest( '.crb-main' ) );

		if ( state.selected === null ) {
			if ( key === 'arrowdown' && state.form.fields.length && onCanvas ) {
				event.preventDefault();
				select( state.form.fields[ 0 ].id, true );
				focusField( state.form.fields[ 0 ].id );
			}
			return;
		}

		var index = fieldIndex( state.selected );

		if ( mod && key === 'd' ) {
			event.preventDefault();
			duplicateField( state.selected );
		} else if ( ! onCanvas ) {
			return;
		} else if ( key === 'delete' || key === 'backspace' ) {
			event.preventDefault();
			removeField( state.selected );
		} else if ( event.altKey && ( key === 'arrowup' || key === 'arrowdown' ) ) {
			event.preventDefault();
			moveField( state.selected, key === 'arrowup' ? -1 : 1 );
		} else if ( key === 'arrowup' || key === 'arrowdown' ) {
			event.preventDefault();
			var next = state.form.fields[ index + ( key === 'arrowup' ? -1 : 1 ) ];
			if ( next ) {
				select( next.id, true );
				focusField( next.id );
			}
		}
	}

	/* =========================================================
	 * Public API and boot
	 * ======================================================= */

	window.CRFormsBuilder = {
		h: h,
		icon: icon,
		animate: animate,
		safeHtml: safeHtml,
		toast: function ( message, options ) {
			toast( message, options );
		},
		data: data,
		state: state,
		controls: controls,
		previews: previews,
		renderControls: renderControls,
		segmented: segmented,
		inputFields: inputFields,
		fieldLabel: fieldLabel,
		findField: findField,
		markDirty: markDirty,
		refreshField: refreshField,
		render: function () {
			render();
		},
		on: on,
		registerControl: function ( type, renderFn ) {
			controls[ type ] = renderFn;
		},
		registerPreview: function ( type, renderFn ) {
			previews[ type ] = renderFn;
		},
		save: save,
		undo: undo,
		redo: redo,
	};

	$( function () {
		root = document.getElementById( 'crforms-builder' );
		if ( ! root ) {
			return;
		}

		renderShell();
		render();
		record();
		emit( 'ready', state );

		document.addEventListener( 'keydown', onKeydown );

		window.addEventListener( 'beforeunload', function ( event ) {
			if ( state.dirty ) {
				event.preventDefault();
				event.returnValue = '';
			}
		} );
	} );
}( jQuery ) );
