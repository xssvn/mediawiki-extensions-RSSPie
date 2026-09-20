( function () {
	'use strict';

	var boxes = document.querySelectorAll( '.rsspie' );

	function showError( box ) {
		var message = box.getAttribute( 'data-rsspie-error' );
		box.textContent = message || '';
	}

	function load( box ) {
		var api = new mw.Api();

		api.get( {
			action: 'rsspie',
			format: 'json',
			url: box.getAttribute( 'data-rsspie-url' ),
			max: box.getAttribute( 'data-rsspie-max' ),
			descriptionlength: box.getAttribute( 'data-rsspie-descriptionlength' ),
			dateformat: box.getAttribute( 'data-rsspie-dateformat' ),
			filterin: box.getAttribute( 'data-rsspie-filterin' ),
			filterout: box.getAttribute( 'data-rsspie-filterout' ),
			sort: box.getAttribute( 'data-rsspie-sort' ),
			itemtemplate: box.getAttribute( 'data-rsspie-itemtemplate' ),
			page: box.getAttribute( 'data-rsspie-page' )
		} ).done( function ( resp ) {
			var data = resp && resp.rsspie;
			if ( data && data.html !== undefined && data.html !== null && !data.error ) {
				// Replace the placeholder with the rendered items so they become
				// direct children of the <rss> tag's container, matching the
				// server-side cached output.
				box.insertAdjacentHTML( 'afterend', data.html );
				box.remove();
			} else {
				showError( box );
			}
		} ).fail( function () {
			showError( box );
		} );
	}

	var i;
	for ( i = 0; i < boxes.length; i++ ) {
		load( boxes[i] );
	}
}() );
