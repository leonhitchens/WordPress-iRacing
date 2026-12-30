( function ( blocks, element ) {
	var el = element.createElement;

	blocks.registerBlockType( 'iracing-racing-stats/racing-dashboard', {
		edit: function () {
			return el(
				'div',
				{ className: 'iracing-editor-placeholder' },
				el( 'div', { className: 'iracing-editor-placeholder__icon' }, 'iRacing' ),
				el( 'div', { className: 'iracing-editor-placeholder__label' }, 'Racing Dashboard' ),
				el(
					'div',
					{ className: 'iracing-editor-placeholder__hint' },
					'Your racing stats appear here on the front end. Configure the Garage61 token in Settings → iRacing Stats.'
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element );
