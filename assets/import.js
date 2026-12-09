/* TapirWP Product Tabs: continue with the next import batch without waiting for a click. */
( function () {
	var next = document.getElementById( 'tapirtabs-continue' );
	if ( next ) {
		window.location.replace( next.href );
	}
}() );
