<?php
/**
 * Tests of the synonyms of the words of a search.
 *
 * @package Moodboard
 */

namespace Moodboard\Tests;

use Moodboard\Synonyms;

/**
 * Each word of the synonyms is long enough to be searched in part, and says the same as the words of one list only.
 */
class Test_Synonyms extends TestCase {

	/**
	 * Every word found has at least four letters: a shorter one is in too many words.
	 *
	 * @return void
	 */
	public function test_every_word_is_long_enough(): void {
		$words = array_merge( ...Synonyms::SAME, ...array_values( Synonyms::KINDS ) );

		foreach ( $words as $word ) {
			$this->assertGreaterThanOrEqual( Synonyms::SHORTEST, mb_strlen( $word ), $word );
		}
	}

	/**
	 * A word says the same as the words of one list only, whatever its accents.
	 *
	 * @return void
	 */
	public function test_a_word_is_in_one_list_of_the_same(): void {
		$words = array_map( static fn( string $word ): string => remove_accents( mb_strtolower( $word ) ), array_merge( ...Synonyms::SAME ) );

		$this->assertSame( array(), array_values( array_unique( array_diff_assoc( $words, array_unique( $words ) ) ) ) );
	}

	/**
	 * A word finds those that say the same and the kinds of what it says, but not itself; a kind does not find the word
	 * it is a kind of; a word in the plural or with its accents dropped finds those of the word; another, none.
	 *
	 * @return void
	 */
	public function test_a_word_finds_its_synonyms(): void {
		$this->assertEqualsCanonicalizing( array( 'brun', 'brown', 'chocolat', 'cognac', 'caramel', 'camel', 'châtaigne', 'noisette', 'taupe', 'havane' ), Synonyms::of( 'Marron' ) );
		$this->assertContains( 'bottine', Synonyms::of( 'chaussure' ) );
		$this->assertContains( 'boot', Synonyms::of( 'chaussure' ) );
		$this->assertContains( 'chair', Synonyms::of( 'mobilier' ) );
		$this->assertSame( array(), Synonyms::of( 'chocolat' ) );
		$this->assertContains( 'chaussure', Synonyms::of( 'chaussures' ) );
		$this->assertContains( 'concrete', Synonyms::of( 'beton' ) );
		$this->assertSame( array( 'watch' ), Synonyms::of( 'montre' ) );
		$this->assertSame( array(), Synonyms::of( 'zeppelin' ) );
	}
}
