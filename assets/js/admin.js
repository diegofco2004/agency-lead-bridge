/**
 * Agency Lead Bridge: asks for confirmation before a destructive action.
 */
document.querySelectorAll( '.agency-lead-bridge-admin form[data-confirm]' ).forEach( ( form ) => {
	form.addEventListener( 'submit', ( event ) => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( form.dataset.confirm ) ) {
			event.preventDefault();
		}
	} );
} );
