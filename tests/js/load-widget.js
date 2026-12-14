'use strict';
// Loads the real QR library and widget script into a bare sandbox (no DOM needed for the pure functions) and
// returns the window.BitcoinDonations object of the script.
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const publicDir = path.join( __dirname, '..', '..', 'public' );
const sandbox = {
    document: { currentScript: null, readyState: 'complete', querySelector: () => null, querySelectorAll: () => [], addEventListener() {} },
    window: {}
};
sandbox.window = sandbox;
vm.createContext( sandbox );
vm.runInContext( fs.readFileSync( path.join( publicDir, 'vendor', 'qrcode.js' ), 'utf8' ), sandbox );
vm.runInContext( fs.readFileSync( path.join( publicDir, 'bitcoin-donations.js' ), 'utf8' ), sandbox );

module.exports = sandbox.BitcoinDonations;
