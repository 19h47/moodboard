/**
 * The store of the app: what shows, the channels of the curator, the lists of blocks loaded, the blocks by key, and
 * the actions that change them through the REST API. The bricks read it with select() and change it through its
 * actions only.
 */

import { __, _n, icons, sprintf, storageKey } from 'moodboard-app/app';
import { Store } from 'moodboard-app/state';
import * as api from 'moodboard-app/api';

/** @import { Block, Channel, Note } from 'moodboard-app/api' */

/**
 * A list of blocks, by key: the index, a channel or a search.
 *
 * @typedef {Object} List
 * @property {boolean}  loaded Whether it has loaded.
 * @property {string}   error  Why it could not load, empty otherwise.
 * @property {string[]} keys   The keys of its blocks: of a channel, in its order; else the latest first.
 */

/**
 * @typedef {Object} State
 * @property {string}                                                          view        The view shown: index, channel, media or text; empty until the router reads the URL.
 * @property {number}                                                          id          The channel, the media or the text of its page, 0 for none.
 * @property {number}                                                          from        The channel a block was opened from, 0 for none.
 * @property {string}                                                          tab         What the index shows: all, channels or blocks.
 * @property {string}                                                          query       The search of the index or of the channel shown.
 * @property {string}                                                          moved       How the view was reached: forward, back, or empty at first.
 * @property {{loaded: boolean, error: string, items: Channel[]}}              channels    The channels of the curator.
 * @property {Object<string, List>}                                            lists       The lists of blocks loaded, by key.
 * @property {Object<string, Block>}                                           blocks      The blocks loaded, by key.
 * @property {boolean}                                                         adding      Whether blocks are being added.
 * @property {string}                                                          shared      What another app shared to add, until the dialog that adds shows it.
 * @property {Object<string, {loaded: boolean, error: string, items: Note[]}>} notes       The notes loaded, by the key of their block.
 * @property {Object<string, List>}                                            similar     The blocks like a block, the most alike first, by the key of the block.
 * @property {boolean}                                                         selecting   Whether the cards of the blocks are selected rather than opened.
 * @property {string[]}                                                        selection   The keys of the blocks selected.
 * @property {boolean}                                                         arranging   Whether the blocks of the channel shown are put in order rather than opened.
 * @property {number}                                                          density     The size of the cards, a step of the scale from the usual one, -1, 0 or 1, or two a row, 2.
 * @property {'light'|'dark'}                                                  theme       The theme shown.
 * @property {boolean}                                                         themeChosen Whether the theme was chosen over the system one.
 * @property {string}                                                          notice      What the app says last, such as an error.
 * @property {string[]}                                                        undo        The keys of the blocks deleted that Undo brings back, until they are deleted on the server.
 * @property {Block[]}                                                         uploads     The files being added, as blocks of their own until the server has them, the latest first.
 */

/** @type {List} */
const EMPTY_LIST = { loaded: false, error: '', keys: [] };
// The path of an image file core downloads from its URL, by its extension.
const IMAGE_FILE = /\.(jpe?g|png|gif|webp|avif)$/i;
// The sizes of the cards, as steps of the scale from the usual one, the last two cards a row.
const DENSITIES = [ -1, 0, 1, 2 ];
// How long blocks deleted wait for Undo before they are deleted on the server.
const UNDO_MS = 8000;
// The types of the files a browser shows as images, which a card shows as they upload.
const IMAGE_TYPE = /^image\/(jpeg|png|gif|webp|avif)$/;

// The files uploaded since the page loaded, which number the keys of their blocks.
let uploadCount = 0;

/**
 * The block of a file being added, until the server has it: its image, the file itself, for a file the browser shows
 * as one, else the kind of the file. Its ID, 0, says it uploads; its key is its own, `upload-1`.
 *
 * @param {File}   file      The file.
 * @param {number} channelId The channel it goes into, 0 for the index.
 * @return {Block} Its block.
 */
function uploadOf( file, channelId ) {
	const url = URL.createObjectURL( file );

	uploadCount++;

	return {
		key: `upload-${ uploadCount }`,
		kind: 'media',
		id: 0,
		date: new Date().toISOString(),
		title: file.name,
		label: '',
		description: '',
		text: '',
		alt: '',
		source: '',
		by: '',
		channels: channelId ? [ channelId ] : [],
		url,
		mime: file.type,
		// Its size is the one of its card, which a file shown as it is has no other.
		image: IMAGE_TYPE.test( file.type )
			? { url, srcset: '', width: 0, height: 0 }
			: null,
		colors: [],
		embed: '',
	};
}

const $root = document.documentElement;
/** @type {HTMLMetaElement} */
const $themeColor = document.querySelector( 'meta[name="theme-color"]' );
/** @type {HTMLLinkElement} */
const $favicon = document.querySelector( 'link[rel="icon"]' );
const darkQuery = matchMedia( '(prefers-color-scheme: dark)' );

/**
 * What the device keeps, checked: anything else falls back. The theme chosen is the one the theme script read from it
 * before the first paint, on <html data-theme>.
 *
 * @return {Pick<State, 'density'|'theme'|'themeChosen'>} What it keeps.
 */
function load() {
	let saved = null;

	try {
		saved = JSON.parse( localStorage.getItem( storageKey ) );
	} catch {}

	const theme = /** @type {State['theme']|undefined} */ (
		$root.dataset.theme
	);

	return {
		density: DENSITIES.includes( saved?.density ) ? saved.density : 0,
		// The theme shown, and whether it was chosen over the system one.
		theme: theme ?? ( darkQuery.matches ? 'dark' : 'light' ),
		themeChosen: undefined !== theme,
	};
}

/**
 * Keeps on the device what it keeps: the size of the cards, and the theme chosen.
 *
 * @param {State} state The state.
 */
function save( { density, theme, themeChosen } ) {
	try {
		localStorage.setItem(
			storageKey,
			JSON.stringify( { density, theme, themeChosen } )
		);
	} catch {}
}

/**
 * What was loaded before when nothing of it changed, else what loads: a card changes only if its block or its channel
 * does, its image not decoded again and the focus left on it.
 *
 * @template {Block|Channel} T
 * @param {T|undefined} previous What was loaded before, none at first.
 * @param {T}           next     What loads.
 * @return {T} The one kept.
 */
function same( previous, next ) {
	return JSON.stringify( previous ) === JSON.stringify( next )
		? previous
		: next;
}

/**
 * A block loaded, kept as it was when nothing of it changed. A list gives a link without its player: it keeps the one
 * its page loaded, while its URL is the same.
 *
 * @param {Block|undefined} previous The block loaded before, none at first.
 * @param {Block}           next     The block that loads.
 * @return {Block} The one kept.
 */
function sameBlock( previous, next ) {
	const hasPlayer =
		null === next.embed &&
		'string' === typeof previous?.embed &&
		previous.url === next.url;
	const block = hasPlayer ? { ...next, embed: previous.embed } : next;

	return same( previous, block );
}

/**
 * The views of the page of a block, by its kind.
 *
 * @type {string[]}
 */
export const BLOCK_VIEWS = [ 'media', 'text', 'link' ];

/**
 * The views of a grid of cards, which a search searches: the index and a channel.
 *
 * @type {string[]}
 */
export const GRID_VIEWS = [ 'index', 'channel' ];

/**
 * The block of the page shown, none on another view or until it has loaded.
 *
 * @param {State} state The state.
 * @return {Block|null} The block.
 */
export function shownBlock( { view, id, blocks } ) {
	return BLOCK_VIEWS.includes( view )
		? blocks[ `${ view }-${ id }` ] ?? null
		: null;
}

/**
 * The key of the list of blocks of what shows: the index, a channel or a search; on the page of a block, the list it
 * was opened from, where its neighbours are.
 *
 * @param {State} state The state.
 * @return {string} The key.
 */
export function shownListKey( state ) {
	return BLOCK_VIEWS.includes( state.view )
		? listKey( { view: 'channel', id: state.from, query: '' } )
		: listKey( state );
}

/**
 * The key of the list of blocks of what shows: a channel, or the index, as a channel 0, where a block opened from the
 * index finds its neighbours; or a search in one of them, `search-12-…`, the index being 0.
 *
 * @param {{view: string, id: number, query: string}} route What shows.
 * @return {string} The key.
 */
export function listKey( { view, id, query } ) {
	const channelId = 'channel' === view ? id : 0;

	if ( query ) {
		return `search-${ channelId }-${ query }`;
	}

	return channelId ? `channel-${ channelId }` : 'index';
}

/**
 * Where blocks added go, as files dropped or pasted: into the channel shown, the one a block shown was opened from, or
 * the index, 0.
 *
 * @param {{view: string, id: number, from: number}} route What shows.
 * @return {number} The channel, 0 for the index.
 */
export function targetOf( { view, id, from } ) {
	if ( 'channel' === view ) {
		return id;
	}

	return 'index' === view ? 0 : from;
}

/**
 * The channel blocks added go into, as targetOf() says; none for the index.
 *
 * @param {State} state The state.
 * @return {Channel|undefined} The channel.
 */
export function targetChannel( state ) {
	const target = targetOf( state );

	return state.channels.items.find( ( item ) => item.id === target );
}

/** @augments {Store<State>} */
class MoodboardStore extends Store {
	/**
	 * A controller per request in flight, by what it loads, aborted by the next one.
	 *
	 * @type {Map<string, AbortController>}
	 */
	#controllers = new Map();

	/**
	 * The channels of blocks being changed, one change after the other: each starts from the channels the one before
	 * left, as boxes ticked quickly would otherwise each send the channels of before, the last one undoing the others.
	 *
	 * @type {Promise<unknown>}
	 */
	#connecting = Promise.resolve();

	/**
	 * The orders of the channels being kept, one after the other: the last one sent is the one kept.
	 *
	 * @type {Promise<unknown>}
	 */
	#ordering = Promise.resolve();

	/**
	 * The load of what changes touch, in flight, and the one that follows it for the changes made meanwhile.
	 *
	 * @type {Promise<void>|null}
	 */
	#refreshing = null;

	/** @type {Promise<void>|null} */
	#nextRefresh = null;

	/**
	 * The keys of the blocks deleted, until they are deleted on the server: the lists that load leave them out.
	 *
	 * @type {Set<string>}
	 */
	#hidden = new Set();

	/**
	 * The moment blocks deleted wait for Undo.
	 *
	 * @type {number}
	 */
	#deleting = 0;

	constructor() {
		super( {
			view: '',
			id: 0,
			from: 0,
			tab: 'all',
			query: '',
			moved: '',
			channels: { loaded: false, error: '', items: [] },
			lists: {},
			blocks: {},
			adding: false,
			shared: '',
			notes: {},
			similar: {},
			selecting: false,
			selection: [],
			arranging: false,
			...load(),
			notice: '',
			undo: [],
			uploads: [],
		} );

		// The system theme, until one is chosen.
		darkQuery.addEventListener( 'change', ( { matches } ) => {
			this.set( ( state ) =>
				state.themeChosen
					? state
					: { ...state, theme: matches ? 'dark' : 'light' }
			);
		} );

		// A page hidden deletes the blocks deleted at once, its requests going on after it: a phone may discard it unseen,
		// without pagehide. Back to the app, what was added meanwhile shows, such as a block shared from a phone: the lists
		// loaded wait otherwise.
		document.addEventListener( 'visibilitychange', () => {
			const { view, arranging } = this.get();

			if ( 'hidden' === document.visibilityState ) {
				this.#commitDelete( true );
			}

			// Blocks being put in order keep the order given, until it is kept.
			if (
				'visible' === document.visibilityState &&
				view &&
				! arranging
			) {
				this.#refresh();
			}
		} );

		this.subscribe( ( state, previous ) => {
			if (
				[ 'density', 'theme', 'themeChosen' ].some(
					( key ) => state[ key ] !== previous[ key ]
				)
			) {
				save( state );
			}
		} );
	}

	/**
	 * A signal for `key`, the request before it for the same key aborted.
	 *
	 * @param {string} key What it loads.
	 * @return {AbortSignal} The signal.
	 */
	#signal( key ) {
		this.#controllers.get( key )?.abort();

		const controller = new AbortController();

		this.#controllers.set( key, controller );

		return controller.signal;
	}

	/**
	 * Shows what a URL says, as the router reads it, and loads what it needs.
	 *
	 * @param {{view: string, id: number, from: number, tab: string, query: string}} route        What shows.
	 * @param {string}                                                               [navigation] How it was reached, as the Navigation API says.
	 */
	show( route, navigation = '' ) {
		// A selection, or an order being given, is of the cards of a view: another view ends it.
		this.set( ( state ) => ( {
			...state,
			...route,
			moved: 'traverse' === navigation ? 'back' : 'forward',
			selecting: false,
			selection: [],
			arranging: false,
		} ) );

		if ( ! this.get().channels.loaded ) {
			this.#loadChannels();
		} else {
			this.#loadView();
		}
	}

	/** Loads the channels of the curator, then the blocks of the view. */
	async #loadChannels() {
		if ( await this.#fetchChannels() ) {
			this.#loadView();
		}
	}

	/**
	 * Loads the channels of the curator, their counts and their covers.
	 *
	 * @return {Promise<boolean>} Whether they loaded.
	 */
	async #fetchChannels() {
		try {
			const items = await api.fetchChannels( this.#signal( 'channels' ) );

			this.set( ( state ) => ( {
				...state,
				channels: {
					loaded: true,
					error: '',
					items: items.map( ( item ) =>
						same(
							state.channels.items.find(
								( channel ) => channel.id === item.id
							),
							item
						)
					),
				},
			} ) );

			return true;
		} catch ( error ) {
			if ( 'AbortError' !== error?.name ) {
				this.set( ( state ) => ( {
					...state,
					channels: {
						...state.channels,
						loaded: true,
						error: api.errorMessage(
							error,
							__( 'The channels could not load.', 'moodboard' )
						),
					},
				} ) );
			}

			return false;
		}
	}

	/**
	 * Loads what the view shows: its block, and its list of blocks, unless loaded. A change loads the lists it touches
	 * again, refresh(): one loaded is as it is on the server.
	 */
	#loadView() {
		const { view, id, lists } = this.get();
		const key = shownListKey( this.get() );

		if ( BLOCK_VIEWS.includes( view ) ) {
			this.#loadBlock( /** @type {Block['kind']} */ ( view ), id );
		}

		if ( ! lists[ key ]?.loaded || lists[ key ].error ) {
			this.loadList( key );
		}
	}

	/**
	 * Loads a list of blocks again: the blocks of a channel, of the index, or those a search finds in it.
	 *
	 * @param {string} key The key of the list, as listKey() gives it.
	 */
	async loadList( key ) {
		const { query } = this.get();
		const channelId = Number(
			key
				.match( /^(?:channel-(\d+)$|search-(\d+)-)/ )
				?.slice( 1 )
				.find( Boolean ) ?? 0
		);
		const search = key.startsWith( 'search-' ) ? query : '';

		try {
			const { blocks, corrected } = await api.fetchBlocks(
				channelId,
				search,
				// One search at a time: the next one typed stops the one before, whose results would come after it.
				this.#signal( key.startsWith( 'search-' ) ? 'search' : key )
			);

			this.set( ( state ) => {
				const channel = state.channels.items.find(
					( item ) => item.id === channelId
				);
				const ordered = channel
					? api.inOrder( blocks, channel.order )
					: blocks;

				return {
					...state,
					blocks: {
						...state.blocks,
						...Object.fromEntries(
							blocks.map( ( block ) => [
								block.key,
								sameBlock( state.blocks[ block.key ], block ),
							] )
						),
					},
					lists: {
						...state.lists,
						[ key ]: {
							loaded: true,
							error: '',
							keys: ordered
								.map( ( block ) => block.key )
								.filter(
									( item ) => ! this.#hidden.has( item )
								),
						},
					},
				};
			} );

			if ( corrected ) {
				this.notify(
					sprintf(
						/* translators: %s: the search, a word typed wrong taken for the closest word of the blocks. */
						__( 'Results for “%s”.', 'moodboard' ),
						corrected
					)
				);
			}
		} catch ( error ) {
			if ( 'AbortError' !== error?.name ) {
				this.#setList( key, {
					loaded: true,
					error: api.errorMessage(
						error,
						__( 'The blocks could not load.', 'moodboard' )
					),
				} );
			}
		}
	}

	/**
	 * Changes a list.
	 *
	 * @param {string}        key   Its key.
	 * @param {Partial<List>} patch What changes.
	 */
	#setList( key, patch ) {
		this.set( ( state ) => ( {
			...state,
			lists: {
				...state.lists,
				[ key ]: { ...( state.lists[ key ] ?? EMPTY_LIST ), ...patch },
			},
		} ) );
	}

	/**
	 * Loads a block shown, unless a list has.
	 *
	 * @param {Block['kind']} kind Its kind.
	 * @param {number}        id   Its ID.
	 */
	async #loadBlock( kind, id ) {
		const block = this.get().blocks[ `${ kind }-${ id }` ];

		// A list gives a link without its player, which its page loads.
		if ( block && ( 'link' !== kind || null !== block.embed ) ) {
			return;
		}

		try {
			this.#setBlock(
				await api.fetchBlock( kind, id, this.#signal( 'block' ) )
			);
		} catch ( error ) {
			if ( 'AbortError' !== error?.name ) {
				this.notify(
					api.errorMessage(
						error,
						__( 'The block could not load.', 'moodboard' )
					)
				);
			}
		}
	}

	/**
	 * Keeps a block loaded or changed.
	 *
	 * @param {Block} block The block.
	 */
	#setBlock( block ) {
		this.set( ( state ) => ( {
			...state,
			blocks: {
				...state.blocks,
				[ block.key ]: sameBlock( state.blocks[ block.key ], block ),
			},
		} ) );
	}

	/**
	 * Searches the index or the channel shown: its blocks, and its channels or sub-channels whose name has the search. The lists of the other searches go, one
	 * for each word typed.
	 *
	 * @param {string} query The search.
	 */
	setQuery( query ) {
		this.set( ( state ) => {
			const searched = listKey( { ...state, query } );

			return {
				...state,
				query,
				// The blocks found are put in order no more: the order is the one of every block of the channel.
				arranging: query ? false : state.arranging,
				lists: Object.fromEntries(
					Object.entries( state.lists ).filter(
						( [ key ] ) =>
							! key.startsWith( 'search-' ) || key === searched
					)
				),
			};
		} );
		this.loadList( listKey( this.get() ) );
	}

	/**
	 * Says something, as a notice that assistive technologies read.
	 *
	 * @param {string} notice What to say.
	 */
	notify( notice ) {
		// Another notice ends the moment of Undo, which would show beside it.
		if ( notice ) {
			this.#commitDelete();
		}

		this.set( ( state ) => ( { ...state, notice } ) );
	}

	/**
	 * Says what went wrong: what the API says of it, as text, or else `fallback`, such as without network.
	 *
	 * @param {unknown} error    The error.
	 * @param {string}  fallback What went wrong, without a message.
	 */
	notifyError( error, fallback ) {
		this.notify( api.errorMessage( error, fallback ) );
	}

	/**
	 * Loads again what a change touches, once for the changes made meanwhile: a load in flight started before the last
	 * change, so one more follows it, which every change made meanwhile shares, as boxes of Connect ticked quickly.
	 *
	 * @return {Promise<void>} Once what the change touches has loaded.
	 */
	#refresh() {
		if ( ! this.#refreshing ) {
			this.#refreshing = this.#reload().finally( () => {
				this.#refreshing = null;
			} );

			return this.#refreshing;
		}

		this.#nextRefresh ??= this.#refreshing.then( () => {
			this.#nextRefresh = null;

			return this.#refresh();
		} );

		return this.#nextRefresh;
	}

	/**
	 * Loads again the channels, whose counts and covers change, and the lists the view shows, which show what they hold
	 * until they have loaded again, a card changing only if its block does; the other lists go, to load again as they
	 * show.
	 */
	async #reload() {
		const shown = shownListKey( this.get() );

		this.set( ( state ) => ( {
			...state,
			lists: state.lists[ shown ]
				? { [ shown ]: state.lists[ shown ] }
				: {},
		} ) );
		await Promise.all( [ this.#fetchChannels(), this.loadList( shown ) ] );
	}

	/**
	 * Puts blocks added first in the lists loaded they belong to, as the latest: the index, and the channel they went
	 * into, whose order they are not in yet. The other searches go, which may not find them; the one shown stays, to load
	 * again.
	 *
	 * @param {number}  channelId The channel, 0 for the index.
	 * @param {Block[]} blocks    The blocks added, the latest last.
	 */
	#prepend( channelId, blocks ) {
		const keys = blocks.map( ( block ) => block.key ).reverse();
		const into = [ 'index', `channel-${ channelId }` ];

		const shown = shownListKey( this.get() );

		this.set( ( state ) => ( {
			...state,
			lists: Object.fromEntries(
				Object.entries( state.lists )
					.filter(
						( [ key ] ) =>
							! key.startsWith( 'search-' ) || key === shown
					)
					.map( ( [ key, list ] ) => [
						key,
						into.includes( key )
							? { ...list, keys: [ ...keys, ...list.keys ] }
							: list,
					] )
			),
		} ) );
	}

	/**
	 * Adds blocks, to a channel or the index: the files dropped, pasted or picked, the image of a URL, or a text. A file
	 * shows at once, as it uploads, first in the grid, and gives way to its block once the server has it.
	 *
	 * @param {number}                        channelId The channel, 0 for the index.
	 * @param {{files: File[], text: string}} added     What is added.
	 * @return {Promise<boolean>} Whether everything was added.
	 */
	async add( channelId, { files, text } ) {
		const content = text.trim();
		const isUrl = /^https?:\/\/\S+$/.test( content );
		// The URL of an image file, which core downloads; any other is a link, a page or a video.
		const isImage = isUrl && IMAGE_FILE.test( new URL( content ).pathname );
		const uploads = files.map( ( file ) => uploadOf( file, channelId ) );
		/** @type {Array<{send: () => Promise<Block>, upload?: Block}>} */
		const requests = files.map( ( file, index ) => ( {
			send: () => api.uploadFile( file, channelId ),
			upload: uploads[ index ],
		} ) );

		if ( isImage ) {
			requests.push( {
				send: () => api.importUrl( content, channelId ),
			} );
		} else if ( isUrl ) {
			requests.push( {
				send: () => api.createLink( content, channelId ),
			} );
		} else if ( content ) {
			requests.push( {
				send: () => api.createText( content, channelId ),
			} );
		}

		const errors = [];

		// Said at once, as a file dropped or pasted takes a moment to upload, which ends the moment of Undo.
		this.#commitDelete();
		this.set( ( state ) => ( {
			...state,
			adding: true,
			// The last file first, as its block will be once added.
			uploads: [ ...uploads.toReversed(), ...state.uploads ],
			notice: sprintf(
				/* translators: %d: number of blocks being added. */
				_n(
					'Adding %d block…',
					'Adding %d blocks…',
					requests.length,
					'moodboard'
				),
				requests.length
			),
		} ) );

		// One after the other: a server takes one upload at a time better than many. The grid takes each block added as it
		// is, first, without loading again, in place of its file.
		for ( const { send, upload } of requests ) {
			try {
				const block = await send();

				this.#setBlock( block );
				this.#prepend( channelId, [ block ] );
			} catch ( error ) {
				errors.push(
					api.errorMessage(
						error,
						__( 'A block could not be added.', 'moodboard' )
					)
				);
			} finally {
				if ( upload ) {
					URL.revokeObjectURL( upload.url );
					this.set( ( state ) => ( {
						...state,
						uploads: state.uploads.filter(
							( item ) => item !== upload
						),
					} ) );
				}
			}
		}

		this.set( ( state ) => ( { ...state, adding: false } ) );
		this.notify(
			errors.join( ' ' ) ||
				sprintf(
					/* translators: %d: number of blocks added. */
					_n(
						'%d block added.',
						'%d blocks added.',
						requests.length,
						'moodboard'
					),
					requests.length
				)
		);
		// The channels only change, their counts, and a search shown, which may find them.
		const shown = shownListKey( this.get() );

		await Promise.all( [
			this.#fetchChannels(),
			shown.startsWith( 'search-' ) && this.loadList( shown ),
		] );

		return ! errors.length;
	}

	/**
	 * Adds a channel, under another or none.
	 *
	 * @param {{name: string, description: string, parent: number}} fields Its fields.
	 * @return {Promise<Channel>} The channel.
	 */
	async createChannel( fields ) {
		const channel = await api.createChannel( fields );

		// A channel added is empty: the lists of blocks stay as they are.
		await this.#fetchChannels();

		return channel;
	}

	/**
	 * Changes a channel: its name, its description or its parent, which the lists of blocks leave out, a channel listing
	 * its own blocks, not those of its sub-channels.
	 *
	 * @param {number}                                                       id     The channel.
	 * @param {Partial<{name: string, description: string, parent: number}>} fields What changes.
	 */
	async updateChannel( id, fields ) {
		await api.updateChannel( id, fields );
		await this.#fetchChannels();
	}

	/**
	 * Deletes a channel.
	 *
	 * @param {number} id The channel.
	 */
	async deleteChannel( id ) {
		await api.deleteChannel( id );
		await this.#refresh();
	}

	/**
	 * Changes the fields of a block, as the API names them.
	 *
	 * @param {Block}                   block  The block.
	 * @param {Object<string, unknown>} fields What changes.
	 */
	async updateBlock( block, fields ) {
		this.#setBlock( await api.updateBlock( block, fields ) );
	}

	/**
	 * Puts a block in a channel, or takes it out.
	 *
	 * @param {Block}   block       The block.
	 * @param {number}  channelId   The channel.
	 * @param {boolean} isConnected Whether it goes in.
	 */
	async connect( block, channelId, isConnected ) {
		const connected = this.#connecting.then( async () => {
			const { channels } = this.get().blocks[ block.key ] ?? block;
			const channelIds = isConnected
				? [ ...new Set( [ ...channels, channelId ] ) ]
				: channels.filter( ( id ) => id !== channelId );

			this.#setBlock( await api.setChannels( block, channelIds ) );
		} );

		// A change that fails leaves the next to start from what is saved.
		this.#connecting = connected.catch( () => {} );
		await connected;
		// Out of the line of the changes: the next one waits for this one, not for what it loads.
		await this.#refresh();
	}

	/**
	 * Deletes blocks, once a moment has gone by without Undo, or the page is left: they leave the lists at once, the
	 * selection ends, and undoDelete() brings them back. Blocks deleted before go first.
	 *
	 * @param {Block[]} blocks The blocks.
	 */
	deleteBlocks( blocks ) {
		const keys = blocks.map( ( block ) => block.key );

		this.#commitDelete();
		keys.forEach( ( key ) => this.#hidden.add( key ) );
		this.set( ( state ) => ( {
			...state,
			selecting: false,
			selection: [],
			lists: Object.fromEntries(
				Object.entries( state.lists ).map( ( [ key, list ] ) => [
					key,
					{
						...list,
						keys: list.keys.filter(
							( item ) => ! this.#hidden.has( item )
						),
					},
				] )
			),
			undo: keys,
			notice:
				1 === keys.length
					? __( 'Block deleted.', 'moodboard' )
					: __( 'Blocks deleted.', 'moodboard' ),
		} ) );
		this.#deleting = setTimeout( () => this.#commitDelete(), UNDO_MS );
	}

	/** Deletes the blocks selected, as deleteBlocks() does. */
	deleteSelection() {
		this.deleteBlocks( this.#selected() );
	}

	/**
	 * Holds the blocks deleted while what brings them back has the focus, or gives them their moment again.
	 *
	 * @param {boolean} isHeld Whether they wait.
	 */
	holdDelete( isHeld ) {
		clearTimeout( this.#deleting );

		if ( ! isHeld && this.get().undo.length ) {
			this.#deleting = setTimeout( () => this.#commitDelete(), UNDO_MS );
		}
	}

	/** Brings the blocks deleted back, as they are still on the server: the lists load them again. */
	undoDelete() {
		const { undo } = this.get();

		if ( ! undo.length ) {
			return;
		}

		clearTimeout( this.#deleting );
		undo.forEach( ( key ) => this.#hidden.delete( key ) );
		this.set( ( state ) => ( {
			...state,
			undo: [],
			notice: __( 'Deletion undone.', 'moodboard' ),
		} ) );
		this.#refresh();
	}

	/**
	 * Deletes the blocks deleted on the server, together; Undo no longer brings them back. One that fails says so and
	 * comes back in its lists.
	 *
	 * @param {boolean} [keepalive] Whether the requests go on once the page is left.
	 */
	async #commitDelete( keepalive = false ) {
		const { undo, blocks } = this.get();

		clearTimeout( this.#deleting );

		if ( ! undo.length ) {
			return;
		}

		this.set( ( state ) => ( { ...state, undo: [] } ) );

		const results = await Promise.allSettled(
			undo
				.map( ( key ) => blocks[ key ] )
				.filter( Boolean )
				.map( async ( block ) => {
					await api.deleteBlock( block, keepalive );
					this.#forget( block );
				} )
		);
		const failed = results.find(
			( result ) => 'rejected' === result.status
		);

		undo.forEach( ( key ) => this.#hidden.delete( key ) );

		if ( failed ) {
			this.notifyError(
				failed.reason,
				__( 'The block could not be deleted.', 'moodboard' )
			);
		}

		await this.#refresh();
	}

	/**
	 * Forgets a block deleted.
	 *
	 * @param {Block} block The block.
	 */
	#forget( block ) {
		this.set( ( state ) => {
			const blocks = { ...state.blocks };

			delete blocks[ block.key ];

			return { ...state, blocks };
		} );
	}

	/**
	 * Sets the size of the cards, kept on the device.
	 *
	 * @param {number} density A step of the scale from the usual size, -1, 0 or 1, or two cards a row, 2.
	 */
	setDensity( density ) {
		if ( ! DENSITIES.includes( density ) ) {
			return;
		}

		this.set( ( state ) => ( { ...state, density } ) );
	}

	/** Switches between the light and dark themes, chosen over the system one from then on. */
	toggleTheme() {
		this.set( ( state ) => ( {
			...state,
			theme: 'dark' === state.theme ? 'light' : 'dark',
			themeChosen: true,
		} ) );
	}

	/**
	 * Gives what another app shared to the dialog that adds it, or takes it back once shown.
	 *
	 * @param {string} shared A URL or a text, empty once shown.
	 */
	setShared( shared ) {
		this.set( ( state ) => ( { ...state, shared } ) );
	}

	/**
	 * Starts selecting the cards of the blocks, or ends it, the selection with it; the cards are no longer put in order.
	 *
	 * @param {boolean} selecting Whether the cards are being selected.
	 */
	setSelecting( selecting ) {
		this.set( ( state ) => ( {
			...state,
			selecting,
			selection: [],
			arranging: false,
		} ) );
	}

	/**
	 * Starts putting the blocks of the channel shown in order, or ends it; the cards are no longer selected, and a search
	 * ends: the order is the one of every block of the channel. Undo ends too.
	 *
	 * @param {boolean} arranging Whether the blocks are being put in order.
	 */
	setArranging( arranging ) {
		if ( arranging && this.get().query ) {
			this.setQuery( '' );
		}

		// The order kept holds the blocks shown: blocks deleted are deleted first, which Undo would bring back out of it.
		if ( arranging ) {
			this.#commitDelete();
		}

		this.set( ( state ) => ( {
			...state,
			arranging,
			selecting: false,
			selection: [],
		} ) );
	}

	/**
	 * Moves a block of a channel to a place of its list, as it is dragged or moved by the keys, without keeping the order
	 * yet: saveOrder() keeps it.
	 *
	 * @param {number} channelId The channel.
	 * @param {string} key       The key of the block.
	 * @param {number} place     Its place among the blocks of the channel, from 0.
	 */
	moveBlock( channelId, key, place ) {
		const list = this.get().lists[ `channel-${ channelId }` ];

		if ( ! list?.keys.includes( key ) ) {
			return;
		}

		const keys = list.keys.filter( ( item ) => item !== key );
		const to = Math.max( 0, Math.min( place, keys.length ) );

		// A card dragged over its own place, or a key that goes nowhere, moves nothing: the grid is not drawn again.
		if ( list.keys.indexOf( key ) === to ) {
			return;
		}

		keys.splice( to, 0, key );
		this.#setList( `channel-${ channelId }`, { keys } );
	}

	/**
	 * Keeps the order of the blocks of a channel, as its list holds it, after the orders sent before it. One that fails
	 * says so, and the channel loads again, in the order kept.
	 *
	 * @param {number} channelId The channel.
	 */
	async saveOrder( channelId ) {
		const { lists, blocks } = this.get();
		const blockIds = ( lists[ `channel-${ channelId }` ]?.keys ?? [] )
			.map( ( key ) => blocks[ key ]?.id )
			.filter( Boolean );
		const saved = this.#ordering.then( async () => {
			const channel = await api.orderChannel( channelId, blockIds );

			this.set( ( state ) => ( {
				...state,
				channels: {
					...state.channels,
					items: state.channels.items.map( ( item ) =>
						item.id === channel.id ? channel : item
					),
				},
			} ) );
		} );

		this.#ordering = saved.catch( () => {} );

		try {
			await saved;
		} catch ( error ) {
			this.notify(
				api.errorMessage(
					error,
					__( 'The order could not be kept.', 'moodboard' )
				)
			);
			await this.#refresh();
		}
	}

	/** Selects every block of the grid shown: none on the tab of the channels. */
	selectAll() {
		this.set( ( state ) => {
			const isChannelsTab =
				'index' === state.view && 'channels' === state.tab;

			return {
				...state,
				selection: isChannelsTab
					? []
					: state.lists[ listKey( state ) ]?.keys ?? [],
			};
		} );
	}

	/**
	 * Selects blocks, or no longer.
	 *
	 * @param {string[]} keys       The keys of the blocks.
	 * @param {boolean}  isSelected Whether they are selected.
	 */
	setSelected( keys, isSelected ) {
		this.set( ( state ) => ( {
			...state,
			selection: isSelected
				? [ ...new Set( [ ...state.selection, ...keys ] ) ]
				: state.selection.filter( ( item ) => ! keys.includes( item ) ),
		} ) );
	}

	/**
	 * The blocks selected.
	 *
	 * @return {Block[]} The blocks.
	 */
	#selected() {
		const { selection, blocks } = this.get();

		return selection.map( ( key ) => blocks[ key ] ).filter( Boolean );
	}

	/**
	 * Changes the channels of each block selected, one after the other, then ends the selection. One that fails stops
	 * the others; the grid then shows those changed already.
	 *
	 * @param {( block: Block ) => number[]} channelsOf The channels of a block after the change.
	 * @param {string}                       done       What is said once done.
	 */
	async #changeSelection( channelsOf, done ) {
		try {
			for ( const block of this.#selected() ) {
				this.#setBlock(
					await api.setChannels( block, channelsOf( block ) )
				);
			}

			this.notify( done );
		} finally {
			this.setSelecting( false );
			await this.#refresh();
		}
	}

	/**
	 * Puts the blocks selected in channels, besides the ones they are in.
	 *
	 * @param {number[]} channelIds The channels.
	 */
	connectSelection( channelIds ) {
		return this.#changeSelection(
			( block ) => [ ...new Set( [ ...block.channels, ...channelIds ] ) ],
			__( 'Blocks connected.', 'moodboard' )
		);
	}

	/**
	 * Takes the blocks selected out of a channel.
	 *
	 * @param {number} channelId The channel.
	 */
	disconnectSelection( channelId ) {
		return this.#changeSelection(
			( block ) => block.channels.filter( ( id ) => id !== channelId ),
			__( 'Blocks removed from the channel.', 'moodboard' )
		);
	}

	/**
	 * Puts the blocks selected first or last in the channel shown, in the order they have, then keeps it.
	 *
	 * @param {'first'|'last'} where Where they go.
	 */
	async moveSelection( where ) {
		const { id, lists, selection } = this.get();
		const keys = lists[ `channel-${ id }` ]?.keys ?? [];
		const moved = keys.filter( ( key ) => selection.includes( key ) );
		const others = keys.filter( ( key ) => ! selection.includes( key ) );

		this.#setList( `channel-${ id }`, {
			keys:
				'first' === where
					? [ ...moved, ...others ]
					: [ ...others, ...moved ],
		} );
		this.setSelecting( false );
		this.notify( __( 'Blocks moved.', 'moodboard' ) );
		await this.saveOrder( id );
	}

	/**
	 * Loads the notes of a block.
	 *
	 * @param {Block} block The block.
	 */
	async loadNotes( block ) {
		try {
			const items = await api.fetchNotes(
				block,
				this.#signal( `notes-${ block.key }` )
			);

			this.#setNotes( block, { loaded: true, error: '', items } );
		} catch ( error ) {
			if ( 'AbortError' !== error?.name ) {
				this.#setNotes( block, {
					loaded: true,
					error: api.errorMessage(
						error,
						__( 'The notes could not load.', 'moodboard' )
					),
					items: this.get().notes[ block.key ]?.items ?? [],
				} );
			}
		}
	}

	/**
	 * Loads the blocks like a block, kept with the other blocks loaded. The block shown changes: the request of the one
	 * before stops.
	 *
	 * @param {Block} block The block.
	 */
	async loadSimilar( block ) {
		try {
			const found = await api.fetchSimilar(
				block,
				this.get().blocks,
				this.#signal( 'similar' )
			);

			this.set( ( state ) => ( {
				...state,
				blocks: {
					...state.blocks,
					...Object.fromEntries(
						found.map( ( similar ) => [
							similar.key,
							sameBlock( state.blocks[ similar.key ], similar ),
						] )
					),
				},
				similar: {
					...state.similar,
					[ block.key ]: {
						loaded: true,
						error: '',
						keys: found.map( ( similar ) => similar.key ),
					},
				},
			} ) );
		} catch ( error ) {
			if ( 'AbortError' !== error?.name ) {
				this.set( ( state ) => ( {
					...state,
					similar: {
						...state.similar,
						[ block.key ]: {
							loaded: true,
							error: api.errorMessage(
								error,
								__(
									'The similar blocks could not load.',
									'moodboard'
								)
							),
							keys: state.similar[ block.key ]?.keys ?? [],
						},
					},
				} ) );
			}
		}
	}

	/**
	 * Keeps the notes of a block.
	 *
	 * @param {Block}                                           block The block.
	 * @param {{loaded: boolean, error: string, items: Note[]}} notes Its notes.
	 */
	#setNotes( block, notes ) {
		this.set( ( state ) => ( {
			...state,
			notes: { ...state.notes, [ block.key ]: notes },
		} ) );
	}

	/**
	 * Writes a note on a block, then loads its notes again.
	 *
	 * @param {Block}  block   The block.
	 * @param {string} content What it says.
	 */
	async addNote( block, content ) {
		await api.addNote( block, content );
		await this.loadNotes( block );
	}

	/**
	 * Deletes a note of a block, then loads its notes again.
	 *
	 * @param {Block}  block The block.
	 * @param {number} id    The note.
	 */
	async deleteNote( block, id ) {
		await api.deleteNote( id );
		await this.loadNotes( block );
	}
}

export const store = new MoodboardStore();

// The document follows the store: CSS reads this attribute, the browser its color and its icon.
store.select(
	( state ) => state.theme,
	( theme ) => {
		$root.dataset.theme = theme;
		$themeColor.content = getComputedStyle( $root ).backgroundColor;
		$favicon.href = icons[ theme ];
	}
);
