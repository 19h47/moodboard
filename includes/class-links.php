<?php
/**
 * The links of a moodboard, described as they are added by their URL.
 *
 * @link       https://github.com/19h47/moodboard
 * @since      1.0.0
 *
 * @package    Moodboard
 * @subpackage Moodboard/includes
 */

namespace Moodboard;

use WP_Post;
use WP_REST_Request;

/**
 * A link added by its URL alone, `POST /wp/v2/moodboard-links` with its source and no title, takes what core gives of
 * it: its provider, through `oembed/1.0/proxy`, such as the title, the author and the thumbnail of a video, and its
 * page, through `wp-block-editor/v1/url-details`, for what the provider leaves out, its title, its description and its
 * image, or the URL itself when it is one of an image. The image is copied to the library as the featured image of the
 * link. The app and the shortcut of an iPhone add a link alike.
 *
 * @since      1.0.0
 * @package    Moodboard
 * @subpackage Moodboard/includes
 * @author     Jérémy Levron <jeremylevron@19h47.fr>
 */
class Links {

	/**
	 * Extensions of the images a link takes, by their type.
	 *
	 * @var array<string,string>
	 */
	private const array IMAGE_EXTENSIONS = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
		'image/avif' => 'avif',
	);

	/**
	 * The path of the URL of an image file, as the app tells one when it is pasted.
	 *
	 * @var string
	 */
	private const string IMAGE_FILE = '/\.(jpe?g|png|gif|webp|avif)$/i';

	/**
	 * The hosts whose page shows a server their login instead of what it links to, its title and its image those of the
	 * site, as the logo of Instagram, whose many sizes the server would make for nothing.
	 *
	 * @var string[]
	 */
	private const array LOGIN_WALLS = array( 'instagram.com', 'www.instagram.com' );

	/**
	 * Seconds a server is waited for, its page or the image of a link: a link is added while the curator waits, rather
	 * than the five minutes core waits for a download.
	 *
	 * @var int
	 */
	private const int TIMEOUT = 15;

	/**
	 * Most bytes of a page read for the sizes of its image: its head and its post, not what loads after.
	 *
	 * @var int
	 */
	private const int PAGE_SIZE = 2 * MB_IN_BYTES;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'rest_after_insert_' . Posts::LINK, array( $this, 'describe' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'delete_image' ), 10, 2 );
	}

	/**
	 * Delete the image of a link deleted, which it was copied for: core would keep it in the library, attached to no post,
	 * which anyone then reads.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public function delete_image( int $post_id, WP_Post $post ): void {
		if ( Posts::LINK !== $post->post_type ) {
			return;
		}

		$image_id = (int) get_post_thumbnail_id( $post );

		if ( $image_id && wp_get_post_parent_id( $image_id ) === $post_id ) {
			wp_delete_attachment( $image_id, true );
		}
	}

	/**
	 * Describe a link added by its URL alone: its title, its description and its image, before the REST API answers it.
	 *
	 * @param WP_Post         $link     Link.
	 * @param WP_REST_Request $request  Request.
	 * @param bool            $creating Whether the link is added.
	 * @return void
	 */
	public function describe( WP_Post $link, WP_REST_Request $request, bool $creating ): void {
		$url = (string) get_post_meta( $link->ID, Meta::SOURCE, true );

		if ( ! $creating || '' === $url || '' !== (string) $request['title'] ) {
			return;
		}

		$details = self::get_details( $url );
		$title   = '' !== $details['title'] ? $details['title'] : $url;

		// Slashed, as core unslashes what it saves.
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $link->ID,
					'post_title'   => $title,
					'post_content' => $details['description'],
				)
			)
		);

		// The REST API answers the link it loaded before this hook.
		$link->post_title   = $title;
		$link->post_content = $details['description'];

		if ( '' !== $details['by'] && '' === (string) get_post_meta( $link->ID, Meta::BY, true ) ) {
			update_post_meta( $link->ID, Meta::BY, $details['by'] );
		}

		$image_id = '' !== $details['image'] ? self::copy_image( $details['image'], $link->ID, $details['title'] ) : 0;

		if ( $image_id ) {
			set_post_thumbnail( $link->ID, $image_id );
		}
	}

	/**
	 * What core gives of a URL, as the editor asks for it: its provider, else its page.
	 *
	 * @param string $url URL.
	 * @return array{title:string,description:string,image:string,by:string}
	 */
	private static function get_details( string $url ): array {
		$embed = self::get( '/oembed/1.0/proxy', $url );
		$title = self::to_text( $embed['title'] ?? '' );
		$image = (string) ( $embed['thumbnail_url'] ?? '' );
		$by    = self::to_text( $embed['author_name'] ?? '' );

		if ( '' !== $image ) {
			return array(
				'title'       => $title,
				'description' => '',
				'image'       => $image,
				'by'          => $by,
			);
		}

		// A provider that gives no image, as Tumblr, which embeds its post, leaves it to the page: what the page says of
		// itself, beside what the provider says, would only repeat it.
		$host        = (string) wp_parse_url( $url, PHP_URL_HOST );
		$page        = in_array( $host, self::LOGIN_WALLS, true ) ? array() : self::get( '/wp-block-editor/v1/url-details', $url );
		$description = $embed ? '' : self::to_text( $page['description'] ?? '' );
		$image       = self::get_largest( (string) ( $page['image'] ?? '' ), $url );

		// A URL of an image, as Pinterest shares one, is its own image.
		if ( '' === $image && preg_match( self::IMAGE_FILE, (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) {
			$image = $url;
		}

		return array(
			'title'       => '' !== $title ? $title : self::to_title( self::to_text( $page['title'] ?? '' ) ),
			'description' => $description,
			'image'       => $image,
			'by'          => $by,
		);
	}

	/**
	 * The largest size of an image of Tumblr that its page holds, up to its original: the page names a smaller one as
	 * its image, and the URL of each size, signed, is only read in the page. Any other image is kept as it is.
	 *
	 * @param string $image URL of the image the page names.
	 * @param string $url   URL of the page.
	 * @return string
	 */
	private static function get_largest( string $image, string $url ): string {
		if ( ! preg_match( '#^https://\d+\.media\.tumblr\.com/([^/]+/[^/]+)/s\d+x\d+/#', $image, $key ) ) {
			return $image;
		}

		$page    = wp_remote_retrieve_body(
			wp_safe_remote_get(
				$url,
				array(
					'timeout'             => self::TIMEOUT,
					'limit_response_size' => self::PAGE_SIZE,
				)
			)
		);
		$pattern = '#https://\d+\.media\.tumblr\.com/' . preg_quote( $key[1], '#' ) . '/s(\d+)x\d+/[\w.-]+#';
		$widths  = array();

		preg_match_all( $pattern, $page, $sizes, PREG_SET_ORDER );

		foreach ( $sizes as $size ) {
			$widths[ $size[0] ] = (int) $size[1];
		}

		arsort( $widths );

		return (string) ( array_key_first( $widths ) ?? $image );
	}

	/**
	 * The answer of a route of core about a URL, empty when it has none.
	 *
	 * @param string $route Route.
	 * @param string $url   URL.
	 * @return array<string,mixed>
	 */
	private static function get( string $route, string $url ): array {
		$request = new WP_REST_Request( 'GET', $route );

		$request->set_param( 'url', $url );

		$response = rest_do_request( $request );

		if ( $response->is_error() ) {
			return array();
		}

		$data = $response->get_data();

		// The oEmbed proxy answers an object.
		return is_array( $data ) || is_object( $data ) ? (array) $data : array();
	}

	/**
	 * Copy an image to the library, attached to the link it is the image of: its type read from its content, as the URL
	 * of an image often has no extension, which the import of core asks for.
	 *
	 * @param string $url     URL of the image.
	 * @param int    $link_id Post ID of the link.
	 * @param string $title   Title of the link, the name of its image.
	 * @return int Attachment ID, 0 when it could not be copied.
	 */
	private static function copy_image( string $url, int $link_id, string $title ): int {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// No larger than a file uploaded, as core imports one from its URL: its download stops a byte past it.
		$max_size = wp_max_upload_size();
		$limit    = static function ( array $args ) use ( $max_size ): array {
			$args['limit_response_size'] = $max_size + 1;

			return $args;
		};

		add_filter( 'http_request_args', $limit );
		$file = download_url( $url, self::TIMEOUT );
		remove_filter( 'http_request_args', $limit );

		if ( is_wp_error( $file ) ) {
			return 0;
		}

		$extension = self::IMAGE_EXTENSIONS[ (string) wp_get_image_mime( $file ) ] ?? '';

		if ( '' === $extension || wp_filesize( $file ) > $max_size ) {
			wp_delete_file( $file );

			return 0;
		}

		$name     = sanitize_file_name( '' !== $title ? $title : 'image' );
		$image_id = media_handle_sideload(
			array(
				'name'     => "$name.$extension",
				'tmp_name' => $file,
			),
			$link_id,
			'' !== $title ? $title : null
		);

		if ( is_wp_error( $image_id ) ) {
			wp_delete_file( $file );

			return 0;
		}

		return $image_id;
	}

	/**
	 * The title of a page without what Tumblr says of each of its posts: the account it is on, which who made it says,
	 * and, for a post without a caption, when it was posted, its tags or the blog it is reblogged from, which leave no
	 * title, the link then named after its URL.
	 *
	 * @param string $title Title of the page.
	 * @return string
	 */
	private static function to_title( string $title ): string {
		$title = trim( (string) preg_replace( '/(\s+–)?\s*@[\w-]+ on Tumblr$/u', '', $title ) );

		return preg_match( '/^Image (posted on|tagged with|reblogged from) /', $title ) ? '' : $title;
	}

	/**
	 * A text of a page or of a provider, without its markup and its entities.
	 *
	 * @param mixed $html Text, which may hold markup.
	 * @return string
	 */
	private static function to_text( mixed $html ): string {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
