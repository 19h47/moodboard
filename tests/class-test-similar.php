<?php
/**
 * Tests of the blocks similar to a block, and of the colors of the images.
 *
 * @package Moodboard
 */

namespace Moodboard\Tests;

use Moodboard\Colors;
use Moodboard\Synonyms;

/**
 * The blocks similar to a block are those that say the same, by their words, their synonyms, their channels and who
 * made them, and whose images have the same colors; a curator compares their own blocks only.
 */
class Test_Similar extends TestCase {

	/**
	 * Add a text of the current curator, in channels or none.
	 *
	 * @param string $content     What it says.
	 * @param int[]  $channel_ids Its channels.
	 * @return int Its ID.
	 */
	private function add_text( string $content, array $channel_ids = array() ): int {
		return $this->request(
			'POST',
			'/wp/v2/moodboard-texts',
			array(
				'content'            => $content,
				'moodboard-channels' => $channel_ids,
			)
		)->get_data()['id'];
	}

	/**
	 * Add an image of the current curator, a block, its file of two colors side by side, as uploaded.
	 *
	 * @param string $left  Hex code of the color of its left half.
	 * @param string $right Hex code of the color of its right half.
	 * @return int Attachment ID.
	 */
	private function add_image( string $left, string $right ): int {
		$file   = wp_tempnam( 'moodboard' ) . '.png';
		$image  = imagecreatetruecolor( 64, 64 );
		$halves = array(
			0  => $left,
			32 => $right,
		);

		foreach ( $halves as $x => $hex ) {
			[ $red, $green, $blue ] = array_map( 'hexdec', str_split( ltrim( $hex, '#' ), 2 ) );

			imagefilledrectangle( $image, $x, 0, $x + 31, 63, (int) imagecolorallocate( $image, (int) $red, (int) $green, (int) $blue ) );
		}

		imagepng( $image, $file );

		$image_id = self::factory()->attachment->create_upload_object( $file );

		wp_update_post(
			array(
				'ID'          => $image_id,
				'post_author' => get_current_user_id(),
			)
		);
		update_post_meta( $image_id, 'moodboard_block', true );

		return $image_id;
	}

	/**
	 * The blocks similar to a block, each by its kind and its ID.
	 *
	 * @param string $kind Its kind.
	 * @param int    $id   Its ID.
	 * @return list<string>
	 */
	private function similar( string $kind, int $id ): array {
		return array_map(
			static fn( array $block ): string => "{$block['kind']}-{$block['id']}",
			$this->request( 'GET', "/moodboard/v1/similar/$kind/$id" )->get_data()
		);
	}

	/**
	 * A word means the first of the words that say the same, singular, without accents, then what it is a kind of.
	 *
	 * @return void
	 */
	public function test_a_word_means_the_first_of_its_synonyms(): void {
		$this->assertSame( array( 'cuir' ), Synonyms::meanings( 'Leather' ) );
		$this->assertSame( array( 'veste' ), Synonyms::meanings( 'blousons' ) );
		$this->assertContains( 'marron', Synonyms::meanings( 'chocolat' ) );
		$this->assertSame( array( 'kartell' ), Synonyms::meanings( 'Kartell' ) );
	}

	/**
	 * A block is like those that share its rarest words, or their synonyms, the most alike first; one that shares none
	 * is like none.
	 *
	 * @return void
	 */
	public function test_a_block_is_like_those_that_say_the_same(): void {
		$jacket = $this->add_text( 'Veste en cuir noir oversize, aux manches immenses.' );
		$coat   = $this->add_text( 'Blouson en leather noir oversize.' );
		$sleeve = $this->add_text( 'Robe noire aux manches immenses.' );
		$chair  = $this->add_text( 'Chaise en bois clair.' );

		$this->add_text( 'Table en bois clair.' );

		$found = $this->similar( 'text', $jacket );

		$this->assertSame( array( "text-$coat", "text-$sleeve" ), $found );
		$this->assertNotContains( "text-$chair", $found );
	}

	/**
	 * Two blocks in a channel of few blocks are more alike than two in a channel of many.
	 *
	 * @return void
	 */
	public function test_a_small_channel_says_more_than_a_large_one(): void {
		$small = $this->add_channel( 'Vehicles' );
		$large = $this->add_channel( 'Mode' );
		$shown = $this->add_text( 'Un texte.', array( $small, $large ) );
		$car   = $this->add_text( 'Un autre.', array( $small ) );
		$dress = $this->add_text( 'Encore un.', array( $large ) );

		foreach ( range( 1, 6 ) as $index ) {
			$this->add_text( "Texte $index.", array( $large ) );
		}

		$found = $this->similar( 'text', $shown );

		$this->assertSame( "text-$car", $found[0] );
		$this->assertContains( "text-$dress", $found );
	}

	/**
	 * An image uploaded has its colors, the most of it first, each with its share; two images of the same colors are
	 * alike, two of other colors are not.
	 *
	 * @return void
	 */
	public function test_an_image_has_its_colors(): void {
		$red   = $this->add_image( '#d02020', '#d02020' );
		$both  = $this->add_image( '#d02020', '#2040c0' );
		$green = $this->add_image( '#20a040', '#20a040' );

		$colors = Colors::of( $both );

		$this->assertCount( 2, $colors );
		$this->assertEqualsWithDelta( 0.5, $colors[0]['share'], 0.05 );
		$this->assertEqualsCanonicalizing( array( '#d02020', '#2040c0' ), array_column( $colors, 'color' ) );
		$this->assertSame( '#d02020', Colors::of( $red )[0]['color'] );
		$this->assertEqualsWithDelta( 1.0, Colors::likeness( Colors::of( $red ), Colors::of( $red ) ), 0.001 );
		$this->assertSame( 0.0, Colors::likeness( Colors::of( $red ), Colors::of( $green ) ) );
		$this->assertGreaterThan( 0.4, Colors::likeness( Colors::of( $red ), $colors ) );
	}

	/**
	 * The REST API gives a media its colors, a link those of its image, and a link without an image none.
	 *
	 * @return void
	 */
	public function test_the_api_gives_the_colors_of_an_image(): void {
		$image = $this->add_image( '#d02020', '#2040c0' );
		$link  = $this->request( 'POST', '/wp/v2/moodboard-links', array( 'title' => 'Une page' ) )->get_data()['id'];
		$bare  = $this->request( 'POST', '/wp/v2/moodboard-links', array( 'title' => 'Une autre' ) )->get_data()['id'];

		set_post_thumbnail( $link, $image );

		$colors_of = fn( string $route ): array => $this->request( 'GET', $route, array( 'context' => 'edit' ) )->get_data()['moodboard_colors'];

		$this->assertSame( Colors::of( $image ), $colors_of( "/wp/v2/media/$image" ) );
		$this->assertSame( Colors::of( $image ), $colors_of( "/wp/v2/moodboard-links/$link" ) );
		$this->assertSame( array(), $colors_of( "/wp/v2/moodboard-links/$bare" ) );
	}

	/**
	 * A color of a search, its hex code, finds the blocks whose image has it, a link by the image of its page, beside the
	 * words of the search; a text has none.
	 *
	 * @return void
	 */
	public function test_a_search_finds_the_blocks_of_a_color(): void {
		$red   = $this->add_image( '#d02020', '#d02020' );
		$both  = $this->add_image( '#c81c1c', '#2040c0' );
		$green = $this->add_image( '#20a040', '#20a040' );
		$link  = $this->request( 'POST', '/wp/v2/moodboard-links', array( 'title' => 'Une page rouge' ) )->get_data()['id'];

		$this->add_text( 'Un texte #d02020.' );
		set_post_thumbnail( $link, $green );
		wp_update_post(
			array(
				'ID'         => $both,
				'post_title' => 'Drapeau',
			)
		);

		$found = fn( string $route, string $search, array $args = array() ): array => array_column( $this->request( 'GET', $route, array( 'search' => $search ) + $args )->get_data(), 'id' );
		$block = array( 'moodboard_block' => 1 );

		$this->assertEqualsCanonicalizing( array( $red, $both ), $found( '/wp/v2/media', '#D02020', $block ) );
		$this->assertSame( array( $both ), $found( '/wp/v2/media', '#d02020 drapeau', $block ) );
		$this->assertSame( array( $both ), $found( '/wp/v2/media', '#d02020 #2040c0', $block ) );
		$this->assertSame( array( $link ), $found( '/wp/v2/moodboard-links', '#20a040' ) );
		$this->assertSame( array(), $found( '/wp/v2/moodboard-links', '#d02020' ) );
		$this->assertSame( array(), $found( '/wp/v2/moodboard-texts', '#d02020' ) );
	}

	/**
	 * An image is like those of the same colors, though they say nothing.
	 *
	 * @return void
	 */
	public function test_an_image_is_like_those_of_its_colors(): void {
		$red   = $this->add_image( '#d02020', '#d02020' );
		$other = $this->add_image( '#c81c1c', '#d02020' );
		$green = $this->add_image( '#20a040', '#20a040' );

		$found = $this->similar( 'media', $red );

		$this->assertSame( array( "media-$other" ), $found );
		$this->assertNotContains( "media-$green", $found );
	}

	/**
	 * A curator compares their own blocks only.
	 *
	 * @return void
	 */
	public function test_a_curator_compares_their_own_blocks_only(): void {
		$text = $this->add_text( 'Veste en cuir.' );

		$this->as_user( 'moodboard_curator' );

		$this->assertContains( $this->request( 'GET', "/moodboard/v1/similar/text/$text" )->get_status(), array( 401, 403 ) );
		$this->assertContains( $this->request( 'GET', "/moodboard/v1/similar/link/$text" )->get_status(), array( 401, 403 ) );
	}
}
