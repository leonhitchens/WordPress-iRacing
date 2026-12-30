( function () {
	'use strict';

	function loadDashboard( node ) {
		if ( ! node || node.getAttribute( 'data-iracing-loaded' ) === '1' ) {
			return;
		}
		node.setAttribute( 'data-iracing-loaded', '1' );

		var rest = ( window.iRacingStats && window.iRacingStats.restUrl ) || '';
		if ( ! rest ) {
			return;
		}

		var driverId = node.getAttribute( 'data-driver-id' ) || '';
		var url = rest + ( rest.indexOf( '?' ) === -1 ? '?' : '&' ) + 'driver_id=' + encodeURIComponent( driverId );

		fetch( url, { credentials: 'same-origin' } )
			.then( function ( res ) {
				return res.json();
			} )
			.then( function ( payload ) {
				if ( ! payload || ! payload.html ) {
					return;
				}
				var wrap = document.createElement( 'div' );
				wrap.innerHTML = payload.html;
				var next = wrap.firstElementChild;
				if ( next ) {
					node.replaceWith( next );
				}
			} )
			.catch( function () {
				node.removeAttribute( 'aria-busy' );
				var title = node.querySelector( '.iracing-loading__title' );
				if ( title ) {
					title.textContent = ( window.iRacingStats && window.iRacingStats.errorText ) || 'Racing stats could not be loaded right now.';
				}
			} );
	}

	function boot() {
		var nodes = document.querySelectorAll( '[data-iracing-load]' );
		if ( ! nodes.length ) {
			return;
		}

		if ( 'IntersectionObserver' in window ) {
			var observer = new IntersectionObserver(
				function ( entries ) {
					entries.forEach( function ( entry ) {
						if ( entry.isIntersecting ) {
							loadDashboard( entry.target );
							observer.unobserve( entry.target );
						}
					} );
				},
				{ rootMargin: '200px' }
			);
			nodes.forEach( function ( node ) {
				observer.observe( node );
			} );
		} else {
			nodes.forEach( loadDashboard );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
