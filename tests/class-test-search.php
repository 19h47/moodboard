<?php
/**
 * Tests of the search of the blocks.
 *
 * @package Moodboard
 */

namespace Moodboard\Tests;

use WP_REST_Response;

/**
 * A search finds a block by each of its words, in its title, its text, who made it or the alternative text of an image;
 * a word typed wrong is taken for the closest word of the blocks of the curator.
 */
class Test_Search extends TestCase {

	/**
	 * Add an image that is a block, with its file, its title and its alternative text.
	 *
	 * @param string $title Its title.
	 * @param string $alt   Its alternative text.
	 * @return int Its ID.
	 */
	private function add_image( string $title, string $alt ): int {
		$media_id = $this->add_media();

		wp_update_post(
			array(
				'ID'         => $media_id,
				'post_title' => $title,
			)
		);
		// A media has a file, which core searches too: none is no match for a word excluded.
		update_post_meta( $media_id, '_wp_attached_file', "2026/11/image-$media_id.png" );
		update_post_meta( $media_id, '_wp_attachment_image_alt', $alt );

		return $media_id;
	}

	/**
	 * The media that are blocks a search finds.
	 *
	 * @param string $search The search.
	 * @return WP_REST_Response
	 */
	private function search( string $search ): WP_REST_Response {
		return $this->request(
			'GET',
			'/wp/v2/media',
			array(
				'moodboard_block' => true,
				'search'          => $search,
			)
		);
	}

	/**
	 * The IDs of the media that are blocks a search finds.
	 *
	 * @param string $search The search.
	 * @return int[]
	 */
	private function found( string $search ): array {
		return array_column( $this->search( $search )->get_data(), 'id' );
	}

	/**
	 * The search a response says it corrected, null for none.
	 *
	 * @param string $search The search.
	 * @return string|null
	 */
	private function corrected( string $search ): ?string {
		$header = $this->search( $search )->get_headers()['X-Moodboard-Search'] ?? null;

		return null === $header ? null : rawurldecode( $header );
	}

	/**
	 * A search finds an image by its alternative text, which its title, named after its file, does not say: each word
	 * in any of them, in any order, and none of a word excluded.
	 *
	 * @return void
	 */
	public function test_a_search_finds_an_image_by_its_alternative_text(): void {
		$tram  = $this->add_image( 'Toronto, 1975', 'Tramway rouge sous la neige, la nuit.' );
		$train = $this->add_image( 'image', 'Train rouge dans la brume.' );

		$this->assertSame( array( $tram ), $this->found( 'tramway' ) );
		$this->assertSame( array( $tram ), $this->found( 'neige tramway' ) );
		$this->assertSame( array( $tram ), $this->found( 'toronto tramway' ) );
		$this->assertSame( array( $train ), $this->found( 'rouge -tramway' ) );
		$this->assertEqualsCanonicalizing( array( $tram, $train ), $this->found( 'rouge' ) );
	}

	/**
	 * A search finds a link by the alternative text of its image, and takes its words for those it corrects to.
	 *
	 * @return void
	 */
	public function test_a_search_finds_a_link_by_the_alternative_text_of_its_image(): void {
		$link  = $this->request( 'POST', '/wp/v2/moodboard-links', array( 'title' => 'Image posted on Tumblr' ) )->get_data()['id'];
		$image = self::factory()->attachment->create(
			array(
				'post_author' => get_current_user_id(),
				'post_parent' => $link,
			)
		);

		update_post_meta( $link, '_thumbnail_id', $image );
		update_post_meta( $image, '_wp_attachment_image_alt', 'Veste en cuir noir aux manches immenses.' );

		$found = fn( string $search ): array => array_column(
			$this->request( 'GET', '/wp/v2/moodboard-links', array( 'search' => $search ) )->get_data(),
			'id'
		);

		$this->assertSame( array( $link ), $found( 'veste' ) );
		$this->assertSame( array( $link ), $found( 'tumblr manches' ) );
		$this->assertSame( array(), $found( 'tumblr -veste' ) );
		$this->assertSame( array( $link ), $found( 'mamches' ) );
	}

	/**
	 * A word typed wrong, in no block, is taken for the closest word of the blocks, as written, which the response says.
	 *
	 * @return void
	 */
	public function test_a_word_typed_wrong_is_taken_for_the_closest(): void {
		$tram  = $this->add_image( 'image', 'Tramway rouge sous la neige, la nuit.' );
		$tower = $this->add_image( 'image', 'Tour de béton dans la brume.' );

		$this->assertSame( array( $tram ), $this->found( 'tramwya' ) );
		$this->assertSame( 'tramway', $this->corrected( 'tramwya' ) );
		$this->assertSame( array( $tower ), $this->found( 'betno' ) );
		$this->assertSame( 'béton', $this->corrected( 'betno' ) );
		$this->assertSame( 'rouge tramway', $this->corrected( 'rouge tramwya' ) );
	}

	/**
	 * A word a block has, even in part or without its accents, a short word and a word too far from any stay as typed.
	 *
	 * @return void
	 */
	public function test_a_word_found_short_or_far_stays(): void {
		$this->add_image( 'image', 'Banquette en métal perforé.' );

		$this->assertNull( $this->corrected( 'metal' ) );
		$this->assertNull( $this->corrected( 'perfo' ) );
		$this->assertNull( $this->corrected( 'mtl' ) );
		$this->assertNull( $this->corrected( 'zeppelin' ) );
		$this->assertSame( array(), $this->found( 'zeppelin' ) );
	}

	/**
	 * A word of the blocks of another curator is never the one a search takes, nor says.
	 *
	 * @return void
	 */
	public function test_a_search_takes_no_word_of_another_curator(): void {
		$this->add_image( 'image', 'Zeppelin au-dessus de la ville.' );

		$this->as_user( 'moodboard_curator' );

		$this->assertNull( $this->corrected( 'zepelin' ) );
	}

	/**
	 * The words a search corrects to, kept from one search to the next, follow the blocks as they change: a title, an
	 * alternative text, a block added or deleted.
	 *
	 * @return void
	 */
	public function test_the_words_follow_the_blocks(): void {
		$image = $this->add_image( 'Tour de béton', 'Dans la brume.' );

		$this->assertSame( 'béton', $this->corrected( 'betno' ) );

		wp_update_post(
			array(
				'ID'         => $image,
				'post_title' => 'Mur de brique',
			)
		);

		$this->assertNull( $this->corrected( 'betno' ) );
		$this->assertSame( 'brique', $this->corrected( 'briqeu' ) );

		update_post_meta( $image, '_wp_attachment_image_alt', 'Sous la neige.' );

		$this->assertSame( 'neige', $this->corrected( 'neieg' ) );

		$other = $this->add_image( 'Zeppelin', 'Au-dessus de la ville.' );

		$this->assertSame( 'zeppelin', $this->corrected( 'zepelin' ) );

		wp_delete_attachment( $other, true );

		$this->assertNull( $this->corrected( 'zepelin' ) );
	}

	/**
	 * A search finds a block by a word that says the same as one of its words, in French or in English, or by a word of
	 * which one of its words says a kind, but not the other way round; each word, or one of its synonyms, still in it,
	 * and a word excluded excludes its synonyms too.
	 *
	 * @return void
	 */
	public function test_a_search_finds_a_block_by_a_synonym(): void {
		$skirt  = $this->add_image( 'image', 'Mini-jupe en cuir marron, sur un parking.' );
		$trench = $this->add_image( 'image', 'Long trench en cuir chocolat.' );
		$chair  = $this->add_image( 'image', 'Chaise en bois noir.' );

		$this->assertSame( array( $skirt ), $this->found( 'brun parking' ) );
		$this->assertSame( array( $skirt ), $this->found( 'skirt' ) );
		$this->assertSame( array( $skirt ), $this->found( 'jupes' ) );
		$this->assertEqualsCanonicalizing( array( $skirt, $trench ), $this->found( 'leather' ) );
		$this->assertEqualsCanonicalizing( array( $skirt, $trench ), $this->found( 'brown' ) );
		$this->assertSame( array( $trench ), $this->found( 'manteau' ) );
		$this->assertSame( array( $trench ), $this->found( 'chocolat' ) );
		$this->assertSame( array(), $this->found( 'cuir -brown' ) );
		$this->assertSame( array( $chair ), $this->found( 'wood -leather' ) );
		$this->assertSame( array(), $this->found( 'skirt zeppelin' ) );
	}

	/**
	 * A word of synonyms in no block is not taken for the closest word of the blocks: its synonyms are searched.
	 *
	 * @return void
	 */
	public function test_a_word_of_synonyms_stays(): void {
		$concrete = $this->add_image( 'image', 'Béton brut, sous la pluie.' );
		$skirt    = $this->add_image( 'image', 'Jupe marron.' );

		$this->assertNull( $this->corrected( 'brun' ) );
		$this->assertSame( array( $skirt ), $this->found( 'brun' ) );
		$this->assertSame( array( $concrete ), $this->found( 'concrete' ) );
	}
}
