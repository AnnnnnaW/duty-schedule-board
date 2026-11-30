/* Duty Schedule Board — admin screens */
( function () {
	'use strict';

	var i18n = window.dutyschedAdmin || {};

	function sprintf1( template, value ) {
		return String( template || '%s' ).replace( '%s', value );
	}

	function each( list, fn ) {
		Array.prototype.forEach.call( list, fn );
	}

	// Confirmation on any button with data-dsb-confirm (delete rule, delete calendar…).
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '[data-dsb-confirm]' ) : null;
		if ( btn && ! window.confirm( btn.getAttribute( 'data-dsb-confirm' ) ) ) {
			e.preventDefault();
		}
	} );

	/* ------------------------------------------------------------------
	 * Repeating-entry form
	 * ------------------------------------------------------------------ */
	document.addEventListener( 'DOMContentLoaded', function () {
		var repeat = document.getElementById( 'dsb-rule-repeat' );
		var weeks = document.getElementById( 'dsb-rule-monthweeks' );
		var weeklyHelp = document.querySelector( '.dsb-rule-weeklyhelp' );
		if ( repeat && weeks ) {
			var sync = function () {
				var monthly = 'monthly' === repeat.value;
				weeks.hidden = ! monthly;
				if ( weeklyHelp ) {
					weeklyHelp.hidden = monthly || 'weekly-1' === repeat.value;
				}
			};
			repeat.addEventListener( 'change', sync );
			sync();
		}

		var noEnd = document.getElementById( 'dsb-rule-noend' );
		var end = document.getElementById( 'dsb-rule-end' );
		if ( noEnd && end ) {
			noEnd.addEventListener( 'click', function () {
				end.value = '';
				end.focus();
			} );
		}

		var closed = document.getElementById( 'dsb-rule-closed' );
		var staffBox = document.querySelector( '.dsb-checks--staff' );
		if ( closed && staffBox ) {
			var syncClosed = function () {
				staffBox.disabled = closed.checked;
				staffBox.classList.toggle( 'is-disabled', closed.checked );
			};
			closed.addEventListener( 'change', syncClosed );
			syncClosed();
		}

		// "From this date on" vs "the whole period".
		var scope = document.querySelectorAll( 'input[name="rule_scope"]' );
		var scopeDate = document.getElementById( 'dsb-rule-from' );
		var startRow = document.getElementById( 'dsb-rule-start-wrap' );
		if ( scope.length && scopeDate ) {
			var syncScope = function () {
				var from = document.querySelector( 'input[name="rule_scope"]:checked' );
				var isFrom = from && 'from' === from.value;
				scopeDate.disabled = ! isFrom;
				if ( startRow ) {
					startRow.hidden = isFrom;
				}
			};
			each( scope, function ( r ) {
				r.addEventListener( 'change', syncScope );
			} );
			syncScope();
		}
	} );

	/* ------------------------------------------------------------------
	 * Month view: click a day, edit it in a dialog, save that day
	 * ------------------------------------------------------------------ */
	document.addEventListener( 'DOMContentLoaded', function () {
		var dialog = document.getElementById( 'dsb-day-dialog' );
		var dataEl = document.getElementById( 'dsb-month-data' );
		if ( ! dialog || ! dataEl ) {
			bindMonthTools();
			return;
		}

		var data = JSON.parse( dataEl.textContent || '{}' );
		var form = dialog.querySelector( 'form' );
		var baseTemplate = dialog.getAttribute( 'data-base-template' ) || '%s';
		var snapshot = '';
		var lastButton = null;

		function serialize() {
			var parts = [];
			each( form.elements, function ( el ) {
				if ( ! el.name || el.disabled ) {
					return;
				}
				if ( ( 'checkbox' === el.type ) && ! el.checked ) {
					return;
				}
				parts.push( el.name + '=' + el.value );
			} );
			return parts.join( '&' );
		}

		function addStaff( slot, id, label ) {
			var box = slot.querySelector( '.dsb-edit-slot__staff' );
			id = String( id );
			if ( ! box || ! id || box.querySelector( '.dsb-chip[data-id="' + id + '"]' ) ) {
				return;
			}

			var chip = document.createElement( 'span' );
			chip.className = 'dsb-chip';
			chip.setAttribute( 'data-id', id );
			if ( data.colors && data.colors[ id ] ) {
				chip.style.setProperty( '--dsb-person-color', data.colors[ id ] );
				chip.classList.add( 'has-color' );
			}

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

		function syncSlot( slot ) {
			var closed = slot.querySelector( '.dsb-edit-slot__closed input' );
			var revert = slot.querySelector( '.dsb-edit-slot__revert input' );
			var reverting = !! ( revert && revert.checked && ! revert.closest( '[hidden]' ) );

			slot.classList.toggle( 'is-closed', closed.checked );
			slot.classList.toggle( 'is-reverting', reverting );

			closed.disabled = reverting;
			slot.querySelector( '.dsb-edit-slot__note' ).disabled = reverting;
			slot.querySelector( '.dsb-edit-slot__add' ).disabled = reverting || closed.checked;
			each( slot.querySelectorAll( '.dsb-edit-slot__staff input' ), function ( input ) {
				input.disabled = reverting;
			} );
		}

		// Show the colour picker only for "this colour", and the weekday's colour next to the menu.
		function syncColor( day ) {
			var mode = form.querySelector( '.dsb-edit-color__mode' );
			var color = form.querySelector( '.dsb-edit-color__value' );
			var week = form.querySelector( '.dsb-edit-color__week' );
			if ( ! mode || ! color ) {
				return;
			}
			color.hidden = 'own' !== mode.value;
			if ( week && day ) {
				var weekColor = 'week' === mode.value ? ( day.week_color || '' ) : '';
				week.style.background = weekColor;
				week.hidden = ! weekColor;
			}
		}

		function open( button ) {
			var date = button.getAttribute( 'data-date' );
			var day = data.days[ date ];
			if ( ! day ) {
				return;
			}

			lastButton = button;
			form.querySelector( 'input[name="dutysched_date"]' ).value = date;
			dialog.querySelector( '.dsb-dialog__title' ).textContent = day.label;

			each( form.querySelectorAll( '.dsb-edit-slot' ), function ( slot ) {
				var s = day.slots[ slot.getAttribute( 'data-period' ) ] || { staff: [], closed: 0, note: '', override: false, base: '' };
				var box = slot.querySelector( '.dsb-edit-slot__staff' );
				var baseRow = slot.querySelector( '.dsb-edit-slot__base' );

				box.innerHTML = '';
				s.staff.forEach( function ( id ) {
					addStaff( slot, id, data.names[ id ] || ( '#' + id ) );
				} );

				slot.querySelector( '.dsb-edit-slot__closed input' ).checked = !! s.closed;
				slot.querySelector( '.dsb-edit-slot__note' ).value = s.note || '';
				slot.querySelector( '.dsb-edit-slot__revert input' ).checked = false;
				slot.querySelector( '.dsb-edit-slot__add' ).selectedIndex = 0;

				baseRow.hidden = ! s.override;
				slot.classList.toggle( 'is-override', !! s.override );
				slot.classList.toggle( 'is-rule', 'rule' === s.source );
				slot.querySelector( '.dsb-edit-slot__base-text' ).textContent = s.override ? sprintf1( baseTemplate, s.base ) : '';

				syncSlot( slot );
			} );

			// The cell's colour: as the weekday, none, or its own.
			var mode = form.querySelector( '.dsb-edit-color__mode' );
			var color = form.querySelector( '.dsb-edit-color__value' );
			if ( mode && color ) {
				var own = day.own_color || '';
				mode.value = 'none' === own ? 'none' : ( own ? 'own' : 'week' );
				if ( /^#[0-9a-f]{6}$/i.test( own ) ) {
					color.value = own;
				}
				syncColor( day );
			}

			snapshot = serialize();

			if ( typeof dialog.showModal === 'function' ) {
				dialog.showModal();
			} else {
				dialog.setAttribute( 'open', '' );
			}

			var first = form.querySelector( '.dsb-edit-slot__add:not([disabled])' );
			if ( first ) {
				first.focus();
			}
		}

		function close( force ) {
			if ( ! force && serialize() !== snapshot && ! window.confirm( i18n.unsaved ) ) {
				return;
			}
			if ( typeof dialog.close === 'function' ) {
				dialog.close();
			} else {
				dialog.removeAttribute( 'open' );
			}
			if ( lastButton ) {
				lastButton.focus();
			}
		}

		each( document.querySelectorAll( '.dsb-day' ), function ( button ) {
			button.addEventListener( 'click', function () {
				open( button );
			} );
		} );

		each( form.querySelectorAll( '.dsb-edit-slot' ), function ( slot ) {
			var add = slot.querySelector( '.dsb-edit-slot__add' );
			add.addEventListener( 'change', function () {
				if ( add.value ) {
					addStaff( slot, add.value, add.options[ add.selectedIndex ].text );
					add.selectedIndex = 0;
				}
			} );
			slot.addEventListener( 'change', function () {
				syncSlot( slot );
			} );
		} );

		form.addEventListener( 'click', function ( e ) {
			var remove = e.target.closest( '.dsb-chip__remove' );
			if ( remove ) {
				var chip = remove.parentNode;
				chip.parentNode.removeChild( chip );
				return;
			}
			if ( e.target.closest( '[data-dsb-close]' ) ) {
				close( false );
			}
		} );

		// Esc: ask before throwing changes away.
		dialog.addEventListener( 'cancel', function ( e ) {
			e.preventDefault();
			close( false );
		} );

		// Click on the backdrop closes too.
		dialog.addEventListener( 'click', function ( e ) {
			if ( e.target === dialog ) {
				close( false );
			}
		} );

		var colorMode = form.querySelector( '.dsb-edit-color__mode' );
		if ( colorMode ) {
			colorMode.addEventListener( 'change', function () {
				var date = form.querySelector( 'input[name="dutysched_date"]' ).value;
				syncColor( data.days[ date ] );
			} );
		}

		form.addEventListener( 'submit', function () {
			// Disabled fields are not posted; a reverting slot only needs its "revert" flag.
			snapshot = serialize();
		} );

		bindMonthTools();
	} );

	function bindMonthTools() {
		var copyBtn = document.getElementById( 'dsb-copy-prev' );
		if ( copyBtn && i18n.confirmCopy ) {
			copyBtn.addEventListener( 'click', function ( e ) {
				if ( ! window.confirm( i18n.confirmCopy ) ) {
					e.preventDefault();
				}
			} );
		}

		var clearBtn = document.getElementById( 'dsb-clear' );
		if ( clearBtn ) {
			clearBtn.addEventListener( 'click', function ( e ) {
				var message = 'reset' === clearBtn.getAttribute( 'data-mode' ) ? i18n.confirmReset : i18n.confirmClear;
				if ( message && ! window.confirm( message ) ) {
					e.preventDefault();
				}
			} );
		}
	}
}() );
