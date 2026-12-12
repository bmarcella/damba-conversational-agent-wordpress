( function ( wp ) {
	var __ = wp.i18n.__;
	var el = wp.element.createElement;
	wp.blocks.registerBlockType( 'damba-conversational-agent/chat', {
		title: __( 'Damba AI chat', 'damba-conversational-agent' ),
		description: __( 'Shows the chat of your Damba dossier where the block is placed.', 'damba-conversational-agent' ),
		icon: 'format-chat',
		category: 'widgets',
		attributes: {
			mode: { type: 'string', default: 'inline' },
			height: { type: 'string', default: '' }
		},
		edit: function () {
			return el( 'p', { style: { padding: '16px', border: '1px dashed #888' } },
				__( 'The Damba AI chat appears here on the published page.', 'damba-conversational-agent' ) );
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
