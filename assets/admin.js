/* global jQuery, wp, tapirtabsAdmin */
( function ( $ ) {
	'use strict';

	var counter = Date.now();

	function editorSettings() {
		return {
			tinymce: {
				wpautop: true,
				toolbar1: 'formatselect,bold,italic,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,unlink,undo,redo',
				height: 180
			},
			quicktags: true,
			mediaButtons: true
		};
	}

	function initEditor( $row ) {
		var $ta = $row.find( 'textarea.tapirtabs-content' );
		if ( ! $ta.length || ! wp.editor || ! wp.editor.initialize || $row.data( 'tapirtabsEditor' ) ) {
			return;
		}
		wp.editor.initialize( $ta.attr( 'id' ), editorSettings() );
		$row.data( 'tapirtabsEditor', true );
	}

	function removeEditor( $row ) {
		var $ta = $row.find( 'textarea.tapirtabs-content' );
		if ( ! $ta.length || ! $row.data( 'tapirtabsEditor' ) ) {
			return;
		}
		if ( window.tinymce && window.tinymce.get( $ta.attr( 'id' ) ) ) {
			window.tinymce.get( $ta.attr( 'id' ) ).save();
		}
		wp.editor.remove( $ta.attr( 'id' ) );
		$row.removeData( 'tapirtabsEditor' );
	}

	function initAll() {
		$( '.tapirtabs-rows .tapirtabs-row--custom' ).each( function () {
			initEditor( $( this ) );
		} );
	}

	function refreshEmpty() {
		$( '.tapirtabs-empty' ).prop( 'hidden', $( '.tapirtabs-rows .tapirtabs-row' ).length > 0 );
	}

	function template( id ) {
		return $( $( '#tmpl-tapirtabs-' + id ).html().replace( /__i__/g, 'n' + ( counter++ ) ) );
	}

	// TinyMCE cannot survive being moved in the DOM, so editors are rebuilt around a move.
	function move( $row, $target, before ) {
		if ( ! $target.length ) {
			return;
		}
		removeEditor( $row );
		if ( before ) {
			$row.insertBefore( $target );
		} else {
			$row.insertAfter( $target );
		}
		if ( $( '#tapirtabs_product_data' ).is( ':visible' ) ) {
			initEditor( $row );
		}
		$row.find( before ? '.tapirtabs-up' : '.tapirtabs-down' ).trigger( 'focus' );
	}

	$( function () {
		var $panel = $( '#tapirtabs_product_data' );
		if ( ! $panel.length ) {
			return;
		}

		// Editors measure themselves on init, so wait until the panel is shown.
		$( document.body ).on( 'click', '.tapirtabs_options a, .tapirtabs_tab a', function () {
			window.setTimeout( initAll, 50 );
		} );
		if ( $panel.is( ':visible' ) ) {
			initAll();
		}

		$panel.on( 'click', '.tapirtabs-add', function () {
			var $row = template( 'custom' );
			$( '.tapirtabs-rows' ).append( $row );
			initEditor( $row );
			refreshEmpty();
			$row.find( '.tapirtabs-title' ).trigger( 'focus' );
		} );

		$panel.on( 'click', '.tapirtabs-add-saved', function () {
			var $picker = $( '#tapirtabs_saved_picker' ),
				id = $picker.val(),
				$option = $picker.find( 'option:selected' ),
				$row;
			if ( ! id ) {
				$picker.trigger( 'focus' );
				return;
			}
			if ( $( '.tapirtabs-rows .tapirtabs-saved-id' ).filter( function () {
				return this.value === id;
			} ).length ) {
				$picker.val( '' );
				return;
			}
			$row = template( 'saved' );
			$row.find( '.tapirtabs-saved-id' ).val( id );
			$row.find( '.tapirtabs-row__title' ).text( $option.text() );
			$row.find( '.tapirtabs-edit-saved' ).attr( 'href', $option.data( 'edit' ) );
			$( '.tapirtabs-rows' ).append( $row );
			$picker.val( '' );
			refreshEmpty();
		} );

		$panel.on( 'click', '.tapirtabs-remove', function () {
			var $row = $( this ).closest( '.tapirtabs-row' );
			if ( ! window.confirm( tapirtabsAdmin.confirmRemove ) ) {
				return;
			}
			removeEditor( $row );
			$row.remove();
			refreshEmpty();
		} );

		$panel.on( 'click', '.tapirtabs-up', function () {
			var $row = $( this ).closest( '.tapirtabs-row' );
			move( $row, $row.prev( '.tapirtabs-row' ), true );
		} );

		$panel.on( 'click', '.tapirtabs-down', function () {
			var $row = $( this ).closest( '.tapirtabs-row' );
			move( $row, $row.next( '.tapirtabs-row' ), false );
		} );
	} );
}( jQuery ) );
