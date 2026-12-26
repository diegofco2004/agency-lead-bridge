/**
 * Agency Lead Bridge: public form.
 */
( function () {
	'use strict';

	const REQUEST_TIMEOUT_MS = 20000;
	const COUNT_MS = 300;

	const reducedMotion = window.matchMedia( '(prefers-reduced-motion: reduce)' );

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
		const estimateFinal = role( 'estimate-final' );
		const result = role( 'result' );
		let sending = false;
		let shownRange = null;
		let countFrame = 0;

		// The order on screen, so focus goes to the first problem the visitor sees.
		const fieldNames = Array.from( form.elements, ( { name } ) => name ).filter( ( name ) => name in fieldMessages );

		const formatRange = ( { min, max } ) =>
			text.range.replace( '%1$s', usd.format( min ) ).replace( '%2$s', usd.format( max ) );

		// A preview only. The server calculates the estimate that is sent and shown in the result.
		function updateEstimate() {
			const { min, max } = field( 'serviceType' ).selectedOptions[ 0 ]?.dataset ?? {};
			const { percent } = field( 'urgency' ).selectedOptions[ 0 ]?.dataset ?? {};
			if ( min && max && percent ) {
				const range = { min: adjust( +min, +percent ), max: adjust( +max, +percent ) };
				showEstimate( formatRange( range ), range );
			} else if ( min && max ) {
				showEstimate( text.urgency, null );
			} else {
				showEstimate( percent ? text.service : text.choose, null );
			}
		}

		// Counts from the price on screen to the new one. Screen readers only get the final text.
		function showEstimate( finalText, range ) {
			if ( estimateFinal.textContent === finalText ) {
				return;
			}
			estimateFinal.textContent = finalText;
			window.cancelAnimationFrame( countFrame );

			if ( ! range || ! shownRange || reducedMotion.matches ) {
				shownRange = range;
				estimate.textContent = finalText;
				return;
			}

			const from = shownRange;
			let start;
			const step = ( now ) => {
				start ??= now;
				const progress = Math.min( ( now - start ) / COUNT_MS, 1 );
				if ( progress === 1 ) {
					shownRange = range;
					estimate.textContent = finalText;
					return;
				}
				const eased = 1 - ( 1 - progress ) ** 3;
				const between = ( key ) => Math.round( from[ key ] + ( range[ key ] - from[ key ] ) * eased );
				shownRange = { min: between( 'min' ), max: between( 'max' ) };
				estimate.textContent = formatRange( shownRange );
				countFrame = window.requestAnimationFrame( step );
			};
			countFrame = window.requestAnimationFrame( step );
		}

		// One of: empty, ready, sending, sent, error. The styles depend on it.
		function setState( state ) {
			form.dataset.state = state;
		}

		function updateReadyState() {
			setState( form.checkValidity() ? 'ready' : 'empty' );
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
			fieldNames.forEach( ( name ) => setFieldError( name, errors[ name ] ?? '' ) );
			const first = fieldNames.find( ( name ) => errors[ name ] );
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
			setState( tone === 'error' ? 'error' : 'sent' );
			result.scrollIntoView( { block: 'nearest' } );
		}

		// aria-disabled keeps keyboard focus on the button, which "disabled" would drop.
		function setSending( value ) {
			sending = value;
			submitButton.textContent = value ? text.sending : text.send;
			form.setAttribute( 'aria-busy', String( value ) );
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
			const invalid = fieldNames.filter( ( name ) => ! field( name ).validity.valid );
			const errors = Object.fromEntries( invalid.map( ( name ) => [ name, fieldMessages[ name ] ] ) );
			if ( invalid.length ) {
				showResult( 'error', text.check );
				showFieldErrors( errors );
				return;
			}
			showFieldErrors( {} );

			setState( 'sending' );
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
			if ( ! sending ) {
				updateReadyState();
			}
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
			updateReadyState();
		} );

		// The browser may have restored earlier choices.
		updateEstimate();
		updateReadyState();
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
