/* The look's live preview, drawn by the storefront widget itself (window.AdventCalendarPreview),
 * and the copy buttons of the Advent Calendar screen. */
( function () {
	'use strict';

	var form = document.querySelector( '.syntropic-advent-look' );

	function parse( text ) {
		try {
			return JSON.parse( text || 'null' );
		} catch ( e ) {
			return null;
		}
	}

	function setPath( target, path, value ) {
		var keys = path.split( '.' );
		var node = target;
		for ( var i = 0; i < keys.length - 1; i++ ) {
			if ( typeof node[ keys[ i ] ] !== 'object' || node[ keys[ i ] ] === null ) {
				node[ keys[ i ] ] = {};
			}
			node = node[ keys[ i ] ];
		}
		node[ keys[ keys.length - 1 ] ] = value;
	}

	function getPath( source, path ) {
		return path.split( '.' ).reduce( function ( node, key ) {
			return node && typeof node === 'object' ? node[ key ] : undefined;
		}, source );
	}

	function fieldValue( field ) {
		if ( field.type === 'checkbox' ) {
			return field.checked;
		}
		if ( field.type === 'number' || field.type === 'range' ) {
			return Number( field.value );
		}
		if ( field.hasAttribute( 'data-theme-list' ) ) {
			return field.value.split( ',' ).map( function ( item ) {
				return item.trim();
			} ).filter( Boolean );
		}
		return field.value;
	}

	function showValue( field, value ) {
		if ( field.type === 'checkbox' ) {
			field.checked = !! value;
		} else if ( Array.isArray( value ) ) {
			field.value = value.join( ', ' );
		} else if ( value !== undefined ) {
			field.value = value;
		}
	}

	if ( form ) {
		var current = parse( form.getAttribute( 'data-theme' ) );
		var skins = parse( form.getAttribute( 'data-skins' ) ) || {};
		var own = [ 'texts.title', 'texts.nudge', 'button.label', 'button.position' ];
		var fields = Array.prototype.slice.call( form.querySelectorAll( '[data-theme-path]' ) );
		var previews = [];

		var base = function () {
			var chosen = form.querySelector( 'input[name="skin"]:checked' );
			var id = chosen ? chosen.value : '';
			return JSON.parse( JSON.stringify( skins[ id ] || current ) );
		};

		var theme = function () {
			var result = base();
			fields.forEach( function ( field ) {
				setPath( result, field.getAttribute( 'data-theme-path' ), fieldValue( field ) );
			} );
			return result;
		};

		var redraw = function () {
			var next = theme();
			previews.forEach( function ( preview ) {
				preview.update( next );
			} );
		};

		if ( window.AdventCalendarPreview && current ) {
			form.querySelectorAll( '[data-preview]' ).forEach( function ( element ) {
				previews.push( window.AdventCalendarPreview.mount( element, element.getAttribute( 'data-preview' ), theme() ) );
			} );
		}

		form.addEventListener( 'change', function ( event ) {
			if ( event.target && event.target.name === 'skin' && skins[ event.target.value ] ) {
				// A skin sets every look field; the merchant's own texts and button place stay.
				fields.forEach( function ( field ) {
					var path = field.getAttribute( 'data-theme-path' );
					if ( own.indexOf( path ) === -1 ) {
						showValue( field, getPath( skins[ event.target.value ], path ) );
					}
				} );
			}
			redraw();
		} );
		form.addEventListener( 'input', redraw );
	}

	document.querySelectorAll( '.syntropic-advent-copy' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var text = button.getAttribute( 'data-copy' ) || '';
			var label = button.textContent;
			var done = function () {
				button.textContent = window.wp && window.wp.i18n ? window.wp.i18n.__( 'Copied', 'spinacz-advent-calendar-daily-deals' ) : 'Copied';
				window.setTimeout( function () {
					button.textContent = label;
				}, 2000 );
			};
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( text ).then( done, function () {} );
			}
		} );
	} );
}() );
