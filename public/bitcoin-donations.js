/* Bitcoin donations widget. Reads only the data-bd-* attributes the server rendered.
   Draws the QR code in the browser with the bundled library; nothing is loaded from other domains. */
( function () {
    'use strict';

    var ALNUM = /^[0-9A-Z $%*+\-.\/:]*$/;

    function drawQr( payload ) {
        var qr = qrcode( 0, 'M' );
        var cut = payload.indexOf( '?' );
        var head = cut === -1 ? payload : payload.slice( 0, cut );
        var tail = cut === -1 ? '' : payload.slice( cut );
        qr.addData( head, ALNUM.test( head ) ? 'Alphanumeric' : 'Byte' );
        if ( tail ) {
            qr.addData( tail, 'Byte' );
        }
        qr.make();
        return qr.createSvgTag( { scalable: true, cellSize: 2, margin: 8 } );
    }

    function copyText( text ) {
        if ( navigator.clipboard && navigator.clipboard.writeText ) {
            return navigator.clipboard.writeText( text );
        }
        return Promise.reject( new Error( 'no clipboard' ) );
    }

    function el( tag, className, parent ) {
        var node = document.createElement( tag );
        node.className = className;
        parent.appendChild( node );
        return node;
    }

    function fillFromEndpoint( box, data ) {
        if ( ! data || data.status !== 'ok' || ! data.address || ! data.qr || String( data.uri ).indexOf( 'bitcoin:' ) !== 0 ) {
            return false;
        }
        box.textContent = '';
        box.setAttribute( 'data-bd-address', data.address );
        box.setAttribute( 'data-bd-qr', data.qr );
        el( 'p', 'bd-title', box ).textContent = box.getAttribute( 'data-bd-title' ) || '';
        el( 'div', 'bd-qr', box );
        var link = el( 'a', 'bd-link', el( 'p', 'bd-address', box ) );
        link.href = data.uri;
        el( 'code', '', link ).textContent = data.address;
        return true;
    }

    function init( box ) {
        if ( box.getAttribute( 'data-bd-ready' ) ) {
            return;
        }
        box.setAttribute( 'data-bd-ready', '1' );
        var endpoint = box.getAttribute( 'data-bd-endpoint' );
        if ( ! endpoint ) {
            render( box );
            return;
        }
        fetch( endpoint, { cache: 'no-store', credentials: 'same-origin' } )
            .then( function ( response ) { return response.json(); } )
            .then( function ( data ) {
                if ( fillFromEndpoint( box, data ) ) {
                    render( box );
                }
            } )
            .catch( function () {} );
    }

    function render( box ) {
        var payload = box.getAttribute( 'data-bd-qr' );
        var address = box.getAttribute( 'data-bd-address' );
        var target = box.querySelector( '.bd-qr' );
        if ( target && payload && typeof qrcode === 'function' ) {
            try {
                target.innerHTML = drawQr( payload );
            } catch ( e ) {
                target.textContent = '';
            }
        }
        var label = box.getAttribute( 'data-bd-copy' );
        if ( ! label ) {
            return; // every text comes from the data-bd-* attributes; without a label there is no button
        }
        var button = document.createElement( 'button' );
        button.type = 'button';
        button.className = 'bd-copy';
        button.textContent = label;
        button.addEventListener( 'click', function () {
            copyText( address ).then( function () {
                button.textContent = box.getAttribute( 'data-bd-copied' ) || label;
                setTimeout( function () { button.textContent = label; }, 2000 );
            } ).catch( function () {} );
        } );
        box.appendChild( button );
    }

    window.BitcoinDonations = { mount: init };

    function start() {
        var boxes = document.querySelectorAll( '.bd-widget' );
        for ( var i = 0; i < boxes.length; i++ ) {
            init( boxes[ i ] );
        }
    }

    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', start );
    } else {
        start();
    }
}() );
