/* Duty Schedule Board — text size switcher on the month calendar.
 * The chosen size is remembered in this browser only. */
( function () {
	'use strict';

	var KEY = 'dutysched_font_size';
	var SIZES = [ 's', 'm', 'l' ];

	function saved() {
		try {
			var v = window.localStorage.getItem( KEY );
			return SIZES.indexOf( v ) >= 0 ? v : '';
		} catch ( e ) {
			return '';
		}
	}

	function remember( size ) {
		try {
			window.localStorage.setItem( KEY, size );
		} catch ( e ) {
			/* private mode etc.: the choice just lasts for this page */
		}
	}

	function apply( cal, size ) {
		SIZES.forEach( function ( s ) {
			cal.classList.toggle( 'dsb-size-' + s, s === size );
		} );
		Array.prototype.forEach.call( cal.querySelectorAll( '.dsb-fontsize__btn' ), function ( btn ) {
			btn.setAttribute( 'aria-pressed', btn.getAttribute( 'data-dsb-size' ) === size ? 'true' : 'false' );
		} );
	}

	function init() {
		var calendars = document.querySelectorAll( '.dsb-calendar[data-dsb-font]' );
		if ( ! calendars.length ) {
			return;
		}
		var choice = saved();

		Array.prototype.forEach.call( calendars, function ( cal ) {
			if ( choice ) {
				apply( cal, choice );
			}
			cal.addEventListener( 'click', function ( e ) {
				var btn = e.target.closest ? e.target.closest( '.dsb-fontsize__btn' ) : null;
				if ( ! btn ) {
					return;
				}
				var size = btn.getAttribute( 'data-dsb-size' );
				remember( size );
				// Every calendar on the page follows, so two clinics stay in step.
				Array.prototype.forEach.call( calendars, function ( other ) {
					apply( other, size );
				} );
			} );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
