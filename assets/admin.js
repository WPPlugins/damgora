( function () {
	document.querySelectorAll( '.damgora [data-copy]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var field = button.parentNode.querySelector( 'input' );
			var done = function () {
				var label = button.textContent;
				button.textContent = window.damgoraText.copied;
				button.disabled = true;
				setTimeout( function () {
					button.textContent = label;
					button.disabled = false;
				}, 1500 );
			};
			field.select();
			// The clipboard API is missing on plain http sites.
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( field.value ).then( done );
			} else if ( document.execCommand( 'copy' ) ) {
				done();
			}
		} );
	} );

	var modes = document.querySelectorAll( '.damgora [name="placement[mode]"]' );
	var sync = function () {
		var chosen = document.querySelector( '.damgora [name="placement[mode]"]:checked' );
		document.querySelectorAll( '.damgora [data-mode]' ).forEach( function ( row ) {
			row.hidden = ! chosen || row.dataset.mode !== chosen.value;
		} );
	};
	modes.forEach( function ( mode ) {
		mode.addEventListener( 'change', sync );
	} );
	if ( modes.length ) {
		sync();
	}

	// Add-document dialog.
	document.querySelectorAll( '.damgora [data-open]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			document.getElementById( button.dataset.open ).showModal();
		} );
	} );
	document.querySelectorAll( '.damgora [data-close]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			button.closest( 'dialog' ).close();
		} );
	} );
	var reopen = document.querySelector( '.damgora dialog[data-autoopen]' );
	if ( reopen ) {
		reopen.showModal();
		// The page notice sits behind the dialog, so repeat it inside.
		var notice = document.querySelector( '.damgora .notice-error' );
		if ( notice ) {
			notice.classList.add( 'inline' ); // Keeps WordPress from moving it back to the page.
			reopen.querySelector( 'h2' ).after( notice );
		}
	}

	// File fields: show the chosen file and catch wrong ones before the upload starts.
	document.querySelectorAll( '.damgora .dgr-drop' ).forEach( function ( zone ) {
		var input = zone.querySelector( 'input' );
		var name = zone.querySelector( '[data-name]' );
		var info = zone.querySelector( '[data-info]' );
		var limit = info.textContent.trim();
		input.addEventListener( 'change', function () {
			var file = input.files[ 0 ];
			var error = '';
			if ( file && ! /\.pdf$/i.test( file.name ) ) {
				error = window.damgoraText.notPdf;
			} else if ( file && file.size > Number( zone.dataset.max ) ) {
				error = window.damgoraText.tooLarge;
			}
			input.setCustomValidity( error );
			zone.classList.toggle( 'has-file', !! file );
			zone.classList.toggle( 'has-error', !! error );
			name.textContent = file ? file.name : window.damgoraText.choose;
			info.textContent = error || ( file ? ( file.size / 1048576 ).toLocaleString( document.documentElement.lang || undefined, { maximumFractionDigits: 1, minimumFractionDigits: 1 } ) + ' MB' : limit );
			var title = document.getElementById( 'dgr-title' );
			if ( file && ! error && title && ! title.value ) {
				title.value = file.name.replace( /\.pdf$/i, '' ).replace( /_+/g, ' ' ).trim();
			}
		} );
		[ 'dragenter', 'dragover' ].forEach( function ( type ) {
			zone.addEventListener( type, function () {
				zone.classList.add( 'is-over' );
			} );
		} );
		[ 'dragleave', 'drop' ].forEach( function ( type ) {
			zone.addEventListener( type, function () {
				zone.classList.remove( 'is-over' );
			} );
		} );
	} );

	// Search in the list.
	var search = document.getElementById( 'dgr-search' );
	if ( search ) {
		var locale = document.documentElement.lang || undefined;
		var rows = Array.from( document.querySelectorAll( '.dgr-list tbody tr' ) );
		search.addEventListener( 'input', function () {
			var query = search.value.trim().toLocaleLowerCase( locale );
			var found = 0;
			rows.forEach( function ( row ) {
				row.hidden = ! row.querySelector( '.dgr-main' ).textContent.toLocaleLowerCase( locale ).includes( query );
				found += row.hidden ? 0 : 1;
			} );
			document.querySelector( '.dgr-none' ).hidden = found > 0;
		} );
	}

	// Settings: the sample stamp follows what is typed.
	document.querySelectorAll( '.damgora [data-mirror]' ).forEach( function ( target ) {
		var source = document.getElementById( target.dataset.mirror );
		source.addEventListener( 'input', function () {
			target.textContent = source.value;
		} );
	} );
}() );
