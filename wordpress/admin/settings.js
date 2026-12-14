/*
 * Settings page only: shows the field of the chosen on-chain source and the address type only for a bare xpub/tpub.
 * Presentation only. The server decides what is valid. Without this script every source is shown with its heading.
 */
( function () {
	'use strict';

	var radios = document.querySelectorAll( 'input[type="radio"][name$="[mode]"]' );
	var sources = document.querySelectorAll( '[data-bd-source]' );
	var wallet = document.getElementById( 'bd-wallet' );
	var scriptTypeRow = document.querySelector( '[data-bd-script-type]' );
	if ( ! radios.length || ! sources.length ) {
		return;
	}

	var headings = document.querySelectorAll( '[data-bd-heading]' );
	for ( var h = 0; h < headings.length; h++ ) {
		headings[ h ].hidden = true;
	}

	function chosen() {
		for ( var i = 0; i < radios.length; i++ ) {
			if ( radios[ i ].checked ) {
				return radios[ i ].value;
			}
		}
		return '';
	}

	function isBareKey( text ) {
		return /^[xt]pub[1-9A-HJ-NP-Za-km-z]{50,}$/.test( text.trim() );
	}

	function update() {
		var mode = chosen();
		for ( var i = 0; i < sources.length; i++ ) {
			sources[ i ].hidden = sources[ i ].getAttribute( 'data-bd-source' ) !== mode;
		}
		if ( scriptTypeRow && wallet ) {
			scriptTypeRow.hidden = ! isBareKey( wallet.value );
		}
	}

	for ( var r = 0; r < radios.length; r++ ) {
		radios[ r ].addEventListener( 'change', update );
	}
	if ( wallet ) {
		wallet.addEventListener( 'input', update );
	}
	update();
}() );

/*
 * Shows the "Check Lightning address" button only while the Lightning address field has text. Without this script
 * the button is always visible.
 */
( function () {
	'use strict';

	var field = document.getElementById( 'bd-lightning-address' );
	var row = document.querySelector( '[data-bd-lightning-check]' );
	if ( ! field || ! row ) {
		return;
	}

	function update() {
		row.hidden = field.value.trim() === '';
	}

	field.addEventListener( 'input', update );
	update();
}() );
