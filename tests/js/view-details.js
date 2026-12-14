'use strict';
// Reads {"cases": [{"name", "view", "data"}]} on stdin and prints [{"name", "views", "defaultView", "details", "qrCopy"}]:
// the views the widget script offers and opens first (views(), defaultView()), what it shows, copies and links for the
// chosen view (viewDetails()), and what a click on the code copies (pickQr()).
// A case without "view" only reports views and defaultView.
const fs = require( 'fs' );
const widget = require( './load-widget.js' );

const input = JSON.parse( fs.readFileSync( 0, 'utf8' ) );
const out = input.cases.map( ( c ) => {
    const picked = c.view ? widget.pickQr( c.data, c.view ) : null;
    return {
        name: c.name, views: widget.views( c.data ), defaultView: widget.defaultView( c.data ),
        details: c.view ? widget.viewDetails( c.data, c.view ) : null, qrCopy: picked ? picked.copy : null
    };
} );
process.stdout.write( JSON.stringify( out ) );
