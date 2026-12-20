import { __ } from 'moodboard-app/app';
import { shownBlock, store } from 'moodboard-app/store';
import { Brick } from 'moodboard-app/brick';
import { fill } from 'moodboard-app/dom';
import { renderKeyed, showBusy } from 'moodboard-app/behaviors';
import { renderBlock } from 'moodboard-app/render';

/**
 * The blocks like the block shown, the most alike first, as small cards that open them: asked for each time a block
 * shows, as what they are like changes with every block added, those asked for before shown until they load.
 */
class MoodboardSimilarElement extends Brick {
	connect() {
		/** @type {HTMLElement} */
		const $list = this.querySelector( '[data-list="similar"]' );
		let shownKey = '';

		const render = () => {
			const state = store.get();
			const block = shownBlock( state );
			const similar = block ? state.similar[ block.key ] : undefined;
			const keys = ( similar?.keys ?? [] ).filter(
				( key ) => state.blocks[ key ] && ! state.undo.includes( key )
			);
			const none =
				similar?.loaded && ! keys.length
					? __( 'No similar block.', 'moodboard' )
					: '';

			// A card opens its block, as from the index: neither selected nor moved here.
			renderKeyed( $list, keys, ( key ) => {
				const $item = renderBlock( state.blocks[ key ], 0 );

				$item.querySelector( '[data-part="select"]' )?.remove();
				$item.querySelector( '[data-part="move"]' )?.remove();

				return $item;
			} );
			showBusy( $list, ! similar?.loaded );
			fill( this, { status: similar?.error || none } );
		};

		return [
			store.select( shownBlock, ( block ) => {
				if ( block && block.key !== shownKey ) {
					shownKey = block.key;
					store.loadSimilar( block );
				}

				render();
			} ),
			store.select( ( state ) => state.similar, render ),
			store.select( ( state ) => state.undo, render ),
		];
	}
}
customElements.define( 'moodboard-similar', MoodboardSimilarElement );
