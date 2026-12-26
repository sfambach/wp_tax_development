( function ( wp ) {
	'use strict';

	const { registerPlugin } = wp.plugins;
	const { PluginSidebar } = wp.editor;
	const { createElement: el, useEffect, useState } = wp.element;
	const { Button, PanelBody, Notice, Spinner } = wp.components;
	const { useSelect, dispatch } = wp.data;
	const { __ } = wp.i18n;

	function Sidebar() {
		const post = useSelect( ( select ) => select( 'core/editor' ).getCurrentPostId(), [] );
		const [ state, setState ] = useState( { loading: true, sections: [], error: '' } );

		useEffect( () => {
			if ( ! post ) {
				return;
			}
			wp.apiFetch( { path: '/taxmod-development/v1/post/' + post + '/sections' } )
				.then( ( answer ) => setState( { loading: false, sections: answer.sections || [], error: '' } ) )
				.catch( ( e ) => setState( { loading: false, sections: [], error: e.message || String( e ) } ) );
		}, [ post ] );

		const insert = ( section ) => dispatch( 'core/block-editor' ).insertBlocks( wp.blocks.parse( section.markup ) );

		let body;
		if ( state.loading ) {
			body = el( Spinner );
		} else if ( state.error ) {
			body = el( Notice, { status: 'error', isDismissible: false }, state.error );
		} else if ( state.sections.length === 0 ) {
			body = el( 'p', null, __( 'This post belongs to no development project.', 'taxmod-development' ) );
		} else {
			body = state.sections.map( ( section ) => el( Button, {
				key: section.key,
				variant: 'secondary',
				className: 'taxmod-dev-insert',
				onClick: () => insert( section ),
				label: __( 'Insert at the cursor', 'taxmod-development' ),
				showTooltip: true,
			}, section.heading ) );
		}

		return el( PluginSidebar, { name: 'taxmod-development', title: __( 'Insert from development', 'taxmod-development' ), icon: 'portfolio' },
			el( PanelBody, null, body ) );
	}

	registerPlugin( 'taxmod-development', { render: Sidebar } );
} )( window.wp );
