/**
 * This file is loaded on the entries page.
 *
 */
( function () {
	/** globals frmDom, wp */

	if ( 'undefined' === typeof frmDom || 'undefined' === typeof wp ) {
		return;
	}

	const __ = wp.i18n.__;

	const selectAll = createSelectAll();

	/**
	 * Offers to select every entry the list matches, not only the rows on this page.
	 *
	 * Selecting all sends a select_all flag and a nonce with the bulk action instead of entry
	 * ids. The server works out which entries the search matches, so the request stays the same
	 * size however many entries there are.
	 *
	 * @since 7.1
	 *
	 * @return {Object} The selection, which reads as nothing selected when the list has no table.
	 */
	function createSelectAll() {
		const data = 'undefined' === typeof frmEntriesData ? null : frmEntriesData.selectAll;
		const form = document.getElementById( 'posts-filter' );
		const table = form?.querySelector( '.wp-list-table' );
		const totalElement = document.getElementById( 'frm-entries-total' );
		const total = totalElement ? parseInt( totalElement.dataset.totalEntries, 10 ) || 0 : 0;
		const state = { on: false };
		const selection = {
			isOn: () => state.on,
			getTotal: () => total,
			isFilteredList: () => Boolean( data?.isFilteredList ),
			setTriggerActions: () => {},
		};

		if ( ! data || ! table ) {
			return selection;
		}

		const rowCheckboxSelector = 'input[name="item-action[]"]';
		const searchFieldNames = [ 's', 'fid' ];
		const searchAtLoad = searchFieldNames.map( ( name ) => form.elements[ name ]?.value );
		const bar = frmDom.div( { className: 'frm-select-all-entries' } );
		const selectAllField = createHiddenInput( 'select_all', '1' );
		const triggerActionsField = createHiddenInput( 'trigger_on_delete_entry_actions', 'delete' );

		bar.setAttribute( 'role', 'status' );
		bar.hidden = true;
		table.before( bar );

		function createHiddenInput( name, value ) {
			const input = frmDom.tag( 'input' );
			input.type = 'hidden';
			input.name = name;
			input.value = value;
			return input;
		}

		function getRowCheckboxes() {
			return Array.from( document.querySelectorAll( rowCheckboxSelector ) );
		}

		function setOn( on ) {
			state.on = on;

			if ( on ) {
				form.append( selectAllField );
				return;
			}

			selectAllField.remove();
			triggerActionsField.remove();
		}

		function clear() {
			table.querySelectorAll( 'input[type="checkbox"]' ).forEach( ( checkbox ) => {
				checkbox.checked = false;
			} );
			sync();
		}

		function renderBar( pageCount ) {
			const { i18n } = data;
			const link = frmDom.tag( 'button', { className: 'frm-select-all-link' } );
			link.type = 'button';

			if ( state.on ) {
				link.textContent = i18n.clearSelection;
				link.addEventListener( 'click', clear );
				bar.replaceChildren(
					( selection.isFilteredList() ? i18n.allMatchingSelected : i18n.allSelected ).replace( '%d', total ),
					' ',
					link
				);
				return;
			}

			link.textContent = ( selection.isFilteredList() ? i18n.selectAllMatching : i18n.selectAllEntries ).replace( '%d', total );
			link.addEventListener( 'click', () => {
				setOn( true );
				sync();
			} );
			bar.replaceChildren( i18n.allOnPage.replace( '%d', pageCount ), ' ', link );
		}

		function sync() {
			const checkboxes = getRowCheckboxes();
			const allOnPage = checkboxes.length > 0 && checkboxes.every( ( checkbox ) => checkbox.checked );

			if ( ! allOnPage ) {
				setOn( false );
			}

			bar.hidden = ! allOnPage || total <= checkboxes.length;

			if ( ! bar.hidden ) {
				renderBar( checkboxes.length );
			}
		}

		// WordPress ticks the rows from the header checkbox without firing change events, so check after each click.
		table.addEventListener( 'click', ( event ) => {
			if ( event.target.matches( 'input[type="checkbox"]' ) ) {
				setTimeout( sync, 0 );
			}
		} );

		form.addEventListener( 'submit', ( event ) => {
			if ( ! state.on ) {
				return;
			}

			// Only Apply applies a bulk action. Searching or paging with every entry selected must not delete them.
			if ( ! [ 'doaction', 'doaction2' ].includes( event.submitter?.id ) ) {
				setOn( false );
				return;
			}

			form.append( createHiddenInput( 'select_all_nonce', data.nonce ) );

			// The search is what selects the entries, so send the one the list is showing, not text typed since.
			searchFieldNames.forEach( ( name, index ) => {
				if ( form.elements[ name ] ) {
					form.elements[ name ].value = searchAtLoad[ index ];
				}
			} );

			// The rows on this page are only part of the selection, so leave their ids out of the request.
			getRowCheckboxes().forEach( ( checkbox ) => {
				checkbox.disabled = true;
			} );
		} );

		selection.setTriggerActions = ( trigger ) => {
			if ( trigger ) {
				form.append( triggerActionsField );
				return;
			}
			triggerActionsField.remove();
		};

		return selection;
	}

	function confirmDeleteAllEntriesModal( args ) {
		const self = this;
		const { link, initModal } = args;

		this.modal = initModal( '#frm_confirm_modal', '500px' );

		this.wrapper = document.getElementById( 'frm_confirm_modal' );
		this.confirmButton = document.getElementById( 'frm-confirmed-click' );

		this.confirmationInput = self.wrapper.querySelector( '.frm-delete-confirmation-input' );

		this.timeoutInterval = null;

		this.modalOptions = {
			heading: 'Delete all %entriesCount% entries?',
			headingSingleEntry: 'Delete the entry?',
			copy: '',
			inputPlaceholder: 'Type in "DELETE ALL" to delete all entries',
			entriesCount: 0,
		};

		this.countEntries = function () {
			if ( selectAll.isOn() ) {
				self.modalOptions.entriesCount = selectAll.getTotal();
				return self.modalOptions.entriesCount;
			}

			self.modalOptions.entriesCount = 0;
			document.querySelectorAll( 'input[name="item-action[]"]' ).forEach( ( checkbox ) => {
				if ( checkbox.checked ) {
					self.modalOptions.entriesCount++;
				}
			} );
			return self.modalOptions.entriesCount;
		};

		this.getHeading = function () {
			if ( 1 === self.modalOptions.entriesCount ) {
				return self.modalOptions.headingSingleEntry;
			}
			return self.modalOptions.heading.replace( '%entriesCount%', self.modalOptions.entriesCount );
		};

		this.getCopy = function () {
			if ( ! link.getAttribute( 'data-frmverify' ) ) {
				return self.modalOptions.copy;
			}

			const copy = window.frmDom.tag( 'span' );
			copy.innerHTML = link.getAttribute( 'data-frmverify' );

			return ( self.modalOptions.copy = copy );
		};

		this.getConfirmationInput = function () {
			self.confirmationInput = window.frmDom.tag( 'input', {
				className: 'frm-delete-confirmation-input',
			} );
			self.confirmationInput.setAttribute( 'type', 'text' );
			return self.confirmationInput;
		};

		this.getOnDeleteActionsTriggerCheckbox = function () {
			const checkbox = window.frmDom.tag( 'input' );
			checkbox.type = 'checkbox';
			checkbox.id = 'frm_trigger_on_delete_entry_actions';
			checkbox.addEventListener( 'click', ( e ) => {
				self.updateOnDeleteURL( e.target.checked );
			} );

			const label = window.frmDom.tag( 'label', {
				children: [
					checkbox,
					document.createTextNode(
						__( 'Trigger all actions that happen "on entry deleted"', 'formidable-pro' )
					),
				],
			} );
			label.for = 'frm_trigger_on_delete_entry_actions';

			return label;
		};

		this.updateOnDeleteURL = function ( triggerOnDeleteActions = true ) {
			if ( selectAll.isOn() ) {
				// Bulk delete submits the list's form, so the choice goes in a field. The button still needs the
				// link's href, because that is what tells the bulk delete handler to submit the form.
				selectAll.setTriggerActions( true === triggerOnDeleteActions );
				self.confirmButton.setAttribute( 'href', link.getAttribute( 'href' ) );
				return;
			}

			let redirectURL = link.getAttribute( 'href' );
			if ( triggerOnDeleteActions ) {
				redirectURL += '&trigger_on_delete_entry_actions=delete';
			}
			self.confirmButton.setAttribute( 'href', redirectURL );
		};

		this.initConfirmButton = function ( active ) {
			self.confirmButton.classList.add( link.getAttribute( 'data-frmverify-btn' ) );
			if ( true === active ) {
				self.confirmButton.classList.remove( 'frm-btn-inactive' );
				self.confirmButton.classList.add( 'dismiss' );
				const triggerActionsOnDeleteEl = document.getElementById( 'frm_trigger_on_delete_entry_actions' );
				self.updateOnDeleteURL( triggerActionsOnDeleteEl ? triggerActionsOnDeleteEl.checked : false );
				return;
			}
			self.confirmButton.setAttribute( 'href', '#' );
			self.confirmButton.classList.add( 'frm-btn-inactive' );
			self.confirmButton.classList.remove( 'dismiss' );
			self.modal.one( 'dialogclose', () => {
				self.confirmButton.classList.remove( 'frm-btn-inactive' );
			} );
		};

		this.initConfirmationInput = function () {
			self.confirmationInput.placeholder = self.modalOptions.inputPlaceholder;
			self.confirmationInput.addEventListener( 'keydown', () => {
				clearTimeout( self.timeoutInterval );
				self.timeoutInterval = setTimeout( self.confirmationCheck, 100 );
			} );
		};

		this.confirmationCheck = function () {
			if ( 'delete all' === self.confirmationInput.value.toLowerCase().trim() ) {
				self.initConfirmButton( true );
				return;
			}
			self.initConfirmButton( false );
		};

		this.initModal = function () {
			if ( null === self.wrapper || null === self.wrapper.querySelector( '.frm-confirm-msg' ) ) {
				return;
			}
			const copyWrapper = self.wrapper.querySelector( '.frm-confirm-msg' );
			copyWrapper.classList.add( 'frm-delete-all-entries-modal-confirmation' );
			copyWrapper.innerHTML = '';
			copyWrapper.append( window.frmDom.tag( 'h2', self.getHeading() ) );
			copyWrapper.append( self.getCopy() );
			copyWrapper.append( self.getConfirmationInput() );
			const deletesWholeForm = selectAll.isOn() && ! selectAll.isFilteredList();

			if ( deletesWholeForm && ( 'undefined' === typeof frmEntriesData || frmEntriesData.hasPostAction === '0' ) ) {
				copyWrapper.append( self.getOnDeleteActionsTriggerCheckbox() );
			}

			self.initConfirmationInput();
			self.initConfirmButton( false );
		};

		this.openModal = function () {
			if ( false === self.modal || 0 === self.countEntries() ) {
				return false;
			}
			self.initModal();
			self.modal.dialog( 'open' );
		};

		return this.openModal();
	}

	function addFilter( hookName, callback ) {
		wp.hooks.addFilter( hookName, 'formidable', callback );
	}

	addFilter( 'frm_on_multiple_entries_delete', confirmDeleteAllEntriesModal );

	const resendEmailTrigger = document.getElementById( 'frm_resend_email' );
	if ( resendEmailTrigger ) {
		/**
		 * Resend emails when the "Resend emails" trigger is clicked in the sidebar.
		 *
		 * @since 6.10
		 *
		 * @param {Event} event
		 * @return {void}
		 */
		const resendEmail = ( event ) => {
			event.preventDefault();

			const link = resendEmailTrigger;
			const entryId = link.dataset.eid;
			const formId = link.dataset.fid;

			let label = link.querySelector( '.frm_link_label' );
			if ( ! label ) {
				label = link;
			}

			jQuery( label ).append( '<span class="frm-wait"></span>' );

			jQuery.ajax( {
				type: 'POST',
				url: frm_js.ajax_url, // eslint-disable-line camelcase
				data: {
					action: 'frm_entries_send_email',
					entry_id: entryId,
					form_id: formId,
					nonce: frm_js.nonce, // eslint-disable-line camelcase
				},
				success( msg ) {
					label.innerHTML = '';
					jQuery( link ).after( msg );
				},
			} );
			return false;
		};

		resendEmailTrigger.addEventListener( 'click', resendEmail );
	}
} )();
