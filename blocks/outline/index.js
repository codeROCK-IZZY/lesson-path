/* Editor: a server-rendered preview. No build step: uses the wp.* globals. */
( function ( wp ) {
	const el = wp.element.createElement;
	wp.blocks.registerBlockType( 'lesson-path/outline', {
		edit() {
			return el( 'div', wp.blockEditor.useBlockProps(), el( wp.serverSideRender, { block: 'lesson-path/outline' } ) );
		},
		save: () => null,
	} );
} )( window.wp );
