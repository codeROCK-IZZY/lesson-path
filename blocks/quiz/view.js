/* Quiz: send the chosen options, show the server's verdict. The browser never knows the answers. */
document.querySelectorAll( 'form.lp-quiz' ).forEach( ( form ) => {
	const cfg = JSON.parse( form.dataset.lp );
	const msg = form.querySelector( '.lp-message' );
	form.addEventListener( 'submit', async ( e ) => {
		e.preventDefault();
		const answers = {};
		form.querySelectorAll( 'fieldset[data-question]' ).forEach( ( fs ) => {
			const id = fs.dataset.question;
			answers[ id ] = [ ...fs.querySelectorAll( 'input:checked' ) ].map( ( i ) => Number( i.value ) );
			fs.classList.remove( 'lp-wrong' );
		} );
		const button = form.querySelector( 'button' );
		button.disabled = true;
		try {
			const r = await fetch( cfg.url, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
				body: JSON.stringify( { answers } ),
			} );
			const data = await r.json();
			if ( ! r.ok ) {
				msg.dataset.state = 'fail';
				msg.textContent = data.message || 'Something went wrong. Try again.';
				return;
			}
			const res = data.result;
			res.wrong.forEach( ( id ) => form.querySelector( `fieldset[data-question="${ id }"]` )?.classList.add( 'lp-wrong' ) );
			msg.dataset.state = res.passed ? 'pass' : 'fail';
			msg.textContent = res.passed
				? `Passed: ${ res.score } of ${ res.total }.` + ( data.certificate ? ` Course complete. Certificate ${ data.certificate }.` : '' )
				: `${ res.score } of ${ res.total }. The questions outlined in red need another look.`;
		} finally {
			button.disabled = false;
		}
	} );
} );
