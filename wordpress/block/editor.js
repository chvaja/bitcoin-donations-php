/* Editor side of the "Bitcoin Donation" block. Plain JavaScript, no build step: what you read is what runs.
   The block has no settings; the preview is rendered by the server (the same code as on the site). */
( function ( blocks, element, blockEditor, serverSideRender, i18n ) {
    'use strict';

    var el = element.createElement;
    var __ = i18n.__;
    var domain = 'self-hosted-bitcoin-donations';
    var info = window.bitcoinDonationsBlock || {};

    function Placeholder() {
        var text = info.canManage
            ? __( 'Finish the setup in Settings → Bitcoin Donations.', domain )
            : __( 'The site owner has not finished the setup yet.', domain );
        return el( 'p', null, text );
    }

    blocks.registerBlockType( 'bitcoin-donations/donation', {
        edit: function () {
            return el(
                'div',
                blockEditor.useBlockProps(),
                el( serverSideRender, { block: 'bitcoin-donations/donation', EmptyResponsePlaceholder: Placeholder } )
            );
        },
        save: function () {
            return null;
        }
    } );
}( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.serverSideRender, window.wp.i18n ) );
