/* Enrol button: one POST, then reload to show progress and opening dates. */
document.querySelectorAll( 'button.lp-enrol' ).forEach( ( button ) => {
	button.addEventListener( 'click', async () => {
		button.disabled = true;
		const r = await fetch( button.dataset.url, { method: 'POST', headers: { 'X-WP-Nonce': button.dataset.nonce } } );
		if ( r.ok ) {
			window.location.reload();
		} else {
			button.disabled = false;
			button.insertAdjacentText( 'afterend', ' Could not enrol. Reload the page and try again.' );
		}
	} );
} );
