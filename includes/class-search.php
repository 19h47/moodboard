<?php
/**
 * The search of the blocks.
 *
 * @link       https://github.com/19h47/moodboard
 * @since      1.0.0
 *
 * @package    Moodboard
 * @subpackage Moodboard/includes
 */

namespace Moodboard;

use WP_Error;
use WP_HTTP_Response;
use WP_Post;
use WP_Query;
use WP_REST_Request;

/**
 * Finds the blocks of the REST API by each word of a search: in their title, their text or their description, who made
 * them, or the alternative text of an image, a link by the one of its image; and by each color of a search, its hex
 * code, such as #848589, in their image. A word typed wrong, found in no block of the curator, is taken for the
 * closest word of their blocks, which the header X-Moodboard-Search says: the words of the blocks of another curator
 * are never one.
 *
 * @since      1.0.0
 * @package    Moodboard
 * @subpackage Moodboard/includes
 * @author     Jérémy Levron <jeremylevron@19h47.fr>
 */
class Search {

	/**
	 * Header of a response saying the search as it was corrected, encoded as a component of a URL.
	 *
	 * @var string
	 */
	public const string HEADER = 'X-Moodboard-Search';

	/**
	 * Argument of WP_Query asking a search to find a block by its meta too.
	 *
	 * @var string
	 */
	private const string META = 'moodboard_search_meta';

	/**
	 * Meta of a media holding the path of its file, which core searches too.
	 *
	 * @var string
	 */
	private const string FILE = '_wp_attached_file';

	/**
	 * Meta of a link holding the ID of its image, its featured image, whose alternative text finds it.
	 *
	 * @var string
	 */
	private const string IMAGE = '_thumbnail_id';

	/**
	 * A color of a search: its hex code, a word of its own.
	 *
	 * @var string
	 */
	private const string COLOR = '/(?<!\S)#[0-9a-f]{6}(?!\S)/i';

	/**
	 * Fewest letters of a word a search corrects: a shorter one is too close to too many.
	 *
	 * @var int
	 */
	private const int SHORTEST = 4;

	/**
	 * Transient of the words of the blocks of a curator, their ID after it: kept until one of their blocks changes, as a
	 * search asks for them at each of its pages and of the kinds of the blocks.
	 *
	 * @var string
	 */
	private const string WORDS = 'moodboard_words_';

	/**
	 * The search of the request, as it was corrected, for its response; null when it was not.
	 *
	 * @var string|null
	 */
	private ?string $corrected = null;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks(): void {
		foreach ( Posts::BLOCK_TYPES as $post_type ) {
			add_filter( "rest_{$post_type}_query", array( $this, 'ask' ), 10, 2 );
		}

		add_filter( 'posts_search', array( $this, 'search_meta' ), 10, 2 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'say_corrected' ) );
		add_action( 'clean_post_cache', array( $this, 'forget_words' ), 10, 2 );

		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $action ) {
			add_action( $action, array( $this, 'forget_words_of_meta' ), 10, 3 );
		}
	}

	/**
	 * Forget the words of the curator of a block added, changed or deleted.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public function forget_words( int $post_id, WP_Post $post ): void {
		if ( in_array( $post->post_type, Posts::BLOCK_TYPES, true ) ) {
			delete_transient( self::WORDS . $post->post_author );
		}
	}

	/**
	 * Forget the words of the curator of a block whose meta changed: who made it, the alternative text or the file of an
	 * image, or its mark of a block.
	 *
	 * @param int|int[] $meta_ids  ID of the meta, or IDs of those deleted.
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 * @return void
	 */
	public function forget_words_of_meta( int|array $meta_ids, int $object_id, string $meta_key ): void {
		if ( in_array( $meta_key, array( Meta::BY, Posts::ALT, self::FILE, Meta::BLOCK ), true ) ) {
			delete_transient( self::WORDS . get_post_field( 'post_author', $object_id ) );
		}
	}

	/**
	 * Ask a search of the blocks of the REST API to find a block by its meta too, its words corrected.
	 *
	 * @param array<string,mixed> $args    Arguments of WP_Query.
	 * @param WP_REST_Request     $request Request.
	 * @return array<string,mixed>
	 */
	public function ask( array $args, WP_REST_Request $request ): array {
		$search          = (string) $request['search'];
		$this->corrected = null;

		if ( '' === $search ) {
			return $args;
		}

		// The media of the library that are no blocks, as the inserter of the editor searches them, keep their search.
		$rest_base = (string) get_taxonomy( Channels::TAXONOMY )->rest_base;
		$of_blocks = 'attachment' !== $args['post_type'] || ! empty( $request[ Meta::BLOCK ] ) || ! empty( $request[ $rest_base ] );
		$corrected = $of_blocks ? $this->correct( $search ) : $search;

		if ( $corrected !== $search ) {
			$this->corrected = $corrected;
		}

		preg_match_all( self::COLOR, $corrected, $colors );

		// The colors find the blocks of their image; the words left are searched.
		if ( $of_blocks && array() !== $colors[0] ) {
			$found            = $this->of_colors( $colors[0], (string) $args['post_type'] );
			$found            = empty( $args['post__in'] ) ? $found : array_intersect( (array) $args['post__in'], $found );
			$args['post__in'] = array() === $found ? array( 0 ) : array_values( $found );
			$corrected        = trim( (string) preg_replace( self::COLOR, '', $corrected ) );
		}

		$args['s']          = $corrected;
		$args[ self::META ] = true;

		return $args;
	}

	/**
	 * The blocks of the current curator of a post type whose image has each of the colors: a media, its own, a link, the
	 * image of its page; a text has none.
	 *
	 * @param string[] $colors    Hex codes of the colors.
	 * @param string   $post_type Post type.
	 * @return int[] Their post IDs.
	 */
	private function of_colors( array $colors, string $post_type ): array {
		if ( Posts::TEXT === $post_type ) {
			return array();
		}

		$ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'author'         => get_current_user_id(),
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);

		update_meta_cache( 'post', $ids );

		// The colors of the images of the links, in one query.
		if ( Posts::LINK === $post_type ) {
			update_meta_cache( 'post', array_filter( array_map( 'get_post_thumbnail_id', $ids ) ) );
		}

		return array_values(
			array_filter(
				$ids,
				static function ( int $id ) use ( $colors ): bool {
					$of_block = Colors::of_block( $id );

					foreach ( $colors as $color ) {
						if ( ! Colors::has( $color, $of_block ) ) {
							return false;
						}
					}

					return true;
				}
			)
		);
	}

	/**
	 * Say the search as it was corrected, in the header of the response.
	 *
	 * @param WP_HTTP_Response|WP_Error|mixed $response Response, or its error.
	 * @return WP_HTTP_Response|WP_Error|mixed
	 */
	public function say_corrected( mixed $response ): mixed {
		if ( null !== $this->corrected && $response instanceof WP_HTTP_Response ) {
			$response->header( self::HEADER, rawurlencode( $this->corrected ) );
			$this->corrected = null;
		}

		return $response;
	}

	/**
	 * Find a block by its meta too, as asked: each word of the search, or one of its synonyms, is in its title, its text
	 * or its description, who made it, or the alternative text of an image, a link the one of its image. Core searches each word apart, in a clause of
	 * its own, which the clause of its title begins: the meta join it, with the same pattern, LIKE or NOT LIKE for a word
	 * excluded, and the synonyms of the word before it, each in the same columns, which a word excluded excludes too.
	 *
	 * @param string   $search SQL of the search, which starts with AND.
	 * @param WP_Query $query  Query.
	 * @return string
	 */
	public function search_meta( string $search, WP_Query $query ): string {
		global $wpdb;

		if ( '' === $search || ! $query->get( self::META ) ) {
			return $search;
		}

		$meta     = $wpdb->prepare(
			"EXISTS ( SELECT 1 FROM {$wpdb->postmeta} WHERE ( ( {$wpdb->postmeta}.post_id = {$wpdb->posts}.ID AND {$wpdb->postmeta}.meta_key IN ( %s, %s ) ) OR ( {$wpdb->postmeta}.meta_key = %s AND {$wpdb->postmeta}.post_id IN ( SELECT image.meta_value FROM {$wpdb->postmeta} image WHERE image.post_id = {$wpdb->posts}.ID AND image.meta_key = %s ) ) ) AND {$wpdb->postmeta}.meta_value LIKE",
			Meta::BY,
			Posts::ALT,
			Posts::ALT,
			self::IMAGE
		);
		$title    = '/\(' . preg_quote( "{$wpdb->posts}.post_title", '/' ) . " (NOT LIKE|LIKE) ('(?:[^'\\\\]|\\\\.)*')\\)/";
		$synonyms = $this->synonyms( $query );
		$posts    = $wpdb->posts;

		return (string) preg_replace_callback(
			$title,
			static function ( array $matches ) use ( $meta, $synonyms, $posts ): string {
				[ $clause, $operator, $pattern ] = $matches;

				$excluded = 'NOT LIKE' === $operator;
				$found    = array_map(
					static fn( string $synonym ): string => $excluded
						? "(NOT $meta $synonym )) AND ($posts.post_title NOT LIKE $synonym) AND ($posts.post_excerpt NOT LIKE $synonym) AND ($posts.post_content NOT LIKE $synonym) AND "
						: "($meta $synonym )) OR ($posts.post_title LIKE $synonym) OR ($posts.post_excerpt LIKE $synonym) OR ($posts.post_content LIKE $synonym) OR ",
					$synonyms[ $pattern ] ?? array()
				);
				$word     = $excluded ? "(NOT $meta $pattern )) AND $clause" : "($meta $pattern )) OR $clause";

				return implode( '', $found ) . $word;
			},
			$search
		);
	}

	/**
	 * The patterns of the synonyms of each word of a search, by the pattern core wrote for the word, as it writes them:
	 * a part of a column, or a whole one for an exact search. A word excluded is one after its prefix, that of core.
	 *
	 * @param WP_Query $query Query.
	 * @return array<string,string[]>
	 */
	private function synonyms( WP_Query $query ): array {
		global $wpdb;

		$wildcard = $query->get( 'exact' ) ? '' : '%';
		$like     = static fn( string $word ): string => (string) $wpdb->prepare( '%s', $wildcard . $wpdb->esc_like( $word ) . $wildcard );
		$synonyms = array();

		foreach ( (array) $query->get( 'search_terms' ) as $term ) {
			$word = str_starts_with( (string) $term, '-' ) ? substr( (string) $term, 1 ) : (string) $term;

			$synonyms[ $like( $word ) ] = array_map( $like, Synonyms::of( $word ) );
		}

		return $synonyms;
	}

	/**
	 * A search, each word that is in no block of the curator taken for the closest word of their blocks, if one is close
	 * enough: a letter apart for a word of four, two for a longer one. A word excluded, quoted or shorter stays, as does a
	 * word of synonyms, which they find.
	 *
	 * @param string $search The search.
	 * @return string The search, corrected.
	 */
	private function correct( string $search ): string {
		$words = null;
		$parts = (array) preg_split( '/(\s+)/u', $search, -1, PREG_SPLIT_DELIM_CAPTURE );

		foreach ( $parts as $index => $part ) {
			$part = (string) $part;

			if ( ! preg_match( '/^[\p{L}\p{N}]+$/u', $part ) || mb_strlen( $part ) < self::SHORTEST || array() !== Synonyms::of( $part ) ) {
				continue;
			}

			$words         ??= $this->words();
			$parts[ $index ] = $this->closest( $part, $words );
		}

		return implode( '', $parts );
	}

	/**
	 * The word of the blocks closest to a word typed, the word itself if a block has it or none is close enough; the
	 * word written the most among the closest.
	 *
	 * @param string                                     $typed The word typed.
	 * @param array<string,array{word:string,count:int}> $words The words of the blocks, by their letters without accents.
	 * @return string
	 */
	private function closest( string $typed, array $words ): string {
		$letters = remove_accents( mb_strtolower( $typed ) );

		foreach ( array_keys( $words ) as $known ) {
			if ( str_contains( (string) $known, $letters ) ) {
				return $typed;
			}
		}

		$farthest = mb_strlen( $letters ) > self::SHORTEST ? 2 : 1;
		$closest  = null;

		foreach ( $words as $known => $word ) {
			$distance = levenshtein( $letters, (string) $known );

			if (
				$distance <= $farthest &&
				( null === $closest || $distance < $closest['distance'] || ( $distance === $closest['distance'] && $word['count'] > $closest['count'] ) )
			) {
				$closest = array( 'distance' => $distance ) + $word;
			}
		}

		return $closest['word'] ?? $typed;
	}

	/**
	 * The words of the blocks of the current curator, by their letters without accents, as written the first time, with
	 * how many times they are: their title, their caption, their text or their description, who made them, the
	 * alternative text and the file of an image, the alternative text of the image of a link. Kept until one of their blocks changes.
	 *
	 * @return array<string,array{word:string,count:int}>
	 */
	private function words(): array {
		global $wpdb;

		$key   = self::WORDS . get_current_user_id();
		$words = get_transient( $key );

		if ( is_array( $words ) ) {
			return $words;
		}

		$texts = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT CONCAT_WS( ' ', p.post_title, p.post_excerpt, p.post_content, ( SELECT GROUP_CONCAT( m.meta_value SEPARATOR ' ' ) FROM {$wpdb->postmeta} m WHERE ( m.post_id = p.ID AND m.meta_key IN ( %s, %s, %s ) ) OR ( m.meta_key = %s AND m.post_id IN ( SELECT i.meta_value FROM {$wpdb->postmeta} i WHERE i.post_id = p.ID AND i.meta_key = %s ) ) ) )
				FROM {$wpdb->posts} p
				WHERE p.post_author = %d
				AND p.post_status NOT IN ( 'trash', 'auto-draft' )
				AND ( p.post_type IN ( %s, %s ) OR ( p.post_type = 'attachment' AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} b WHERE b.post_id = p.ID AND b.meta_key = %s AND b.meta_value = '1' ) ) )",
				Meta::BY,
				Posts::ALT,
				self::FILE,
				Posts::ALT,
				self::IMAGE,
				get_current_user_id(),
				Posts::TEXT,
				Posts::LINK,
				Meta::BLOCK
			)
		);
		$words = array();

		foreach ( $texts as $text ) {
			$found = (array) preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( wp_strip_all_tags( (string) $text ) ), -1, PREG_SPLIT_NO_EMPTY );

			foreach ( $found as $word ) {
				$known = remove_accents( (string) $word );

				$words[ $known ] ??= array(
					'word'  => (string) $word,
					'count' => 0,
				);
				++$words[ $known ]['count'];
			}
		}

		set_transient( $key, $words, DAY_IN_SECONDS );

		return $words;
	}
}
