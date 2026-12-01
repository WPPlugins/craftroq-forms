/**
 * CraftRoq Form block for the block editor. No build step: plain wp.* globals.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var components = wp.components;
	var blockEditor = wp.blockEditor;
	var ServerSideRender = wp.serverSideRender;
	var config = window.crformsBlock || {};
	// Only people who can manage forms get links to the builder. Older pages
	// that don't pass the flag keep the links.
	var canManage = config.canManage !== false;

	/**
	 * The forms list: { forms: null while loading, else an array; error: message or ''. }
	 */
	function useForms() {
		var state = useState( { forms: null, error: '' } );
		var result = state[ 0 ];
		var setResult = state[ 1 ];

		useEffect( function () {
			wp.apiFetch( { path: '/craftroq-forms/v1/forms' } ).then( function ( forms ) {
				setResult( { forms: Array.isArray( forms ) ? forms : [], error: '' } );
			}, function ( error ) {
				setResult( { forms: [], error: ( error && error.message ) || __( 'The forms could not be loaded.', 'craftroq-forms' ) } );
			} );
		}, [] );

		return result;
	}

	function Edit( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var result = useForms();
		var forms = result.forms;
		var blockProps = blockEditor.useBlockProps();

		var options = [ { value: 0, label: __( '— Select a form —', 'craftroq-forms' ) } ].concat(
			( forms || [] ).map( function ( form ) {
				return { value: form.id, label: form.title + ( form.status === 'draft' ? ' (' + __( 'inactive', 'craftroq-forms' ) + ')' : '' ) };
			} )
		);

		var picker = el( components.SelectControl, {
			label: __( 'Form', 'craftroq-forms' ),
			value: attributes.formId,
			options: options,
			onChange: function ( value ) {
				setAttributes( { formId: parseInt( value, 10 ) || 0 } );
			},
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
		} );

		var inspector = el(
			blockEditor.InspectorControls,
			null,
			el(
				components.PanelBody,
				{ title: __( 'Form settings', 'craftroq-forms' ) },
				picker,
				el( 'div', { style: { height: 16 } } ),
				el( components.ToggleControl, {
					label: __( 'Show form title', 'craftroq-forms' ),
					checked: attributes.showTitle,
					onChange: function ( value ) {
						setAttributes( { showTitle: value } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( components.ToggleControl, {
					label: __( 'Show form description', 'craftroq-forms' ),
					checked: attributes.showDescription,
					onChange: function ( value ) {
						setAttributes( { showDescription: value } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				attributes.formId && canManage ? el(
					components.ExternalLink,
					{ href: config.editUrl + attributes.formId },
					__( 'Edit this form', 'craftroq-forms' )
				) : null
			)
		);

		if ( ! attributes.formId ) {
			var instructions = __( 'Choose the form to show.', 'craftroq-forms' );
			var content = picker;

			if ( result.error ) {
				instructions = __( 'The forms could not be loaded.', 'craftroq-forms' );
				content = el( components.Notice, { status: 'error', isDismissible: false }, result.error );
			} else if ( forms === null ) {
				content = el( components.Spinner );
			} else if ( ! forms.length ) {
				instructions = canManage
					? __( 'You have no forms yet.', 'craftroq-forms' )
					: __( 'There are no forms yet. Ask an administrator to create one.', 'craftroq-forms' );
				content = canManage
					? el( components.Button, { variant: 'primary', href: config.newFormUrl }, __( 'Create a form', 'craftroq-forms' ) )
					: null;
			}

			return el(
				'div',
				blockProps,
				inspector,
				el(
					components.Placeholder,
					{
						icon: 'feedback',
						label: __( 'CraftRoq Form', 'craftroq-forms' ),
						instructions: instructions,
					},
					content
				)
			);
		}

		return el(
			'div',
			blockProps,
			inspector,
			el(
				components.Disabled,
				null,
				el( ServerSideRender, {
					block: 'craftroq-forms/form',
					attributes: attributes,
				} )
			)
		);
	}

	wp.blocks.registerBlockType( 'craftroq-forms/form', {
		edit: Edit,
		save: function () {
			return null;
		},
	} );
}( window.wp ) );
