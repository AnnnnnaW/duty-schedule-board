/* Duty Schedule Board — monthly editor */
( function () {
	'use strict';

	var i18n = window.dutyschedAdmin || {};

	function sprintf1( template, value ) {
		return String( template || '%s' ).replace( '%s', value );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var form = document.getElementById( 'dsb-calendar-form' );
		if ( ! form ) {
			return;
		}

		/**
		 * Add a person to a slot, unless they are already there.
		 *
		 * @param {HTMLElement} slot  .dsb-slot element
		 * @param {string}      id    Staff post ID
		 * @param {string}      label Display name
		 */
		function addStaff( slot, id, label ) {
			var box = slot.querySelector( '.dsb-slot__staff' );
			if ( ! box || ! id || box.querySelector( '.dsb-chip[data-id="' + id + '"]' ) ) {
				return;
			}

			var chip = document.createElement( 'span' );
			chip.className = 'dsb-chip';
			chip.setAttribute( 'data-id', id );

			var name = document.createElement( 'span' );
			name.className = 'dsb-chip__name';
			name.textContent = label;

			var remove = document.createElement( 'button' );
			remove.type = 'button';
			remove.className = 'dsb-chip__remove';
			remove.setAttribute( 'aria-label', sprintf1( i18n.removeLabel, label ) );
			remove.innerHTML = '&times;';

			var input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = box.getAttribute( 'data-field-name' );
			input.value = id;

			chip.appendChild( name );
			chip.appendChild( remove );
			chip.appendChild( input );
			box.appendChild( chip );
		}

		function clearStaff( slot ) {
			var box = slot.querySelector( '.dsb-slot__staff' );
			if ( box ) {
				box.innerHTML = '';
			}
		}

		function syncSlotState( slot ) {
			var checkbox = slot.querySelector( '.dsb-slot__closed input' );
			var add = slot.querySelector( '.dsb-slot__add' );
			if ( ! checkbox ) {
				return;
			}
			slot.classList.toggle( 'is-closed', checkbox.checked );
			if ( add ) {
				add.disabled = checkbox.checked;
			}
		}

		Array.prototype.forEach.call( form.querySelectorAll( '.dsb-slot' ), function ( slot ) {
			syncSlotState( slot );

			var checkbox = slot.querySelector( '.dsb-slot__closed input' );
			if ( checkbox ) {
				checkbox.addEventListener( 'change', function () {
					syncSlotState( slot );
				} );
			}

			var add = slot.querySelector( '.dsb-slot__add' );
			if ( add ) {
				add.addEventListener( 'change', function () {
					if ( ! add.value ) {
						return;
					}
					addStaff( slot, add.value, add.options[ add.selectedIndex ].text );
					add.selectedIndex = 0;
				} );
			}
		} );

		// Remove a chip (event delegation).
		form.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest ? e.target.closest( '.dsb-chip__remove' ) : null;
			if ( ! btn ) {
				return;
			}
			var chip = btn.parentNode;
			chip.parentNode.removeChild( chip );
			dirty = true;
		} );

		/**
		 * Selected options of a multiple select.
		 *
		 * @param {HTMLSelectElement} select Target select.
		 * @return {Array} Array of { value, label }.
		 */
		function selectedOptions( select ) {
			if ( ! select ) {
				return [];
			}
			return Array.prototype.filter.call( select.options, function ( o ) {
				return o.selected;
			} ).map( function ( o ) {
				return { value: o.value, label: o.text };
			} );
		}

		// Fill a weekday in one go.
		var applyBtn = document.getElementById( 'dsb-bulk-apply' );
		if ( applyBtn ) {
			applyBtn.addEventListener( 'click', function () {
				var dow = document.getElementById( 'dsb-bulk-dow' ).value;
				var mode = document.getElementById( 'dsb-bulk-mode' ).value;
				var closed = document.getElementById( 'dsb-bulk-closed' ).checked;

				var picks = {};
				Array.prototype.forEach.call( form.querySelectorAll( '.dsb-bulk__select' ), function ( select ) {
					picks[ select.getAttribute( 'data-period' ) ] = selectedOptions( select );
				} );

				Array.prototype.forEach.call( form.querySelectorAll( '.dsb-cell[data-dow="' + dow + '"]' ), function ( cell ) {
					Array.prototype.forEach.call( cell.querySelectorAll( '.dsb-slot' ), function ( slot ) {
						var list = picks[ slot.getAttribute( 'data-period' ) ] || [];
						var checkbox = slot.querySelector( '.dsb-slot__closed input' );

						if ( checkbox ) {
							checkbox.checked = closed;
						}

						if ( 'clear' === mode ) {
							clearStaff( slot );
						} else if ( list.length ) {
							if ( 'replace' === mode ) {
								clearStaff( slot );
							}
							list.forEach( function ( item ) {
								addStaff( slot, item.value, item.label );
							} );
						}

						syncSlotState( slot );
					} );
				} );

				dirty = true;
			} );
		}

		// Confirmations for the destructive buttons.
		var copyBtn = document.getElementById( 'dsb-copy-prev' );
		if ( copyBtn && i18n.confirmCopy ) {
			copyBtn.addEventListener( 'click', function ( e ) {
				if ( ! window.confirm( i18n.confirmCopy ) ) {
					e.preventDefault();
				}
			} );
		}

		var clearBtn = document.getElementById( 'dsb-clear' );
		if ( clearBtn && i18n.confirmClear ) {
			clearBtn.addEventListener( 'click', function ( e ) {
				if ( ! window.confirm( i18n.confirmClear ) ) {
					e.preventDefault();
				}
			} );
		}

		// Warn before leaving with unsaved changes.
		var dirty = false;
		form.addEventListener( 'change', function () {
			dirty = true;
		} );
		form.addEventListener( 'submit', function () {
			dirty = false;
		} );
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );
	} );
}() );
