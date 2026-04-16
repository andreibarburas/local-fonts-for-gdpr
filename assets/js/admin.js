/* global brbrsLF, jQuery */
( function ( $ ) {
	'use strict';

	const { ajaxUrl, nonce, i18n } = brbrsLF;

	// -------------------------------------------------------------------------
	// Mode radio — highlight selected card
	// -------------------------------------------------------------------------
	$( 'input[name="brbrs_lf_settings[mode]"]' ).on( 'change', function () {
		$( '.brbrs-lf-radio' ).removeClass( 'is-selected' );
		$( this ).closest( '.brbrs-lf-radio' ).addClass( 'is-selected' );
	} );

	// -------------------------------------------------------------------------
	// Scan button
	// -------------------------------------------------------------------------
	$( '#brbrs-lf-scan-btn' ).on( 'click', function () {
		const $btn    = $( this );
		const scanUrl = $( '#brbrs-lf-scan-url' ).val();

		$btn.prop( 'disabled', true ).html( '<span class="brbrs-lf-spinner"></span>' + i18n.scanning );
		$( '#brbrs-lf-scan-results, #brbrs-lf-no-fonts' ).hide();

		$.post( ajaxUrl, {
			action: 'brbrs_lf_scan',
			nonce,
			scan_url: scanUrl,
		} )
			.done( function ( res ) {
				if ( ! res.success ) {
					$( '#brbrs-lf-no-fonts' )
						.text( res.data.message || i18n.error )
						.show();
					return;
				}

				if ( res.data.count === 0 ) {
					$( '#brbrs-lf-no-fonts' ).show();
					return;
				}

				const $list = $( '#brbrs-lf-fonts-list' ).empty();

				res.data.fonts.forEach( function ( font ) {
					const $item = $( '<li class="brbrs-lf-font-item">' );
					const $info = $( '<span>' )
						.append( $( '<span class="brbrs-lf-font-name">' ).text( font.description ) )
						.append( $( '<span class="brbrs-lf-font-status">' ).text( font.url ) );
					const $btn  = $( '<button type="button" class="button button-small brbrs-lf-download-btn">' )
						.text( 'Download' )
						.data( 'url', font.url )
						.data( 'desc', font.description );

					$item.append( $info ).append( $btn );
					$list.append( $item );
				} );

				$( '#brbrs-lf-scan-results' ).show();
			} )
			.fail( function () {
				alert( i18n.error );
			} )
			.always( function () {
				$btn.prop( 'disabled', false ).text( 'Scan' );
			} );
	} );

	// -------------------------------------------------------------------------
	// Download buttons (delegated — list is built dynamically)
	// -------------------------------------------------------------------------
	$( '#brbrs-lf-fonts-list' ).on( 'click', '.brbrs-lf-download-btn', function () {
		const $btn    = $( this );
		const fontUrl = $btn.data( 'url' );
		const $status = $btn.closest( '.brbrs-lf-font-item' ).find( '.brbrs-lf-font-status' );

		$btn.prop( 'disabled', true ).html( '<span class="brbrs-lf-spinner"></span>' + i18n.downloading );
		$status.removeClass( 'is-done is-error' );

		$.post( ajaxUrl, {
			action:     'brbrs_lf_download',
			nonce,
			google_url: fontUrl,
		} )
			.done( function ( res ) {
				if ( res.success ) {
					$btn.text( '✓ Downloaded' ).addClass( 'button-disabled' );
					$status.text( res.data.local_url ).addClass( 'is-done' );

					// Prompt a page reload so the downloaded table updates.
					setTimeout( function () {
						location.reload();
					}, 1200 );
				} else {
					$btn.prop( 'disabled', false ).text( 'Retry' );
					$status.text( res.data.message || i18n.error ).addClass( 'is-error' );
				}
			} )
			.fail( function () {
				$btn.prop( 'disabled', false ).text( 'Retry' );
				$status.text( i18n.error ).addClass( 'is-error' );
			} );
	} );

	// -------------------------------------------------------------------------
	// Clear all
	// -------------------------------------------------------------------------
	$( '#brbrs-lf-clear-btn' ).on( 'click', function () {
		if ( ! confirm( 'Are you sure you want to delete all locally downloaded fonts?' ) ) {
			return;
		}

		const $btn = $( this );
		$btn.prop( 'disabled', true ).html( '<span class="brbrs-lf-spinner"></span>' + i18n.clearing );

		$.post( ajaxUrl, {
			action: 'brbrs_lf_clear',
			nonce,
		} )
			.done( function ( res ) {
				if ( res.success ) {
					location.reload();
				} else {
					alert( i18n.error );
					$btn.prop( 'disabled', false ).text( 'Clear All' );
				}
			} )
			.fail( function () {
				alert( i18n.error );
				$btn.prop( 'disabled', false ).text( 'Clear All' );
			} );
	} );

} )( jQuery );
