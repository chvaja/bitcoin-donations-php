'use strict';
// Reads {"cases": [{"name", "view", "data"}]} on stdin and prints [{"name", "view"}]: the view pickQr() actually returned.
const fs = require( 'fs' );
const widget = require( './load-widget.js' );

const input = JSON.parse( fs.readFileSync( 0, 'utf8' ) );
const out = input.cases.map( ( c ) => {
    const picked = widget.pickQr( c.data, c.view );
    return { name: c.name, view: picked ? picked.view : null };
} );
process.stdout.write( JSON.stringify( out ) );
