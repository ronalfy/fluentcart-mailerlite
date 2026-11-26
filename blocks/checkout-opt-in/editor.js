( function ( blocks, element, blockEditor, components, i18n ) {
	var el = element.createElement;
	var useBlockProps = blockEditor.useBlockProps;
	var InspectorControls = blockEditor.InspectorControls;
	var TextControl = components.TextControl;
	var PanelBody = components.PanelBody;
	var __ = i18n.__;

	if ( blocks.getBlockType( 'mediaron/mailerlite-checkout-opt-in' ) ) {
		blocks.unregisterBlockType( 'mediaron/mailerlite-checkout-opt-in' );
	}

	blocks.registerBlockType( 'mediaron/mailerlite-checkout-opt-in', {
		apiVersion: 3,
		title: __( 'MailerLite checkout opt-in', 'mediaron-fluentcart-mailerlite' ),
		category: 'fluent-cart',
		ancestor: [ 'fluent-cart/checkout' ],
		attributes: {
			label: {
				type: 'string',
				default: 'Keep me informed about product news, updates, and special offers.'
			}
		},
		supports: {
			html: false,
			spacing: {
				margin: true,
				padding: true
			}
		},
		edit: function ( props ) {
			var label = props.attributes.label || __( 'Keep me informed about product news, updates, and special offers.', 'mediaron-fluentcart-mailerlite' );
			return el(
				'div',
				useBlockProps( { className: 'mediaron-mailerlite-opt-in' } ),
				el(
					InspectorControls,
					{},
					el(
						PanelBody,
						{ title: __( 'MailerLite', 'mediaron-fluentcart-mailerlite' ), initialOpen: true },
						el( TextControl, {
							label: __( 'Checkbox label', 'mediaron-fluentcart-mailerlite' ),
							value: label,
							onChange: function ( value ) {
								props.setAttributes( { label: value } );
							}
						} )
					)
				),
				el(
					'label',
					{ className: 'fct_input_label fct_input_label_checkbox' },
					el( 'input', { type: 'checkbox', disabled: true } ),
					' ',
					label
				)
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n );
