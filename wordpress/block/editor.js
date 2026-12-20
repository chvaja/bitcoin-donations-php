/* Editor side of the "Bitcoin Donation" block. Plain JavaScript, no build step: what you read is what runs.
   The only setting is the text of the donation button for this one block (empty = the site-wide text from the
   settings page); the preview is rendered by the server (the same code as on the site). */
( function ( blocks, element, blockEditor, components, serverSideRender, i18n ) {
    'use strict';

    var el = element.createElement;
    var __ = i18n.__;
    var info = window.bitcoinDonationsBlock || {};

    function Placeholder() {
        var text = info.canManage
            ? __( 'Finish the setup in Settings → Bitcoin Donations.', 'self-custody-donations-for-bitcoin' )
            : __( 'The site owner has not finished the setup yet.', 'self-custody-donations-for-bitcoin' );
        return el( 'p', null, text );
    }

    blocks.registerBlockType( 'bitcoin-donations/donation', {
        edit: function ( props ) {
            return el(
                'div',
                blockEditor.useBlockProps(),
                el(
                    blockEditor.InspectorControls,
                    null,
                    el(
                        components.PanelBody,
                        { title: __( 'Donation button', 'self-custody-donations-for-bitcoin' ) },
                        el( components.TextControl, {
                            label: __( 'Button text', 'self-custody-donations-for-bitcoin' ),
                            help: __( 'Leave empty to use the text from Settings → Bitcoin Donations.', 'self-custody-donations-for-bitcoin' ),
                            value: props.attributes.button,
                            maxLength: 40,
                            onChange: function ( value ) {
                                props.setAttributes( { button: value } );
                            }
                        } )
                    )
                ),
                el( serverSideRender, { block: 'bitcoin-donations/donation', attributes: props.attributes, EmptyResponsePlaceholder: Placeholder } )
            );
        },
        save: function () {
            return null;
        }
    } );
}( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n ) );
