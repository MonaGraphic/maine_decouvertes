/**
 * admin/slider.js, Formidable Pro slider builder script.
 *
 * Presentation only. Nothing here talks to the server: saving goes through
 * Formidable's own field_options cycle, so there is no AJAX, no nonce and no
 * auto-save.
 *
 *   1. Show or hide the linked-group settings when the group select changes.
 *   2. Keep a group's name/total/mode identical on every member of that group.
 *   3. Keep the canvas's number boxes and group warnings in step with the settings.
 *
 * Listeners are delegated on `document`, so they work for field
 * panels the builder inserts after load.
 */
( function() {
	'use strict';

	const HIDDEN_CLASS = 'frm_hidden';

	/*
	 * The three settings that belong to the GROUP rather than to one slider.
	 * Each is stored on every member (there is no group table, see
	 * FrmProSliderFieldOptions), and each also rides on the group's <option> so a
	 * slider being switched into the group can be filled without the server.
	 * Both copies have to move together, which is why the pairing lives here
	 * instead of being spelled out at each use.
	 */
	const GROUP_SETTINGS = [
		{ selector: '.frmpro-input-name', dataKey: 'frmproName' },
		{ selector: '.frmpro-input-total', dataKey: 'frmproTotal' },
		{ selector: '.frmpro-input-mode', dataKey: 'frmproMode' }
	];

	/**
	 * Array.prototype.forEach over a NodeList, for older browsers.
	 *
	 * @param {NodeList} nodes    Nodes to walk.
	 * @param {Function} callback Called with each node.
	 */
	function each( nodes, callback ) {
		Array.prototype.forEach.call( nodes, callback );
	}

	/**
	 * Show or hide the element a control points at with data-frmpro-toggle.
	 *
	 * @param {HTMLElement} control Control carrying the data attribute.
	 * @param {boolean}     show    Whether the target should be visible.
	 */
	function applyToggle( control, show ) {
		const target = control.dataset.frmproToggle
			? document.querySelector( control.dataset.frmproToggle )
			: null;

		if ( target ) {
			target.classList.toggle( HIDDEN_CLASS, ! show );
		}
	}

	/**
	 * The canvas element for the field whose settings panel holds a control.
	 *
	 * The canvas row and the settings panel are separate DOM trees, linked only
	 * by the field id.
	 *
	 * @param {HTMLElement} control A control inside the settings panel.
	 *
	 * @return {?HTMLElement} The canvas field element, or null.
	 */
	function canvasFieldFor( control ) {
		const panel = control.closest( '[data-field-id]' );

		return panel ? document.getElementById( `frm_field_id_${ panel.dataset.fieldId }` ) : null;
	}

	/**
	 * Fill the group settings from whichever group the select now points at.
	 *
	 * Each option carries its group's name, total and mode as data attributes
	 * (rendered in linked-group-card.php), so switching between groups shows the
	 * settings that actually belong to the chosen one instead of leaving the
	 * previous group's values behind. The "create a new group" option carries the
	 * registered defaults, so picking it clears the fields.
	 *
	 * Nothing is saved here, these are the same inputs Formidable will persist
	 * when the form is saved.
	 *
	 * @param {HTMLSelectElement} groupSelect The group select.
	 */
	function loadGroupSettings( groupSelect ) {
		const option = groupSelect.selectedOptions[ 0 ];
		const card = groupSelect.closest( '.frmpro-group-card' );

		if ( ! option || ! card || '' === groupSelect.value ) {
			return;
		}

		GROUP_SETTINGS.forEach( function( setting ) {
			const input = card.querySelector( setting.selector );
			const value = option.dataset[ setting.dataKey ];

			// undefined means the option carries no value for this field, which is
			// different from an intentionally empty name.
			if ( input && undefined !== value ) {
				input.value = value;
			}
		} );
	}

	/**
	 * Put another slider's settings panel into the builder's save form.
	 *
	 * The builder keeps every panel but the selected one beside its field preview,
	 * outside the form it serializes on save, and moves a panel in when the person
	 * selects or edits it. Setting a control on a panel from here is neither, so
	 * without this the change is shown but never saved.
	 *
	 * @param {HTMLElement} control A control inside the panel to save.
	 */
	function includeInSave( control ) {
		const panel = control.closest( '.frm-single-settings' );

		if ( panel && window.frmAdminBuild?.moveFieldSettings ) {
			window.frmAdminBuild.moveFieldSettings( panel );
		}
	}

	/**
	 * The Linked group select in another slider's own settings panel.
	 *
	 * @param {string} fieldId Field ID.
	 *
	 * @return {?HTMLSelectElement} The select, or null when that panel is not in the page.
	 */
	function groupSelectFor( fieldId ) {
		return document.getElementById( `frmpro-group-${ fieldId }` );
	}

	/**
	 * Tick the sliders that belong to the card's current group, and count them.
	 *
	 * Membership lives in each slider's own Linked group select, so that is what
	 * is read here, not the state rendered at page load.
	 *
	 * @param {HTMLElement} card A .frmpro-group-card.
	 */
	function refreshMembers( card ) {
		const groupId = cardGroupId( card );
		let count = 1;

		each( card.querySelectorAll( '.frmpro-member-toggle' ), function( toggle ) {
			const select = groupSelectFor( toggle.dataset.frmproFieldId );
			const group = select ? select.value : toggle.dataset.frmproSavedGroup;

			toggle.disabled = ! select;
			toggle.checked = '' !== groupId && group === groupId;
			count += toggle.checked ? 1 : 0;

			const elsewhere = toggle.parentElement.querySelector( '.frmpro-member-elsewhere' );
			if ( elsewhere ) {
				const inOtherGroup = '' !== group && group !== groupId;
				elsewhere.classList.toggle( HIDDEN_CLASS, ! inOtherGroup );
				if ( inOtherGroup ) {
					// The other slider's own card holds its group's name, as typed so far.
					const name = document.getElementById( `frmpro-name-${ toggle.dataset.frmproFieldId }` )?.value.trim();
					// A replacer function, so a `$&` or `$1` typed in the name is not read as a pattern.
					elsewhere.textContent = card.dataset.frmproInGroup.replace( '%s', () => name || card.dataset.frmproNoName );
				}
			}
		} );

		const counter = card.querySelector( '.frmpro-member-count' );
		if ( counter ) {
			counter.textContent = String( count );
		}
	}

	/**
	 * Refresh every card's member list, after any slider's membership changed.
	 */
	function refreshAllMembers() {
		each( document.querySelectorAll( '.frmpro-group-card' ), refreshMembers );
	}

	/**
	 * The name a slider has in the builder right now.
	 *
	 * @param {string} fieldId Field ID.
	 *
	 * @return {string} The name typed in the field's settings, or its canvas label.
	 */
	function sliderName( fieldId ) {
		const input = document.getElementById( `frm_name_${ fieldId }` );

		if ( input ) {
			return input.value;
		}

		const label = document.querySelector( `#field_label_${ fieldId } .frm_builder_field_name` );

		return label ? label.textContent.trim() : '';
	}

	/**
	 * The single-value sliders on a form, in the order the canvas shows them.
	 *
	 * Only a slider that can join a group renders a group card, so a canvas slider
	 * whose card is missing (a double-handle range slider) is left out. Sliders
	 * inside a repeater carry the repeater's form id, so they are left out too, as
	 * they are on the server.
	 *
	 * @param {string} formId Form ID.
	 *
	 * @return {string[]} Field IDs.
	 */
	function linkableSliderIds( formId ) {
		const ids = [];

		each( document.querySelectorAll( 'li.frm_field_box[data-type="range"]' ), function( item ) {
			if ( item.dataset.formid === formId && groupSelectFor( item.dataset.fid ) ) {
				ids.push( item.dataset.fid );
			}
		} );

		return ids;
	}

	/**
	 * Swap a card between its empty state and its controls.
	 *
	 * @param {HTMLElement} card     A .frmpro-group-card.
	 * @param {boolean}     hasOther Whether there is another slider to link to.
	 */
	function setCardEmpty( card, hasOther ) {
		const select = card.querySelector( '.frmpro-input-group-id' );

		card.querySelector( '.js-frmpro-group-empty' )?.classList.toggle( HIDDEN_CLASS, hasOther );
		select.classList.toggle( HIDDEN_CLASS, ! hasOther );
		applyToggle( select, hasOther && '' !== select.value );
	}

	/**
	 * Rebuild a card's member rows from the sliders now on the canvas.
	 *
	 * The cards are rendered by the server for the sliders on the form when the
	 * page loaded, and the builder inserts or removes one field without
	 * re-rendering the others. Without this, a slider's card keeps saying there
	 * is nothing to link to after a second slider is added, and never lists it.
	 *
	 * Existing rows are kept, so a ticked box and its focus survive, and a row is
	 * only moved when it is out of place.
	 *
	 * @param {HTMLElement} card A .frmpro-group-card.
	 */
	function syncCardMembers( card ) {
		const list = card.querySelector( '.js-frmpro-member-list' );
		const template = card.querySelector( '.js-frmpro-member-template' );

		if ( ! list || ! template ) {
			return;
		}

		const ownId = card.dataset.fieldId;
		const others = linkableSliderIds( card.dataset.formId ).filter( id => id !== ownId );
		const rows = new Map();

		each( list.querySelectorAll( '.frmpro-member-toggle' ), function( toggle ) {
			rows.set( toggle.dataset.frmproFieldId, toggle.closest( 'label' ) );
		} );

		others.forEach( function( id, index ) {
			let row = rows.get( id );

			if ( row ) {
				rows.delete( id );
			} else {
				row = template.content.firstElementChild.cloneNode( true );
				row.querySelector( '.frmpro-member-toggle' ).dataset.frmproFieldId = id;
			}

			const name = row.querySelector( '.frmpro-member-name' );
			const current = sliderName( id );
			if ( name.textContent !== current ) {
				name.textContent = current;
			}

			// The first child is this field's own row.
			if ( list.children[ index + 1 ] !== row ) {
				list.insertBefore( row, list.children[ index + 1 ] || null );
			}
		} );

		// Whatever is left was deleted from the form.
		rows.forEach( row => row.remove() );

		const ownName = card.querySelector( '.js-frmpro-this-name' );
		if ( ownName && ownName.textContent !== sliderName( ownId ) ) {
			ownName.textContent = sliderName( ownId );
		}

		setCardEmpty( card, others.length > 0 );
	}

	let syncQueued = false;

	/**
	 * Bring every card in line with the canvas, once per frame at most.
	 *
	 * The canvas mutates many times while a field is inserted or dragged, and a
	 * name is synced on every keystroke, so the work is batched.
	 */
	function queueCardSync() {
		if ( syncQueued ) {
			return;
		}

		syncQueued = true;
		window.requestAnimationFrame( function() {
			syncQueued = false;
			each( document.querySelectorAll( '.frmpro-group-card' ), syncCardMembers );
			refreshAllMembers();
		} );
	}

	/**
	 * Put another slider into this card's group, or take it out, by setting that
	 * slider's own Linked group select and letting the usual change handling run.
	 *
	 * A group created in this card has no option in the other select yet, so the
	 * one this card is showing is copied across, carrying the settings as they are
	 * now so the joiner is filled with them.
	 *
	 * @param {HTMLInputElement} toggle The member checkbox.
	 */
	function setMembership( toggle ) {
		const card = toggle.closest( '.frmpro-group-card' );
		const select = groupSelectFor( toggle.dataset.frmproFieldId );
		const groupId = card ? cardGroupId( card ) : '';

		if ( ! select || '' === groupId ) {
			return;
		}

		includeInSave( select );

		if ( ! toggle.checked ) {
			select.value = '';
		} else {
			let option = Array.prototype.find.call( select.options, o => o.value === groupId );

			if ( ! option ) {
				option = card.querySelector( '.frmpro-input-group-id' ).selectedOptions[ 0 ].cloneNode( true );
				option.removeAttribute( 'selected' );
				GROUP_SETTINGS.forEach( function( setting ) {
					const input = card.querySelector( setting.selector );

					if ( input ) {
						option.dataset[ setting.dataKey ] = input.value;
					}
				} );
				select.append( option );
			}

			select.value = groupId;
		}

		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	/**
	 * The group a card currently points at, or '' when it is not linked.
	 *
	 * @param {HTMLElement} card A .frmpro-group-card.
	 *
	 * @return {string} Group id.
	 */
	function cardGroupId( card ) {
		const select = card.querySelector( '.frmpro-input-group-id' );

		return select ? select.value : '';
	}

	/**
	 * Which of the group settings a control is, or null if it is not one.
	 *
	 * @param {HTMLElement} control The control that changed.
	 *
	 * @return {?Object} Entry from GROUP_SETTINGS.
	 */
	function settingFor( control ) {
		for ( let i = 0; i < GROUP_SETTINGS.length; i++ ) {
			if ( control.matches( GROUP_SETTINGS[ i ].selector ) ) {
				return GROUP_SETTINGS[ i ];
			}
		}

		return null;
	}

	/**
	 * Copy a group setting from the card being edited onto every other member of
	 * the same group, and onto that group's <option> in every select.
	 *
	 * The total, name and mode describe the GROUP, but there is no group table to
	 * put them in, they are ordinary field options, stored once per member. The
	 * panel therefore shows an editable "Group total" on every member, and
	 * without this the members diverge: editing one leaves the others holding
	 * their old value, the form save persists all of them, and the front end then
	 * applies whichever member it resolves the group from while the builder still
	 * displays a different number. Mirroring the edit means every member is saved
	 * with the same value, so no resolution rule can disagree.
	 *
	 * Every member's panel is already in the builder DOM (Formidable renders each
	 * field's settings inside its own row), so this reaches them all without
	 * asking the server. Assigning .value fires no input event, so there is no
	 * feedback loop between the cards.
	 *
	 * @param {HTMLElement} control The name, total or mode control that changed.
	 */
	function syncGroupSetting( control ) {
		const card = control.closest( '.frmpro-group-card' );

		if ( ! card ) {
			return;
		}

		const setting = settingFor( control );
		const groupId = cardGroupId( card );

		if ( ! setting || '' === groupId ) {
			return;
		}

		each( document.querySelectorAll( '.frmpro-group-card' ), function( other ) {
			if ( other === card || cardGroupId( other ) !== groupId ) {
				return;
			}

			const input = other.querySelector( setting.selector );

			if ( input && input.value !== control.value ) {
				includeInSave( input );
				input.value = control.value;
			}
		} );

		/*
		 * The <option> copies are what loadGroupSettings() reads when a slider is
		 * switched INTO this group, so leaving them behind would hand the next
		 * joiner the value from page load. Matched in JS rather than with an
		 * attribute selector so the group id never has to be escaped.
		 */
		each( document.querySelectorAll( '.frmpro-input-group-id option' ), function( option ) {
			if ( option.value === groupId ) {
				option.dataset[ setting.dataKey ] = control.value;
			}
		} );
	}

	// A group is chosen (or "create a new group" was picked) whenever the select
	// has a value; the empty option means "not linked".
	document.addEventListener( 'change', function( e ) {
		const groupSelect = e.target.closest( '.frmpro-input-group-id' );

		if ( groupSelect ) {
			applyToggle( groupSelect, '' !== groupSelect.value );
			loadGroupSettings( groupSelect );
			refreshAllMembers();
			return;
		}

		const memberToggle = e.target.closest( '.frmpro-member-toggle' );

		if ( memberToggle ) {
			setMembership( memberToggle );
			return;
		}

		if ( e.target.matches( '.frmpro-input-total' ) ) {
			commitGroupTotal( e.target );
		}

		// The Behaviour select reports on change; the text inputs are handled by
		// the input listener below. Both routes end in the same mirror.
		syncGroupSetting( e.target );
	} );

	document.addEventListener( 'input', function( e ) {
		// A slider renamed, or a group renamed: the member rows show both names.
		if ( e.target.matches( '[id^="frm_name_"], .frmpro-input-name' ) ) {
			queueCardSync();
		}

		if ( e.target.matches( '.frmpro-input-total' ) ) {
			checkGroupTotal( e.target );

			// An invalid total stays on this card only. Commit restores a valid one
			// and mirrors that, so the other members never show the bad value.
			if ( ! isValidGroupTotal( e.target.value ) ) {
				return;
			}
		}

		// Group name/total typed: mirror it onto the group's other members.
		syncGroupSetting( e.target );
	} );

	// The total each input held before the current edit, restored when the edit is invalid.
	const validTotals = new WeakMap();

	document.addEventListener( 'focusin', function( e ) {
		if ( e.target.matches( '.frmpro-input-total' ) && isValidGroupTotal( e.target.value ) ) {
			validTotals.set( e.target, e.target.value );
		}
	} );

	/**
	 * Whether a group total can be saved as typed.
	 *
	 * The server floors a total at 1, so anything else would be changed on save
	 * without a word.
	 *
	 * @since 7.2
	 * @param {string} value The typed total.
	 * @return {boolean} True for a number of at least 1.
	 */
	function isValidGroupTotal( value ) {
		const trimmed = value.trim();
		return /^\d+(?:\.\d+)?$/.test( trimmed ) && Number( trimmed ) >= 1;
	}

	/**
	 * Flag an invalid total while it is typed, and remember the last valid one.
	 *
	 * @since 7.2
	 * @param {HTMLInputElement} input The group total input.
	 * @return {void}
	 */
	function checkGroupTotal( input ) {
		const valid = isValidGroupTotal( input.value );
		input.classList.toggle( 'frm_invalid_field', ! valid );
		input.setAttribute( 'aria-invalid', valid ? 'false' : 'true' );
		if ( valid ) {
			validTotals.set( input, input.value );
			input.closest( '.frmpro-group-card' )?.querySelector( '.js-frmpro-total-error' )?.classList.add( HIDDEN_CLASS );
		}
	}

	/**
	 * Put the last valid total back when an invalid one is committed, and say so.
	 *
	 * @since 7.2
	 * @param {HTMLInputElement} input The group total input.
	 * @return {void}
	 */
	function commitGroupTotal( input ) {
		const error = input.closest( '.frmpro-group-card' )?.querySelector( '.js-frmpro-total-error' );
		input.removeAttribute( 'aria-invalid' );
		if ( isValidGroupTotal( input.value ) ) {
			input.classList.remove( 'frm_invalid_field' );
			error?.classList.add( HIDDEN_CLASS );
			return;
		}

		const previous = validTotals.get( input );
		input.value = previous || ( isValidGroupTotal( input.defaultValue ) ? input.defaultValue : '100' );
		input.classList.remove( 'frm_invalid_field' );
		showAlert( error );
	}

	/**
	 * Show an alert and refill its text, since screen readers do not announce
	 * an alert that was already in the page when it is only unhidden.
	 *
	 * @since 7.2
	 * @param {HTMLElement|null} alert The role="alert" element.
	 * @return {void}
	 */
	function showAlert( alert ) {
		if ( ! alert ) {
			return;
		}
		const wasHidden = alert.classList.contains( HIDDEN_CLASS );
		alert.classList.remove( HIDDEN_CLASS );
		if ( ! wasHidden ) {
			return;
		}
		const text = alert.textContent;
		alert.textContent = '';
		setTimeout( () => {
			alert.textContent = text;
		}, 50 );
	}

	const precisePreviews = new WeakSet();

	/**
	 * Keep builder number controls in sync with the rendered slider settings.
	 *
	 * @since 7.2
	 * @param {HTMLElement} panel Slider settings panel.
	 * @return {void}
	 */
	function syncPrecisePreview( panel ) {
		const canvas = canvasFieldFor( panel );
		const container = canvas?.querySelector( '.frm_range_container' );
		const preview = container?.querySelector( '.frmpro-slider-precise-preview' );
		if ( ! preview ) {
			return;
		}

		const enabled = panel.querySelector( 'input[name*="frmpro_precise_input"]' ).checked;
		container.querySelector( '[data-frmpro-slider-display]' ).hidden = enabled;
		preview.classList.toggle( HIDDEN_CLASS, ! enabled );

		const settings = panel.closest( '.frm-single-settings' );
		const slider = container.querySelector( 'input[type="range"], input[type="hidden"]' );
		const min = settings.querySelector( '[id^="frm_minnum_"]' ).value || '0';
		const max = settings.querySelector( '[id^="frm_maxnum_"]' ).value || '100';
		const step = settings.querySelector( '[id^="frm_step_"]' ).value || '1';
		let values = [ slider.value ];
		if ( slider.type === 'hidden' ) {
			const low = parseFloat( container.querySelector( '.min-handle' ).style.left );
			const high = 100 - parseFloat( container.querySelector( '.max-handle' ).style.right );
			values = [ low, high ].map( position => {
				const offset = position / 100 * ( max - min );
				return Number( min ) + offset;
			} );
		}
		preview.querySelectorAll( '.frmpro-slider-number' ).forEach( ( number, index ) => {
			for ( const [ attribute, value ] of Object.entries( { min, max, step } ) ) {
				if ( number[ attribute ] !== value ) {
					number[ attribute ] = value;
				}
			}
			number.value = String( Number( Number( values[ index ] ).toFixed( 10 ) ) );
		} );

		if ( ! precisePreviews.has( container ) ) {
			precisePreviews.add( container );
			new window.MutationObserver( () => syncPrecisePreview( panel ) ).observe( container, {
				childList: true,
				characterData: true,
				subtree: true,
				attributes: true,
				attributeFilter: [ 'style', 'min', 'max', 'step', 'value' ]
			} );
		}
	}

	/**
	 * Warn when the current members cannot satisfy their group's total rule.
	 *
	 * @since 7.2
	 * @return {void}
	 */
	function syncGroupWarnings() {
		const groups = new Map();
		document.querySelectorAll( '.frmpro-group-card' ).forEach( card => {
			const groupId = card.querySelector( '.frmpro-input-group-id' ).value;
			// Decide every warning first, so one that stays visible is not announced again.
			card.querySelector( '.js-frmpro-group-warning' ).dataset.frmproShow = '';
			if ( ! groupId ) {
				return;
			}
			const key = `${ card.dataset.formId }:${ groupId }`;
			if ( ! groups.has( key ) ) {
				groups.set( key, [] );
			}
			groups.get( key ).push( card );
		} );
		groups.forEach( cards => {
			if ( cards.length < 2 ) {
				return;
			}
			const minimums = [];
			const maximums = [];
			const steps = [];
			cards.forEach( card => {
				const settings = card.closest( '.frm-single-settings' );
				minimums.push( Number( settings.querySelector( '[id^="frm_minnum_"]' ).value || 0 ) );
				maximums.push( Number( settings.querySelector( '[id^="frm_maxnum_"]' ).value || 100 ) );
				const step = settings.querySelector( '[id^="frm_step_"]' ).value;
				steps.push( step === 'any' ? 0.00000001 : Number( step ) || 1 );
			} );
			const total = Number( cards[ 0 ].querySelector( '.frmpro-input-total' ).value );
			const mode = cards[ 0 ].querySelector( '.frmpro-input-mode' ).value;
			const allocation = window.frmProSlider.allocateTotal( minimums, total, steps, maximums, minimums, mode );
			if ( allocation === null ) {
				cards.forEach( card => {
					card.querySelector( '.js-frmpro-group-warning' ).dataset.frmproShow = '1';
				} );
			}
		} );
		document.querySelectorAll( '.frmpro-group-card .js-frmpro-group-warning' ).forEach( warning => {
			if ( warning.dataset.frmproShow ) {
				showAlert( warning );
			} else {
				warning.classList.add( HIDDEN_CLASS );
			}
		} );
	}

	/**
	 * Sync after the builder has applied a settings edit to its preview.
	 *
	 * @since 7.2
	 * @param {Event} event Settings input or change event.
	 * @return {void}
	 */
	function onSliderSettingChanged( event ) {
		const settings = event.target.closest( '.frm-single-settings' );
		const panel = settings?.querySelector( '.frmpro-panel' );
		if ( panel ) {
			window.requestAnimationFrame( () => {
				syncPrecisePreview( panel );
				syncGroupWarnings();
			} );
		}
	}

	document.addEventListener( 'input', onSliderSettingChanged, true );
	document.addEventListener( 'change', onSliderSettingChanged, true );

	document.querySelectorAll( '.frmpro-panel' ).forEach( syncPrecisePreview );
	syncGroupWarnings();
	queueCardSync();

	// Sliders added, deleted, duplicated or moved in the builder.
	const canvas = document.getElementById( 'frm-show-fields' );
	if ( canvas ) {
		new window.MutationObserver( function( mutations ) {
			const fieldsChanged = mutations.some( function( mutation ) {
				return [ ...mutation.addedNodes, ...mutation.removedNodes ].some( node => node.nodeType === window.Node.ELEMENT_NODE && node.matches( 'li.frm_field_box' ) );
			} );

			if ( fieldsChanged ) {
				queueCardSync();
			}
		} ).observe( canvas, { childList: true, subtree: true } );
	}
	const settings = document.getElementById( 'frm-options-panel' );
	if ( settings ) {
		new window.MutationObserver( mutations => {
			syncGroupWarnings();
			mutations.forEach( mutation => {
				mutation.addedNodes.forEach( node => {
					if ( node.nodeType === window.Node.ELEMENT_NODE && node.querySelector( '.frmpro-panel' ) ) {
						node.querySelectorAll( '.frmpro-panel' ).forEach( syncPrecisePreview );
						// A new slider's panel can land after its canvas row.
						queueCardSync();
					}
				} );
			} );
		} ).observe( settings, { childList: true, subtree: true } );
	}
}() );
