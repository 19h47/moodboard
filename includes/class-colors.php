<?php
/**
 * The colors of the images.
 *
 * @link       https://github.com/19h47/moodboard
 * @since      1.0.0
 *
 * @package    Moodboard
 * @subpackage Moodboard/includes
 */

namespace Moodboard;

/**
 * The colors an image is made of, the most of it first, each with its share of the image: read from one of its sizes as
 * core makes them, a block of an image or the image of a link, and kept in a meta of the image. An image added before
 * has its colors read the first time they are asked for.
 *
 * @since      1.0.0
 * @package    Moodboard
 * @subpackage Moodboard/includes
 * @author     Jérémy Levron <jeremylevron@19h47.fr>
 */
class Colors {

	/**
	 * Meta of an image holding its colors: a list of their hex code and of their share of the image.
	 *
	 * @var string
	 */
	public const string META = '_moodboard_colors';

	/**
	 * Most colors kept of an image.
	 *
	 * @var int
	 */
	private const int MOST = 5;

	/**
	 * Width and height the image is read at: enough pixels for its colors, few enough to count them at once.
	 *
	 * @var int
	 */
	private const int SIDE = 32;

	/**
	 * Distance in the Lab space under which two colors are one: two shades the eye hardly tells apart.
	 *
	 * @var float
	 */
	private const float SAME = 14.0;

	/**
	 * Smallest share of the image a color keeps: less is a detail.
	 *
	 * @var float
	 */
	private const float SMALLEST = 0.04;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'read' ), 10, 2 );
		add_action( 'rest_api_init', array( $this, 'register_field' ) );
	}

	/**
	 * Give the media and the links of the REST API the colors of their image, a link those of the image of its page:
	 * none for a file that is no image, or a link without one.
	 *
	 * @return void
	 */
	public function register_field(): void {
		register_rest_field(
			array( 'attachment', Posts::LINK ),
			'moodboard_colors',
			array(
				'get_callback' => fn( array $block ) => self::of_block( (int) $block['id'] ),
				'schema'       => array(
					'description' => __( 'The colors of the image, the most of it first, each with its share of the image.', 'moodboard' ),
					'type'        => 'array',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'color' => array( 'type' => 'string' ),
							'share' => array( 'type' => 'number' ),
						),
					),
				),
			)
		);
	}

	/**
	 * The colors of a block: of a media, its own; of a link, those of its image.
	 *
	 * @param int $block_id Post ID of the block.
	 * @return list<array{color:string,share:float}>
	 */
	public static function of_block( int $block_id ): array {
		$image_id = 'attachment' === get_post_type( $block_id ) ? $block_id : (int) get_post_thumbnail_id( $block_id );

		return $image_id ? self::of( $image_id ) : array();
	}

	/**
	 * Read the colors of an image as core makes its sizes, as it is uploaded or downloaded for a link.
	 *
	 * @param array<string,mixed> $metadata      Metadata of the image.
	 * @param int                 $attachment_id Attachment ID.
	 * @return array<string,mixed>
	 */
	public function read( array $metadata, int $attachment_id ): array {
		if ( wp_attachment_is_image( $attachment_id ) ) {
			update_post_meta( $attachment_id, self::META, self::read_file( self::file_of( $attachment_id, $metadata ) ) );
		}

		return $metadata;
	}

	/**
	 * The colors of an image, read the first time they are asked for; none for a file that is no image.
	 *
	 * @param int $image_id Attachment ID.
	 * @return list<array{color:string,share:float}>
	 */
	public static function of( int $image_id ): array {
		$colors = get_post_meta( $image_id, self::META, true );

		if ( is_array( $colors ) ) {
			return array_values(
				array_map(
					static fn( array $color ): array => array(
						'color' => (string) ( $color['color'] ?? '' ),
						'share' => (float) ( $color['share'] ?? 0 ),
					),
					array_filter( $colors, 'is_array' )
				)
			);
		}

		$metadata = wp_get_attachment_metadata( $image_id );
		$colors   = wp_attachment_is_image( $image_id ) && is_array( $metadata ) ? self::read_file( self::file_of( $image_id, $metadata ) ) : array();

		update_post_meta( $image_id, self::META, $colors );

		return $colors;
	}

	/**
	 * Whether an image has a color: colors close to it covering at least a detail of the image, each by its share, as
	 * close as it is, a distance of half that of a same color or more none: a search finds the shade asked for, not the
	 * shades around it, which most images have.
	 *
	 * @param string                                $color  Hex code of the color.
	 * @param list<array{color:string,share:float}> $colors The colors of the image.
	 * @return bool
	 */
	public static function has( string $color, array $colors ): bool {
		$lab   = self::to_lab( $color );
		$share = 0.0;

		foreach ( $colors as $other ) {
			$share += $other['share'] * max( 0.0, 1 - self::distance( $lab, self::to_lab( $other['color'] ) ) / ( self::SAME / 2 ) );
		}

		return $share >= self::SMALLEST;
	}

	/**
	 * How alike the colors of two images are, from 0 to 1: how close each color of one is to the closest color of the
	 * other, by its share of the image, both ways.
	 *
	 * @param list<array{color:string,share:float}> $colors The colors of one.
	 * @param list<array{color:string,share:float}> $others The colors of the other.
	 * @return float
	 */
	public static function likeness( array $colors, array $others ): float {
		if ( array() === $colors || array() === $others ) {
			return 0.0;
		}

		return ( self::covered( $colors, $others ) + self::covered( $others, $colors ) ) / 2;
	}

	/**
	 * How much of the colors of an image the colors of another have, from 0 to 1: each color, by its share, as close as
	 * the closest of the other, a distance of twice that of a same color or more none.
	 *
	 * @param list<array{color:string,share:float}> $colors The colors of the image.
	 * @param list<array{color:string,share:float}> $others The colors of the other.
	 * @return float
	 */
	private static function covered( array $colors, array $others ): float {
		$other_labs = array_map( static fn( array $other ): array => self::to_lab( $other['color'] ), $others );
		$covered    = 0.0;
		$shares     = 0.0;

		foreach ( $colors as $color ) {
			$lab       = self::to_lab( $color['color'] );
			$distances = array_map( static fn( array $other_lab ): float => self::distance( $lab, $other_lab ), $other_labs );
			$covered  += $color['share'] * max( 0.0, 1 - min( array( INF, ...$distances ) ) / ( 2 * self::SAME ) );
			$shares   += $color['share'];
		}

		return $shares > 0 ? $covered / $shares : 0.0;
	}

	/**
	 * The file an image is read from: its medium size, which keeps its proportions, else its file.
	 *
	 * @param int                 $image_id Attachment ID.
	 * @param array<string,mixed> $metadata Metadata of the image.
	 * @return string
	 */
	private static function file_of( int $image_id, array $metadata ): string {
		$file = (string) get_attached_file( $image_id );
		$size = $metadata['sizes']['medium']['file'] ?? $metadata['sizes']['thumbnail']['file'] ?? '';

		return '' !== $size ? dirname( $file ) . '/' . $size : $file;
	}

	/**
	 * The colors of the file of an image, the most of it first: its pixels, at a small size, counted by shade, the shades
	 * close to one another one color. None when the server reads no image.
	 *
	 * @param string $file Path of the file.
	 * @return list<array{color:string,share:float}>
	 */
	private static function read_file( string $file ): array {
		$pixels = self::pixels( $file );
		$total  = count( $pixels );

		if ( 0 === $total ) {
			return array();
		}

		// Each pixel by its shade, four bits a channel, with the sum of its colors for their mean.
		$shades = array();

		foreach ( $pixels as [ $red, $green, $blue ] ) {
			$shade = ( $red >> 4 ) << 8 | ( $green >> 4 ) << 4 | $blue >> 4;

			$shades[ $shade ]   ??= array( 0, 0, 0, 0 );
			$shades[ $shade ][0] += $red;
			$shades[ $shade ][1] += $green;
			$shades[ $shade ][2] += $blue;
			++$shades[ $shade ][3];
		}

		usort( $shades, static fn( array $a, array $b ): int => $b[3] <=> $a[3] );

		// The shades, the most first, each joined to the color it is close to, else a color of its own.
		$colors = array();

		foreach ( $shades as [ $red, $green, $blue, $count ] ) {
			$lab = self::to_lab( self::to_hex( $red / $count, $green / $count, $blue / $count ) );

			foreach ( $colors as &$color ) {
				if ( self::distance( $lab, $color['lab'] ) < self::SAME ) {
					$color['sum']    = array( $color['sum'][0] + $red, $color['sum'][1] + $green, $color['sum'][2] + $blue );
					$color['count'] += $count;
					continue 2;
				}
			}
			unset( $color );

			$colors[] = array(
				'lab'   => $lab,
				'sum'   => array( $red, $green, $blue ),
				'count' => $count,
			);
		}

		usort( $colors, static fn( array $a, array $b ): int => $b['count'] <=> $a['count'] );

		$kept = array_filter( $colors, static fn( array $color ): bool => $color['count'] / $total >= self::SMALLEST );

		return array_map(
			static fn( array $color ): array => array(
				'color' => self::to_hex( $color['sum'][0] / $color['count'], $color['sum'][1] / $color['count'], $color['sum'][2] / $color['count'] ),
				'share' => round( $color['count'] / $total, 3 ),
			),
			array_slice( array_values( $kept ), 0, self::MOST )
		);
	}

	/**
	 * The pixels of an image, at a small size, those it does not hide: GD reads it, else Imagick, as core makes its
	 * sizes with either. None when neither reads it.
	 *
	 * @param string $file Path of the file.
	 * @return list<array{int,int,int}>
	 */
	private static function pixels( string $file ): array {
		if ( ! is_readable( $file ) ) {
			return array();
		}

		if ( function_exists( 'imagecreatefromstring' ) ) {
			$image = @imagecreatefromstring( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file GD does not read is no image, without its warning.

			if ( $image ) {
				$small = imagecreatetruecolor( self::SIDE, self::SIDE );

				imagealphablending( $small, false );
				imagesavealpha( $small, true );
				imagecopyresampled( $small, $image, 0, 0, 0, 0, self::SIDE, self::SIDE, imagesx( $image ), imagesy( $image ) );

				$pixels = array();

				for ( $y = 0; $y < self::SIDE; $y++ ) {
					for ( $x = 0; $x < self::SIDE; $x++ ) {
						$pixel = imagecolorat( $small, $x, $y );

						// A pixel more than half transparent is not seen.
						if ( ( $pixel >> 24 & 0x7F ) < 64 ) {
							$pixels[] = array( $pixel >> 16 & 0xFF, $pixel >> 8 & 0xFF, $pixel & 0xFF );
						}
					}
				}

				return $pixels;
			}
		}

		if ( class_exists( 'Imagick' ) ) {
			try {
				$image = new \Imagick( $file );

				$image->setIteratorIndex( 0 );
				$image->thumbnailImage( self::SIDE, self::SIDE );
				$image->setImageFormat( 'RGBA' );
				$image->setImageDepth( 8 );

				$bytes  = array_values( (array) unpack( 'C*', $image->getImageBlob() ) );
				$pixels = array();

				foreach ( array_chunk( $bytes, 4 ) as $pixel ) {
					if ( 4 === count( $pixel ) && (int) $pixel[3] >= 128 ) {
						$pixels[] = array( (int) $pixel[0], (int) $pixel[1], (int) $pixel[2] );
					}
				}

				return $pixels;
			} catch ( \ImagickException ) {
				return array();
			}
		}

		return array();
	}

	/**
	 * The hex code of a color.
	 *
	 * @param float $red   Red, from 0 to 255.
	 * @param float $green Green, from 0 to 255.
	 * @param float $blue  Blue, from 0 to 255.
	 * @return string
	 */
	private static function to_hex( float $red, float $green, float $blue ): string {
		return sprintf( '#%02x%02x%02x', (int) round( $red ), (int) round( $green ), (int) round( $blue ) );
	}

	/**
	 * A color in the Lab space, where the distance between two colors is the one the eye sees: from sRGB, through XYZ
	 * under the light of day, D65.
	 *
	 * @param string $hex Hex code of the color.
	 * @return array{float,float,float}
	 */
	private static function to_lab( string $hex ): array {
		$linear = array_map(
			static function ( string $channel ): float {
				$value = hexdec( $channel ) / 255;

				return $value <= 0.04045 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
			},
			str_split( ltrim( $hex, '#' ), 2 )
		);

		[ $red, $green, $blue ] = $linear + array( 0.0, 0.0, 0.0 );

		$xyz = array(
			( 0.4124 * $red + 0.3576 * $green + 0.1805 * $blue ) / 0.95047,
			0.2126 * $red + 0.7152 * $green + 0.0722 * $blue,
			( 0.0193 * $red + 0.1192 * $green + 0.9505 * $blue ) / 1.08883,
		);

		[ $x, $y, $z ] = array_map( static fn( float $value ): float => $value > 216 / 24389 ? $value ** ( 1 / 3 ) : ( 24389 / 27 * $value + 16 ) / 116, $xyz );

		return array( 116 * $y - 16, 500 * ( $x - $y ), 200 * ( $y - $z ) );
	}

	/**
	 * The distance between two colors in the Lab space.
	 *
	 * @param array{float,float,float} $lab   One.
	 * @param array{float,float,float} $other The other.
	 * @return float
	 */
	private static function distance( array $lab, array $other ): float {
		return sqrt( ( $lab[0] - $other[0] ) ** 2 + ( $lab[1] - $other[1] ) ** 2 + ( $lab[2] - $other[2] ) ** 2 );
	}
}
