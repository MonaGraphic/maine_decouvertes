/**
 * slider.js, Formidable Pro slider front-end script.
 *
 * Reads window.frmProSliderData (injected before this file runs) and applies
 * behaviours to slider fields on published forms and Formidable's
 * preview/builder canvas:
 *
 *   Linked groups , moving one slider redistributes the remainder across the
 *                    others so the group keeps its total. Three modes:
 *                      max  , combined total cannot exceed the group total.
 *                      min  , combined total cannot drop below it.
 *                      fixed, total is always maintained exactly.
 *                    Inputs are located by name="item_meta[{id}]" + type=range
 *                    because Formidable's id="field_{key}" uses the field key,
 *                    not the numeric DB ID stored in our group data.
 */
( function() {
	'use strict';

	const data = ( typeof window !== 'undefined' && window.frmProSliderData ) ? window.frmProSliderData : {};

	const groupBindings = new WeakMap();
	const preciseContainers = new WeakMap();
	const thumbInputs = new WeakSet();

	// Normalise a linked group's values to satisfy its constraint on load.
	// Returns a new array, copying the input when it already satisfies the mode.
	//   fixed, the sum must equal the total.
	//   max  , the sum must not exceed the total.
	//   min  , the sum must not drop below the total.
	// When a correction is needed the values are scaled proportionally so they
	// sum to the total; an all-zero group is split evenly so min/fixed still
	// reach the total.
	function frmProSliderNormalizeGroup( values, total, mode ) {
		const sum = values.reduce( function( a, b ) {
			return a + b;
		}, 0 );
		const violates =
			( mode === 'fixed' && Math.abs( sum - total ) > 0.01 ) ||
			( mode === 'max' && sum > total ) ||
			( mode === 'min' && sum < total );
		if ( ! violates ) {
			return values.slice();
		}
		if ( sum > 0 ) {
			const factor = total / sum;
			return values.map( function( v ) {
				return v * factor;
			} );
		}
		const even = total / values.length;
		return values.map( function() {
			return even;
		} );
	}

	/**
	 * Allocate a total in whole steps measured from each member's minimum.
	 * Search near the proportional allocation, with bounds and divisibility pruning.
	 * Returns null if no allocation is found within the search limit.
	 *
	 * @since 7.2
	 * @param {number[]} values Preferred member values.
	 * @param {number}   total  Required total.
	 * @param {number[]} steps  Member steps.
	 * @param {number[]} maxes  Member upper bounds.
	 * @param {number[]} mins   Member lower bounds.
	 * @param {string}   mode   Total constraint.
	 * @return {?number[]} Valid member values.
	 */
	function allocateTotal( values, total, steps, maxes, mins, mode = 'fixed' ) {
		const precision = 100000000;
		const integer = value => Math.round( value * precision );
		const gcd = ( a, b ) => b ? gcd( b, a % b ) : a;
		const members = values.map( ( value, index ) => {
			const min = integer( mins[ index ] );
			const step = Math.max( 1, integer( steps[ index ] || 1 ) );
			const max = Number.isFinite( maxes[ index ] ) ? maxes[ index ] : total;
			return { index, min, step, count: Math.max( 0, Math.floor( ( integer( max ) - min ) / step ) ), preferred: integer( value ) };
		} );
		// Sort the new member array using the API supported by older browsers.
		members.sort( ( a, b ) => b.step - a.step );
		const capacity = Array.from( { length: members.length + 1 }, () => 0 );
		const divisor = capacity.slice();
		for ( let i = members.length - 1; i >= 0; i-- ) {
			const memberCapacity = members[ i ].count * members[ i ].step;
			capacity[ i ] = capacity[ i + 1 ] + memberCapacity;
			divisor[ i ] = gcd( members[ i ].step, divisor[ i + 1 ] );
		}
		const result = [];
		let attempts = 10000;
		function assign( index, remaining ) {
			if ( index === members.length ) {
				return remaining === 0;
			}
			if ( remaining < 0 || remaining > capacity[ index ] || remaining % divisor[ index ] ) {
				return false;
			}
			const member = members[ index ];
			const low = Math.max( 0, Math.ceil( ( remaining - capacity[ index + 1 ] ) / member.step ) );
			const high = Math.min( member.count, Math.floor( remaining / member.step ) );
			const preferred = Math.max( low, Math.min( high, Math.round( ( member.preferred - member.min ) / member.step ) ) );
			for ( let distance = 0; preferred - distance >= low || preferred + distance <= high; distance++ ) {
				for ( const count of distance ? [ preferred - distance, preferred + distance ] : [ preferred ] ) {
					if ( count < low || count > high ) {
						continue;
					}
					if ( --attempts < 0 ) {
						return false;
					}
					const offset = count * member.step;
					result[ member.index ] = ( member.min + offset ) / precision;
					if ( assign( index + 1, remaining - offset ) ) {
						return true;
					}
				}
			}
			return false;
		}
		let remaining = integer( total ) - members.reduce( ( sum, member ) => sum + member.min, 0 );
		if ( mode !== 'fixed' && divisor[ 0 ] ) {
			const round = mode === 'min' ? Math.ceil : Math.floor;
			remaining = round( remaining / divisor[ 0 ] ) * divisor[ 0 ];
		}
		if ( assign( 0, remaining ) ) {
			return result;
		}
		if ( mode !== 'fixed' ) {
			const endpoint = [];
			members.forEach( member => {
				endpoint[ member.index ] = ( member.min + ( mode === 'min' ? member.count * member.step : 0 ) ) / precision;
			} );
			const sum = endpoint.reduce( ( a, b ) => a + b, 0 );
			if ( mode === 'min' ? sum >= total : sum <= total ) {
				return endpoint;
			}
		}
		return null;
	}

	function frmProSliderSnapToTotal( values, total, steps, maxes, mins = values.map( () => 0 ) ) {
		return allocateTotal( values, total, steps, maxes, mins ) || values.slice();
	}

	function initLinkedGroups( groups ) {
		if ( ! Array.isArray( groups ) ) {
			return;
		}
		groups.forEach( group => {
			if ( ! Array.isArray( group.field_ids ) || group.field_ids.length < 2 ) {
				return;
			}
			// Each copy of a form has its own inputs, values and re-entry guard.
			// A slider inside a Repeater is named item_meta[section][row][field], and
			// each row is its own copy of the group, so the first member's name gives
			// the prefix its siblings share.
			const firstName = new RegExp( `^(item_meta(?:\\[\\d+\\]\\[i?\\d+\\])?)\\[${ group.field_ids[ 0 ] }\\]$` );
			Array.from( document.querySelectorAll( 'input[type="range"]' ) ).forEach( first => {
				const prefix = ( first.name.match( firstName ) || [] )[ 1 ];
				if ( ! prefix || first.closest( '.frm_field_box' ) ) {
					return;
				}
				const root = first.closest( 'form' ) || first.closest( '.frm_form_fields' ) || document;
				const inputs = group.field_ids.map( id => root.querySelector( `input[type="range"][name="${ prefix }[${ id }]"]` ) );
				if ( inputs.some( input => ! input ) ) {
					return;
				}
				let bindings = groupBindings.get( first );
				if ( ! bindings ) {
					bindings = new Map();
					groupBindings.set( first, bindings );
				}
				const key = `${ group.form_id }:${ group.id }`;
				const existing = bindings.get( key );
				if ( existing?.inputs.every( ( input, i ) => input === inputs[ i ] ) ) {
					existing.sync();
					return;
				}
				existing?.destroy();
				const total = Number( group.total );
				const mode = group.mode || 'max';
				const mins = inputs.map( input => Number( input.min ) || 0 );
				const maxes = inputs.map( input => input.max === '' ? 100 : Number( input.max ) );
				const steps = inputs.map( input => input.step === 'any' ? 0.00000001 : Number( input.step ) || 1 );
				let values = inputs.map( input => Number( input.value ) );
				let busy = false;
				let visibility = '';
				let active = inputs.map( () => true );
				let announceTimer;
				const touched = new Set();
				// In the page before it has anything to say, so the first message is announced.
				const liveParent = root === document ? document.body : root;
				let liveRegion = liveParent.querySelector( ':scope > .frmpro-slider-live' );
				if ( ! liveRegion ) {
					liveRegion = document.createElement( 'div' );
					liveRegion.className = 'frm_screen_reader frmpro-slider-live';
					liveRegion.setAttribute( 'role', 'status' );
					liveParent.append( liveRegion );
				}
				const violates = sum => {
					if ( mode === 'fixed' ) {
						return Math.abs( sum - total ) > 0.00000001;
					}
					return mode === 'min' ? sum < total : sum > total;
				};

				function paint( input ) {
					// The value label is left to Formidable's own slider handler, which
					// formats it (currency, for one) on the events write() dispatches.
					const min = Number( input.min ) || 0;
					const max = input.max === '' ? 100 : Number( input.max );
					const percent = max > min ? ( Number( input.value ) - min ) / ( max - min ) * 100 : 0;
					const direction = window.getComputedStyle( input ).direction === 'rtl' ? 'to left' : 'to right';
					input.style.background = `linear-gradient(${ direction }, var(--slider-color) ${ percent }%, var(--slider-bar-color) ${ percent }%)`;
				}

				function write( next ) {
					busy = true;
					const previous = inputs.map( input => input.value );
					// Set every value before notifying calculations or conditional logic.
					inputs.forEach( ( input, i ) => {
						if ( active[ i ] ) {
							input.value = next[ i ];
						}
					} );
					values = inputs.map( input => Number( input.value ) );
					inputs.forEach( ( input, i ) => {
						if ( ! active[ i ] ) {
							return;
						}
						// A slider left where it was has nothing to report. Notifying anyway
						// reran calculations and conditional logic for every member on every
						// move, and an impossible group whose member drives conditional logic
						// never settled: each rescan rewrote the same values and fired again.
						if ( input.value !== previous[ i ] ) {
							input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
							input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
						}
						paint( input );
					} );
					busy = false;
				}

				function sync( changedIndex = -1 ) {
					if ( busy ) {
						return;
					}
					active = inputs.map( input => {
						if ( input.matches( ':disabled' ) ) {
							return false;
						}
						for ( let node = input; node && node !== root; node = node.parentElement ) {
							if ( node.hidden || node.classList.contains( 'frm_hidden' ) || window.getComputedStyle( node ).display === 'none' ) {
								return false;
							}
						}
						return true;
					} );
					const signature = active.join( ',' );
					if ( visibility !== signature ) {
						touched.clear();
						visibility = signature;
					}
					if ( ! active.some( Boolean ) || ( changedIndex >= 0 && ! active[ changedIndex ] ) ) {
						return;
					}
					const activeCount = active.filter( Boolean ).length;
					if ( changedIndex >= 0 ) {
						touched.add( changedIndex );
						if ( touched.size === activeCount ) {
							touched.clear();
							touched.add( changedIndex );
						}
					}
					const current = inputs.map( ( input, i ) => active[ i ] ? Number( input.value ) : 0 );
					const sum = current.reduce( ( a, b ) => a + b, 0 );
					if ( ! violates( sum ) ) {
						values = current;
						inputs.forEach( paint );
						clearStaleNotices();
						return;
					}
					const minimums = mins.map( ( min, i ) => active[ i ] ? min : 0 );
					const maximums = maxes.map( ( max, i ) => active[ i ] ? max : 0 );
					const preferred = frmProSliderNormalizeGroup( current, total, mode );
					let allocated = null;
					if ( changedIndex >= 0 ) {
						const otherSum = current.reduce( ( amount, value, i ) => i === changedIndex ? amount : amount + value, 0 );
						preferred.forEach( ( value, i ) => {
							if ( i === changedIndex ) {
								preferred[ i ] = current[ i ];
								return;
							}
							const share = otherSum ? current[ i ] / otherSum : 1 / ( activeCount - 1 );
							preferred[ i ] = active[ i ] ? share * ( total - current[ changedIndex ] ) : 0;
						} );
						const lower = minimums.map( ( min, i ) => touched.has( i ) ? current[ i ] : min );
						const upper = maximums.map( ( max, i ) => touched.has( i ) ? current[ i ] : max );
						lower[ changedIndex ] = current[ changedIndex ];
						upper[ changedIndex ] = current[ changedIndex ];
						allocated = allocateTotal( preferred, total, steps, upper, lower, mode );
						if ( ! allocated ) {
							// Earlier moves are preferences. Release them before rejecting this move.
							const unlockedLower = minimums.slice();
							const unlockedUpper = maximums.slice();
							unlockedLower[ changedIndex ] = current[ changedIndex ];
							unlockedUpper[ changedIndex ] = current[ changedIndex ];
							allocated = allocateTotal( preferred, total, steps, unlockedUpper, unlockedLower, mode );
							if ( allocated ) {
								touched.clear();
								touched.add( changedIndex );
							}
						}
					}
					const lower = minimums.map( ( min, i ) => touched.has( i ) && i !== changedIndex ? values[ i ] : min );
					const upper = maximums.map( ( max, i ) => touched.has( i ) && i !== changedIndex ? values[ i ] : max );
					allocated = allocated || allocateTotal( preferred, total, steps, upper, lower, mode );
					if ( ! allocated ) {
						touched.clear();
						allocated = allocateTotal( preferred, total, steps, maximums, minimums, mode );
					}
					// An impossible group must still allow its individual inputs to move.
					write( allocated || current );
					clearStaleNotices();
					if ( changedIndex >= 0 ) {
						explainChange( inputs[ changedIndex ], current[ changedIndex ] );
						announceOthers( changedIndex, current );
					}
				}

				/**
				 * Tell screen reader users when moving one slider moved the others.
				 *
				 * The other sliders change without focus, so nothing announces them.
				 * A slider that was itself adjusted already has its visible notice.
				 * The message waits for the slider to rest, so a drag is announced once.
				 *
				 * @param {number}   changedIndex Index of the slider that was moved.
				 * @param {number[]} before       Member values before the group was adjusted.
				 */
				function announceOthers( changedIndex, before ) {
					const template = ( data.messages || {} ).adjusted;
					const moved = inputs.some( ( input, i ) => i !== changedIndex && active[ i ] && Math.abs( Number( input.value ) - before[ i ] ) > 0.00000001 );
					clearTimeout( announceTimer );
					liveRegion.textContent = '';
					if ( ! template || ! moved || noticeFor( inputs[ changedIndex ] ) ) {
						return;
					}
					announceTimer = setTimeout( () => {
						liveRegion.textContent = template.replace( '{total}', total );
					}, 500 );
				}

				/**
				 * Say so when the group had to change what was typed, instead of
				 * moving the value with no word of why. Cleared by the next change
				 * that is honored as typed.
				 *
				 * @param {HTMLInputElement} input     The slider that was changed.
				 * @param {number}           requested The value it was given.
				 */
				function explainChange( input, requested ) {
					const messages = data.messages || {};
					const container = input.closest( '.frm_range_container' );
					if ( ! container ) {
						return;
					}
					let notice = noticeFor( input );
					const value = Number( input.value );
					const template = messages[ mode ];
					if ( Math.abs( value - requested ) <= 0.00000001 || ! template ) {
						notice?.remove();
						return;
					}
					if ( ! notice ) {
						notice = document.createElement( 'div' );
						notice.className = 'frm_description frmpro-slider-notice';
						notice.setAttribute( 'role', 'status' );
						container.after( notice );
					}
					const fill = { value, requested, total, group: group.name || messages.group || '' };
					notice.textContent = template.replace( /\{(\w+)\}/g, ( match, name ) => name in fill ? fill[ name ] : match );
					notice.dataset.frmproValue = String( value );
				}

				/**
				 * The adjustment notice shown under a slider, if any.
				 *
				 * The notice is inserted right after the slider's container. Its parent
				 * can hold every member of the group, so only that sibling belongs to
				 * this slider.
				 *
				 * @param {HTMLInputElement} input A group member.
				 * @return {?HTMLElement} The notice element, or null.
				 */
				function noticeFor( input ) {
					const next = input.closest( '.frm_range_container' )?.nextElementSibling;
					return next?.classList.contains( 'frmpro-slider-notice' ) ? next : null;
				}

				/**
				 * Remove each notice whose slider has moved off the value it explains.
				 *
				 * A notice describes one adjustment. Once the slider holds another
				 * value, whether the person moved it or the group moved it while
				 * redistributing another member, the notice no longer applies.
				 *
				 * @param {boolean} all Remove every notice, for a form reset.
				 * @return {void}
				 */
				function clearStaleNotices( all = false ) {
					inputs.forEach( input => {
						const notice = noticeFor( input );
						if ( notice && ( all || Math.abs( Number( input.value ) - Number( notice.dataset.frmproValue ) ) > 0.00000001 ) ) {
							notice.remove();
						}
					} );
				}

				const listeners = inputs.map( ( input, i ) => {
					const listener = () => sync( i );
					input.addEventListener( 'input', listener );
					input.addEventListener( 'change', listener );
					return listener;
				} );
				const reset = () => {
					touched.clear();
					clearStaleNotices( true );
					setTimeout( () => sync(), 0 );
				};
				bindings.set( key, {
					inputs,
					sync,
					destroy() {
						clearTimeout( announceTimer );
						root.removeEventListener( 'reset', reset );
						inputs.forEach( ( input, i ) => {
							input.removeEventListener( 'input', listeners[ i ] );
							input.removeEventListener( 'change', listeners[ i ] );
						} );
					}
				} );
				root.addEventListener( 'reset', reset );
				sync();
			} );
		} );
	}

	/**
	 * Bind optional number controls to the submitted slider value.
	 *
	 * @since 7.2
	 * @return {void}
	 */
	function initPreciseInputs() {
		document.querySelectorAll( '.frm_range_container' ).forEach( container => {
			const numbers = container.querySelectorAll( '.frmpro-slider-number' );
			const slider = container.querySelector( 'input[type="range"], input[type="hidden"]' );
			if ( ! numbers.length || ! slider || container.closest( '.frm_field_box' ) ) {
				return;
			}
			if ( preciseContainers.has( container ) ) {
				preciseContainers.get( container )();
				return;
			}
			const sync = () => {
				// A double-handle slider's hidden input is empty until Formidable's own
				// script sets it, and reading that as 0 / 0 overwrote the correct values the
				// server rendered into the boxes. Leave them be until there is a value.
				if ( '' === slider.value ) {
					return;
				}
				const values = slider.value.split( ',' );
				numbers.forEach( ( number, i ) => {
					number.value = values[ i ] || '0';
					number.disabled = slider.disabled || slider.readOnly;
				} );
			};
			preciseContainers.set( container, sync );
			numbers.forEach( ( number, index ) => {
				number.addEventListener( 'change', () => {
					if ( number.value === '' || ! Number.isFinite( number.valueAsNumber ) ) {
						sync();
						return;
					}
					const min = Number( slider.min ) || 0;
					const max = slider.max === '' ? 100 : Number( slider.max );
					const step = Number( slider.step ) || 1;
					let value = Math.max( min, Math.min( max, number.valueAsNumber ) );
					if ( slider.step !== 'any' ) {
						const count = Math.min( Math.floor( ( max - min ) / step ), Math.round( ( value - min ) / step ) );
						const offset = Math.max( 0, count ) * step;
						value = min + offset;
					}
					const values = slider.value.split( ',' );
					values[ index ] = Math.max( min, Math.min( max, value ) );
					slider.value = values.join( ',' );
					// The range slider's existing change handler applies gap constraints.
					slider.dispatchEvent( new Event( 'change', { bubbles: true } ) );
					slider.dispatchEvent( new Event( 'input', { bubbles: true } ) );
					sync();
				} );
			} );
			slider.addEventListener( 'input', sync );
			slider.addEventListener( 'change', sync );
			// The hidden input gets its value after this runs, with no event to say so.
			window.addEventListener( 'load', sync, { once: true } );
			const range = container.querySelector( '.frm-slider-range' );
			if ( range ) {
				new window.MutationObserver( sync ).observe( range, { attributes: true, attributeFilter: [ 'style' ] } );
			}
			new window.MutationObserver( sync ).observe( slider, { attributes: true, attributeFilter: [ 'disabled', 'readonly' ] } );
			sync();
		} );
	}

	// ==========================================================================
	// BOOT
	// ==========================================================================

	/**
	 * Keep --frmpro-p, the slider's position from 0 to 1, current on every native
	 * slider, so the stylesheet can center the thumb on its value.
	 *
	 * @since 7.2
	 * @return {void}
	 */
	function initThumbPositions() {
		document.querySelectorAll( '.frm_range_container input[type="range"][data-frmrange]' ).forEach( input => {
			if ( input.closest( '.frm_field_box' ) ) {
				return;
			}
			const update = () => {
				const min = parseFloat( input.min ) || 0;
				const max = input.max === '' ? 100 : Number( input.max );
				const position = max > min ? Math.max( 0, Math.min( 1, ( Number( input.value ) - min ) / ( max - min ) ) ) : 0;
				const value = String( position );
				if ( input.style.getPropertyValue( '--frmpro-p' ) !== value ) {
					input.style.setProperty( '--frmpro-p', value );
				}
			};
			if ( ! thumbInputs.has( input ) ) {
				thumbInputs.add( input );
				input.addEventListener( 'input', update );
				input.addEventListener( 'change', update );
			}
			update();
		} );
	}

	function boot() {
		initThumbPositions();
		initLinkedGroups( data.groups );
		initPreciseInputs();
	}

	// AJAX pagination replaces the fields after the initial document load.
	// Observe inserted sliders throughout the form's lifetime, including Back.
	function observeSliders() {
		if ( typeof MutationObserver === 'undefined' ) {
			return;
		}

		let timer;
		const observer = new window.MutationObserver( records => {
			const hasSliders = records.some( record => record.type === 'attributes'
				? record.target.matches( '.frm_form_field, .frm_section_heading, .frm_section, .frm_range_container' ) ||
					( record.attributeName === 'disabled' && record.target.matches( 'input[type="range"], fieldset' ) )
				: Array.from( record.addedNodes ).some( node =>
					node.nodeType === 1 && ( node.matches( 'input[type="range"], .frm_range_container' ) ||
					node.querySelector( 'input[type="range"], .frm_range_container' ) )
				) );
			if ( hasSliders ) {
				clearTimeout( timer );
				timer = setTimeout( boot, 0 );
			}
		} );
		observer.observe( document.body, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'class', 'style', 'hidden', 'disabled' ] } );
	}

	function initialize() {
		boot();
		observeSliders();
		document.addEventListener( 'frmShowField', boot );
		document.addEventListener( 'reset', () => setTimeout( boot, 0 ) );
	}

	if ( typeof document !== 'undefined' ) {
		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', initialize );
		} else {
			initialize();
		}
	}

	if ( typeof window !== 'undefined' ) {
		window.frmProSlider = { normalizeGroup: frmProSliderNormalizeGroup, snapToTotal: frmProSliderSnapToTotal, allocateTotal };
	}
}() );
