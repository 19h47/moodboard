<?php
/**
 * The blocks similar to a block.
 *
 * @link       https://github.com/19h47/moodboard
 * @since      1.0.0
 *
 * @package    Moodboard
 * @subpackage Moodboard/includes
 */

namespace Moodboard;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Gives the blocks of a curator that are like one of their blocks, the most alike first:
 * `GET /moodboard/v1/similar/<kind>/<id>`, its kind media, text or link. Two blocks are alike by what they say, the
 * words of their title, their text or their description, who made them and the alternative text of their image, each
 * word by what it means, as their synonyms say, by their channels and by who made them, each the more as fewer blocks
 * share it, and by the colors of their images.
 *
 * @since      1.0.0
 * @package    Moodboard
 * @subpackage Moodboard/includes
 * @author     Jérémy Levron <jeremylevron@19h47.fr>
 */
class Similar {

	/**
	 * Namespace of the route.
	 *
	 * @var string
	 */
	public const string NAMESPACE = 'moodboard/v1';

	/**
	 * Post type of each kind of block, as the app names it.
	 *
	 * @var array<string,string>
	 */
	private const array KINDS = array(
		'media' => 'attachment',
		'text'  => Posts::TEXT,
		'link'  => Posts::LINK,
	);

	/**
	 * Most blocks given.
	 *
	 * @var int
	 */
	private const int MOST = 12;

	/**
	 * Least likeness of a block given: less is chance.
	 *
	 * @var float
	 */
	private const float LEAST = 0.06;

	/**
	 * Weight of the colors of two images beside what two blocks say, which are alike from 0 to 1.
	 *
	 * @var float
	 */
	private const float COLORS = 0.3;

	/**
	 * Weight of what a word is a kind of, beside the word: chocolat says marron, less than marron does.
	 *
	 * @var float
	 */
	private const float WHOLE = 0.5;

	/**
	 * Weight of who made a block, beside a word.
	 *
	 * @var float
	 */
	private const float BY = 2.0;

	/**
	 * Weight of a channel, beside a word.
	 *
	 * @var float
	 */
	private const float CHANNEL = 1.5;

	/**
	 * Words of four letters or more that say nothing of a block: those that join the others, and those that say an image
	 * is one.
	 *
	 * @var list<string>
	 */
	private const array EMPTY_WORDS = array(
		'avec',
		'dans',
		'pour',
		'sous',
		'sans',
		'entre',
		'vers',
		'leur',
		'leurs',
		'plus',
		'tres',
		'comme',
		'deux',
		'trois',
		'cette',
		'sont',
		'dont',
		'tout',
		'tous',
		'toute',
		'toutes',
		'aussi',
		'chez',
		'apres',
		'avant',
		'devant',
		'derriere',
		'autour',
		'contre',
		'depuis',
		'pendant',
		'parmi',
		'selon',
		'chaque',
		'quelques',
		'autre',
		'autres',
		'meme',
		'with',
		'from',
		'that',
		'this',
		'their',
		'into',
		'over',
		'under',
		'image',
		'images',
		'photo',
		'photographie',
		'photograph',
		'fond',
		'posted',
		'tagged',
		'reblogged',
		'tumblr',
		'https',
		'http',
	);

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	/**
	 * Register the route of the blocks similar to a block.
	 *
	 * @return void
	 */
	public function register_route(): void {
		register_rest_route(
			self::NAMESPACE,
			'/similar/(?P<kind>media|text|link)/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'find' ),
				'permission_callback' => array( $this, 'can_read' ),
				'args'                => array(
					'kind' => array(
						'type' => 'string',
						'enum' => array_keys( self::KINDS ),
					),
					'id'   => array( 'type' => 'integer' ),
				),
			)
		);
	}

	/**
	 * A block is compared by its curator only.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_read( WP_REST_Request $request ): bool|WP_Error {
		$post = get_post( (int) $request['id'] );

		if (
			$post &&
			current_user_can( Roles::CURATE ) &&
			self::KINDS[ (string) $request['kind'] ] === $post->post_type &&
			get_current_user_id() === (int) $post->post_author &&
			( 'attachment' !== $post->post_type || '1' === get_post_meta( $post->ID, Meta::BLOCK, true ) )
		) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'A block is read by its curator only.', 'moodboard' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * The blocks similar to a block, the most alike first, each by its kind and its ID.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function find( WP_REST_Request $request ): WP_REST_Response {
		$id      = (int) $request['id'];
		$blocks  = $this->blocks();
		$vectors = $this->weigh( array_column( $blocks, 'terms', 'id' ) );
		$shown   = $blocks[ $id ] ?? null;
		$colors  = $shown && $shown['image'] ? Colors::of( $shown['image'] ) : array();
		$found   = array();

		foreach ( $blocks as $other_id => $block ) {
			if ( $other_id === $id || ! $shown ) {
				continue;
			}

			$likeness = self::dot( $vectors[ $id ], $vectors[ $other_id ] );

			if ( array() !== $colors && $block['image'] ) {
				$likeness += self::COLORS * Colors::likeness( $colors, Colors::of( $block['image'] ) ) ** 2;
			}

			if ( $likeness >= self::LEAST ) {
				$found[ $other_id ] = $likeness;
			}
		}

		arsort( $found );

		$kinds = array_flip( self::KINDS );

		return new WP_REST_Response(
			array_map(
				static fn( int $other_id ): array => array(
					'kind' => $kinds[ $blocks[ $other_id ]['type'] ],
					'id'   => $other_id,
				),
				array_slice( array_keys( $found ), 0, self::MOST )
			)
		);
	}

	/**
	 * The blocks of the current curator, by ID: their post type, their image, and what they say, each term with its
	 * weight: their words by what they mean, who made them and their channels.
	 *
	 * @return array<int,array{id:int,type:string,image:int,terms:array<string,float>}>
	 */
	private function blocks(): array {
		global $wpdb;

		/**
		 * The blocks, as the database keeps them.
		 *
		 * @var list<object{ID: string, post_type: string, post_title: string, post_excerpt: string, post_content: string, post_mime_type: string}> $posts
		 */
		$posts = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT p.ID, p.post_type, p.post_title, p.post_excerpt, p.post_content, p.post_mime_type
				FROM {$wpdb->posts} p
				WHERE p.post_author = %d
				AND p.post_status NOT IN ( 'trash', 'auto-draft' )
				AND ( p.post_type IN ( %s, %s ) OR ( p.post_type = 'attachment' AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} b WHERE b.post_id = p.ID AND b.meta_key = %s AND b.meta_value = '1' ) ) )",
				get_current_user_id(),
				Posts::TEXT,
				Posts::LINK,
				Meta::BLOCK
			)
		);
		$ids   = array_map( static fn( object $post ): int => (int) $post->ID, $posts );

		update_meta_cache( 'post', $ids );

		$images = array();

		foreach ( $posts as $post ) {
			$images[ (int) $post->ID ] = 'attachment' === $post->post_type
				? ( str_starts_with( (string) $post->post_mime_type, 'image/' ) ? (int) $post->ID : 0 )
				: (int) get_post_thumbnail_id( (int) $post->ID );
		}

		update_meta_cache( 'post', array_values( array_filter( array_diff( $images, $ids ) ) ) );

		$channels = array();
		$terms    = $ids ? wp_get_object_terms( $ids, Channels::TAXONOMY, array( 'fields' => 'all_with_object_id' ) ) : array();

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			// Core gives each term the ID of its block, a property it adds.
			$channels[ (int) ( get_object_vars( $term )['object_id'] ?? 0 ) ][] = (int) $term->term_id;
		}

		$blocks = array();

		foreach ( $posts as $post ) {
			$id     = (int) $post->ID;
			$source = (string) get_post_meta( $id, Meta::SOURCE, true );
			$by     = trim( (string) get_post_meta( $id, Meta::BY, true ) );
			$title  = $post->post_title === $source ? '' : (string) $post->post_title;
			$alt    = $images[ $id ] ? (string) get_post_meta( $images[ $id ], Posts::ALT, true ) : '';
			$found  = $this->terms( implode( ' ', array( $title, (string) $post->post_excerpt, (string) $post->post_content, $by, $alt ) ) );

			if ( '' !== $by ) {
				$found[ '@' . mb_strtolower( $by ) ] = self::BY;
			}

			foreach ( $channels[ $id ] ?? array() as $channel_id ) {
				$found[ "#$channel_id" ] = self::CHANNEL;
			}

			$blocks[ $id ] = array(
				'id'    => $id,
				'type'  => (string) $post->post_type,
				'image' => $images[ $id ],
				'terms' => $found,
			);
		}

		return $blocks;
	}

	/**
	 * The words of a text by what they mean, each with its weight: one for each time it is written, less as it is again,
	 * and what it is a kind of, by half.
	 *
	 * @param string $text The text, which may hold markup.
	 * @return array<string,float>
	 */
	private function terms( string $text ): array {
		$words = (array) preg_split( '/[^\p{L}]+/u', mb_strtolower( wp_strip_all_tags( $text ) ), -1, PREG_SPLIT_NO_EMPTY );
		$count = array();

		foreach ( $words as $word ) {
			$word = (string) $word;

			if ( mb_strlen( $word ) < Synonyms::SHORTEST || in_array( remove_accents( $word ), self::EMPTY_WORDS, true ) ) {
				continue;
			}

			foreach ( Synonyms::meanings( $word ) as $index => $meaning ) {
				$count[ $meaning ] = ( $count[ $meaning ] ?? 0.0 ) + ( 0 === $index ? 1.0 : self::WHOLE );
			}
		}

		return array_map( static fn( float $times ): float => $times >= 1 ? 1 + log( $times ) : $times, $count );
	}

	/**
	 * What each block says, each term weighed the more as fewer blocks have it, as long as one, so that two blocks are as
	 * alike as the product of theirs.
	 *
	 * @param array<int,array<string,float>> $terms The terms of each block, by its ID.
	 * @return array<int,array<string,float>>
	 */
	private function weigh( array $terms ): array {
		$total  = count( $terms );
		$shared = array();

		foreach ( $terms as $block_terms ) {
			foreach ( array_keys( $block_terms ) as $term ) {
				$shared[ $term ] = ( $shared[ $term ] ?? 0 ) + 1;
			}
		}

		return array_map(
			static function ( array $block_terms ) use ( $total, $shared ): array {
				$weights = array();

				foreach ( $block_terms as $term => $weight ) {
					// A term of one block only makes it like none.
					if ( $shared[ $term ] > 1 ) {
						$weights[ $term ] = $weight * log( $total / $shared[ $term ] );
					}
				}

				$length = sqrt( array_sum( array_map( static fn( float $weight ): float => $weight ** 2, $weights ) ) );

				return $length > 0 ? array_map( static fn( float $weight ): float => $weight / $length, $weights ) : array();
			},
			$terms
		);
	}

	/**
	 * The product of two weighed lists of terms.
	 *
	 * @param array<string,float> $one   One.
	 * @param array<string,float> $other The other.
	 * @return float
	 */
	private static function dot( array $one, array $other ): float {
		$product = 0.0;

		foreach ( $one as $term => $weight ) {
			$product += $weight * ( $other[ $term ] ?? 0.0 );
		}

		return $product;
	}
}
