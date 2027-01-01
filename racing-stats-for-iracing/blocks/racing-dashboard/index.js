( function ( blocks, element, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'racing-stats-for-iracing/racing-dashboard', {
		edit: function () {
			return el(
				'div',
				{ className: 'iracing-editor-placeholder' },
				el( 'div', { className: 'iracing-editor-placeholder__icon' }, __( 'Racing', 'racing-stats-for-iracing' ) ),
				el( 'div', { className: 'iracing-editor-placeholder__label' }, __( 'Racing Dashboard', 'racing-stats-for-iracing' ) ),
				el(
					'div',
					{ className: 'iracing-editor-placeholder__hint' },
					__( 'Your racing stats appear here on the front end. Configure the Garage61 token in Settings → Racing Stats.', 'racing-stats-for-iracing' )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.i18n );
