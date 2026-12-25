/**
 * Agency Lead Bridge: public form.
 */
( function () {
	'use strict';

	const REQUEST_TIMEOUT_MS = 20000;

	const usd = new Intl.NumberFormat( 'en-US', {
		style: 'currency',
		currency: 'USD',
		maximumFractionDigits: 0,
	} );

	// Same integer rounding as Estimator::adjust() in PHP.
	function adjust( amount, percent ) {
		return Math.floor( ( amount * percent + 250 ) / 500 ) * 5;
	}

	function setUpForm( form ) {
		const { endpoint, errors: fieldMessages, text } = JSON.parse( form.dataset.config );
		const role = ( name ) => form.querySelector( '[data-role="' + name + '"]' );
		const field = ( name ) => form.elements.namedItem( name );

		const submitButton = role( 'submit' );
		const sampleButton = role( 'sample' );
		const estimate = role( 'estimate' );
		const result = role( 'result' );
		let sending = false;

		const formatRange = ( { min, max } ) =>
			text.range.replace( '%1$s', usd.format( min ) ).replace( '%2$s', usd.format( max ) );

		// A preview only. The server calculates the estimate that is sent and shown in the result.
		function updateEstimate() {
			const { min, max } = field( 'serviceType' ).selectedOptions[ 0 ]?.dataset ?? {};
			const { percent } = field( 'urgency' ).selectedOptions[ 0 ]?.dataset ?? {};
			estimate.textContent =
				min && max && percent
					? formatRange( { min: adjust( +min, +percent ), max: adjust( +max, +percent ) } )
					: text.choose;
		}

		function setFieldError( name, message ) {
			const input = field( name );
			const slot = document.getElementById( input.id + '-error' );
			slot.textContent = message;
			slot.hidden = ! message;
			if ( message ) {
				input.setAttribute( 'aria-invalid', 'true' );
			} else {
				input.removeAttribute( 'aria-invalid' );
			}
		}

		function showFieldErrors( errors ) {
			const names = Object.keys( fieldMessages );
			names.forEach( ( name ) => setFieldError( name, errors[ name ] ?? '' ) );
			const first = names.find( ( name ) => errors[ name ] );
			if ( first ) {
				field( first ).focus();
			}
		}

		function clearResult() {
			result.replaceChildren();
			result.removeAttribute( 'data-tone' );
		}

		function showResult( tone, message, mode, range ) {
			const lines = [];
			if ( mode === 'live' || mode === 'simulated' ) {
				const badge = document.createElement( 'span' );
				badge.className = 'agency-lead-bridge__badge';
				badge.dataset.mode = mode;
				badge.textContent = text[ mode ];
				lines.push( badge );
			}
			[ message, range && text.estimate.replace( '%s', formatRange( range ) ) ]
				.filter( Boolean )
				.forEach( ( content ) => {
					const line = document.createElement( 'p' );
					line.textContent = content;
					lines.push( line );
				} );
			result.dataset.tone = tone;
			result.replaceChildren( ...lines );
		}

		// aria-disabled keeps keyboard focus on the button, which "disabled" would drop.
		function setSending( value ) {
			sending = value;
			submitButton.textContent = value ? text.sending : text.send;
			[ submitButton, sampleButton ].forEach( ( button ) =>
				button.setAttribute( 'aria-disabled', String( value ) )
			);
		}

		async function send( lead ) {
			let response;
			try {
				response = await fetch( endpoint, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
					body: JSON.stringify( lead ),
					signal: AbortSignal.timeout( REQUEST_TIMEOUT_MS ),
				} );
			} catch ( error ) {
				// A timeout is not a lost connection: the lead may have arrived.
				showResult( 'error', error.name === 'TimeoutError' ? text.failed : text.network );
				return;
			}

			// A proxy or a security plugin may answer with HTML, so the body can't be trusted to be JSON.
			const data = await response.json().catch( () => null );

			if ( response.ok && data?.success === true ) {
				form.reset();
				updateEstimate();
				showResult( data.mode === 'live' ? 'success' : 'simulated', data.message, data.mode, data.estimatedRange );
				return;
			}

			const known = data?.success === false && typeof data.message === 'string';
			showResult( 'error', known ? data.message : text.failed, known ? data.mode : undefined );
			if ( known && data.errors ) {
				showFieldErrors( data.errors );
			}
		}

		form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();
			if ( sending ) {
				return;
			}

			clearResult();
			const invalid = Object.keys( fieldMessages ).filter( ( name ) => ! field( name ).validity.valid );
			showFieldErrors( Object.fromEntries( invalid.map( ( name ) => [ name, fieldMessages[ name ] ] ) ) );
			if ( invalid.length ) {
				showResult( 'error', text.check );
				return;
			}

			setSending( true );
			try {
				await send( Object.fromEntries( new FormData( form ) ) );
			} finally {
				setSending( false );
			}
		} );

		form.addEventListener( 'input', ( event ) => {
			if ( event.target.name in fieldMessages ) {
				setFieldError( event.target.name, '' );
			}
			updateEstimate();
		} );

		sampleButton.addEventListener( 'click', () => {
			if ( sending ) {
				return;
			}
			const sample = {
				name: 'Jordan Sample',
				email: 'jordan.sample@example.com',
				phone: '(303) 555-0142',
				zipCode: '80202',
				serviceType: field( 'serviceType' ).options[ 1 ].value,
				urgency: 'this_week',
				message: text.sample,
			};
			Object.entries( sample ).forEach( ( [ name, value ] ) => {
				field( name ).value = value;
				setFieldError( name, '' );
			} );
			clearResult();
			updateEstimate();
		} );

		// The browser may have restored earlier choices.
		updateEstimate();
		submitButton.disabled = false;
		sampleButton.disabled = false;
	}

	const start = () => document.querySelectorAll( '.agency-lead-bridge__form' ).forEach( setUpForm );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
