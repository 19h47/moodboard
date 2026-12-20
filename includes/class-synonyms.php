<?php
/**
 * The synonyms of the words of a search.
 *
 * @link       https://github.com/19h47/moodboard
 * @since      1.0.0
 *
 * @package    Moodboard
 * @subpackage Moodboard/includes
 */

namespace Moodboard;

/**
 * Gives the words a word of a search finds too: those that say the same, in French or in English, and the kinds of
 * what it says, the shades of a color, the woods of wood. A word is found in part, as a search finds it: each is
 * written singular, which finds its plural, and at least four letters long, as a shorter one is in too many words.
 *
 * @since      1.0.0
 * @package    Moodboard
 * @subpackage Moodboard/includes
 * @author     Jérémy Levron <jeremylevron@19h47.fr>
 */
class Synonyms {

	/**
	 * Words that say the same: each finds the others.
	 *
	 * @var list<list<string>>
	 */
	public const array SAME = array(
		// Colors.
		array( 'marron', 'brun', 'brown' ),
		array( 'blanc', 'white' ),
		array( 'noir', 'black' ),
		array( 'gris', 'grey', 'gray' ),
		array( 'bleu', 'blue' ),
		array( 'jaune', 'yellow' ),
		array( 'rose', 'pink' ),
		array( 'violet', 'purple' ),
		array( 'doré', 'gold' ),
		array( 'argent', 'silver' ),

		// Materials.
		array( 'cuir', 'leather' ),
		array( 'daim', 'suede' ),
		array( 'laine', 'wool' ),
		array( 'soie', 'silk' ),
		array( 'coton', 'cotton' ),
		array( 'velours', 'velvet' ),
		array( 'maille', 'tricot', 'knit' ),
		array( 'béton', 'concrete' ),
		array( 'bois', 'wood' ),
		array( 'verre', 'glass' ),
		array( 'acier', 'steel' ),
		array( 'plastique', 'plastic' ),
		array( 'céramique', 'ceramic' ),
		array( 'poterie', 'pottery' ),
		array( 'papier', 'paper' ),

		// Clothes.
		array( 'veste', 'blouson', 'veston', 'jacket' ),
		array( 'manteau', 'pardessus', 'coat' ),
		array( 'pantalon', 'trousers', 'pants' ),
		array( 'jupe', 'skirt' ),
		array( 'robe', 'dress' ),
		array( 'chemise', 'shirt' ),
		array( 'pull', 'pullover', 'chandail', 'sweater' ),
		array( 'chaussure', 'soulier', 'shoe' ),
		array( 'botte', 'boot' ),
		array( 'basket', 'sneaker' ),
		array( 'lunette', 'glasses' ),
		array( 'bijou', 'jewelry', 'jewellery' ),
		array( 'ceinture', 'belt' ),
		array( 'écharpe', 'foulard', 'scarf' ),

		// Furniture and objects.
		array( 'mobilier', 'furniture' ),
		array( 'chaise', 'chair' ),
		array( 'fauteuil', 'armchair' ),
		array( 'canapé', 'divan', 'sofa' ),
		array( 'tabouret', 'stool' ),
		array( 'étagère', 'rayonnage', 'shelf' ),
		array( 'lampe', 'luminaire', 'lamp', 'lighting' ),
		array( 'bureau', 'desk' ),
		array( 'théière', 'teapot' ),
		array( 'ordinateur', 'computer' ),
		array( 'clavier', 'keyboard' ),
		array( 'casque', 'headphone' ),
		array( 'voiture', 'automobile' ),
		array( 'moto', 'motorcycle' ),
		array( 'vélo', 'bicyclette', 'bicycle', 'bike' ),
		array( 'livre', 'book' ),
		array( 'magazine', 'revue' ),
		array( 'carnet', 'notebook' ),

		// Architecture and places.
		array( 'maison', 'demeure', 'house' ),
		array( 'immeuble', 'bâtiment', 'édifice', 'building' ),
		array( 'gratte-ciel', 'skyscraper' ),
		array( 'escalier', 'stair' ),
		array( 'fenêtre', 'window' ),
		array( 'intérieur', 'interior' ),
		array( 'ville', 'cité', 'city' ),
		array( 'jardin', 'garden' ),
		array( 'église', 'chapelle', 'church' ),
		array( 'pont', 'bridge' ),

		// Nature.
		array( 'fleur', 'flower' ),
		array( 'forêt', 'forest' ),
		array( 'montagne', 'mountain' ),
		array( 'plage', 'beach' ),
		array( 'neige', 'snow' ),
		array( 'nuage', 'cloud' ),
		array( 'rocher', 'rock' ),
		array( 'nuit', 'nocturne', 'night' ),

		// Arts and styles.
		array( 'typographie', 'typo', 'lettrage', 'typography', 'typeface', 'lettering' ),
		array( 'affiche', 'poster' ),
		array( 'photo', 'photographie', 'photography' ),
		array( 'peinture', 'tableau', 'painting' ),
		array( 'dessin', 'croquis', 'drawing', 'sketch' ),
		array( 'gravure', 'estampe', 'engraving' ),
		array( 'minimal', 'minimaliste', 'minimalisme', 'épuré', 'dépouillé', 'minimalist', 'minimalism' ),
		array( 'brutalisme', 'brutaliste', 'brutalism', 'brutalist' ),
		array( 'modernisme', 'moderniste', 'modernism', 'modernist' ),
		array( 'futurisme', 'futuriste', 'futurist', 'futuristic' ),
		array( 'rétro', 'vintage' ),
		array( 'sombre', 'obscur', 'dark' ),
		array( 'japon', 'japonais', 'japan', 'japanese' ),
		array( 'italie', 'italien', 'italy', 'italian' ),
		array( 'suisse', 'swiss' ),
	);

	/**
	 * Words that say a kind of what a word says, by that word: it finds them, and what says the same as them, but they
	 * do not find it. A word without its own synonyms can find one more, such as a watch for a montre, which shows too.
	 *
	 * @var array<string,list<string>>
	 */
	public const array KINDS = array(
		// Shades of colors.
		'marron'       => array( 'chocolat', 'cognac', 'caramel', 'camel', 'châtaigne', 'noisette', 'taupe', 'havane' ),
		'blanc'        => array( 'crème', 'ivoire', 'écru' ),
		'gris'         => array( 'anthracite', 'ardoise', 'charcoal' ),
		'rouge'        => array( 'bordeaux', 'carmin', 'vermillon', 'écarlate', 'grenat', 'cerise', 'pourpre', 'rubis' ),
		'bleu'         => array( 'marine', 'cobalt', 'indigo', 'turquoise', 'azur', 'cyan', 'outremer' ),
		'vert'         => array( 'olive', 'kaki', 'émeraude', 'sauge', 'menthe', 'sapin', 'jade', 'green' ),
		'jaune'        => array( 'moutarde', 'citron', 'safran' ),
		'orange'       => array( 'rouille', 'corail', 'mandarine', 'terracotta' ),
		'rose'         => array( 'fuchsia', 'poudré', 'saumon', 'framboise' ),
		'violet'       => array( 'mauve', 'lilas', 'prune', 'lavande', 'aubergine' ),
		'beige'        => array( 'sable', 'écru', 'camel', 'taupe' ),

		// Kinds of materials.
		'métal'        => array( 'acier', 'inox', 'aluminium', 'laiton', 'cuivre', 'bronze', 'chrome' ),
		'bois'         => array( 'chêne', 'noyer', 'teck', 'frêne', 'hêtre', 'ronce', 'acajou', 'palissandre', 'bambou' ),
		'pierre'       => array( 'marbre', 'granit', 'travertin' ),
		'plastique'    => array( 'plexiglas', 'acrylique', 'résine', 'vinyle' ),
		'céramique'    => array( 'faïence', 'porcelaine', 'poterie' ),

		// Kinds of clothes.
		'manteau'      => array( 'trench', 'parka', 'caban', 'imperméable', 'duffle' ),
		'veste'        => array( 'blazer', 'bomber', 'perfecto' ),
		'chaussure'    => array( 'botte', 'bottine', 'basket', 'mocassin', 'escarpin', 'sandale' ),
		'botte'        => array( 'bottine', 'cuissarde' ),
		'sac'          => array( 'pochette', 'cabas', 'besace', 'handbag', 'clutch' ),
		'bijou'        => array( 'bague', 'collier', 'bracelet', 'pendentif' ),
		'chapeau'      => array( 'casquette', 'bonnet', 'béret' ),
		'costume'      => array( 'tailleur', 'smoking' ),
		'montre'       => array( 'watch' ),

		// Kinds of furniture and objects.
		'mobilier'     => array( 'chaise', 'fauteuil', 'canapé', 'tabouret', 'étagère', 'commode', 'banquette', 'armoire', 'buffet' ),
		'lampe'        => array( 'lampadaire' ),
		'informatique' => array( 'ordinateur', 'clavier', 'disquette' ),

		// Kinds of places and of nature.
		'maison'       => array( 'chalet', 'cabane' ),
		'immeuble'     => array( 'gratte-ciel' ),
		'fleur'        => array( 'coquelicot', 'tulipe', 'pivoine', 'orchidée' ),
	);

	/**
	 * Fewest letters of a word found: a shorter one is in too many words.
	 *
	 * @var int
	 */
	public const int SHORTEST = 4;

	/**
	 * The words a word finds, by its letters without accents.
	 *
	 * @var array<string,list<string>>|null
	 */
	private static ?array $found = null;

	/**
	 * What each word of synonyms says, by its letters without accents.
	 *
	 * @var array<string,list<string>>|null
	 */
	private static ?array $meanings = null;

	/**
	 * The words a word of a search finds too, but itself: those that say the same, the kinds of what it says and those
	 * that say the same as them. A word in the plural finds those of its singular. None for a word of no synonym.
	 *
	 * @param string $word The word.
	 * @return list<string>
	 */
	public static function of( string $word ): array {
		$found   = self::$found ??= self::found();
		$letters = self::letters( $word );
		$single  = (string) preg_replace( '/(?<=\p{L}{3})[sx]$/u', '', $letters );

		$words = $found[ $letters ] ?? $found[ $single ] ?? array();

		return array_values( array_filter( $words, static fn( string $other ): bool => self::letters( $other ) !== $letters ) );
	}

	/**
	 * What a word says, as the words of two blocks are compared: the first of the words that say the same, then that of
	 * what it is a kind of; singular, in lowercase, without accents. The word itself, so, for a word of no synonym.
	 *
	 * @param string $word The word.
	 * @return list<string>
	 */
	public static function meanings( string $word ): array {
		$meanings = self::$meanings ??= self::meanings_of_all();
		$letters  = self::letters( $word );
		$single   = (string) preg_replace( '/(?<=\p{L}{3})[sx]$/u', '', $letters );

		return $meanings[ $letters ] ?? $meanings[ $single ] ?? array( $single );
	}

	/**
	 * What each word of synonyms says, by its letters without accents: the first of the words that say the same, then
	 * that of what it is a kind of.
	 *
	 * @return array<string,list<string>>
	 */
	private static function meanings_of_all(): array {
		$first = array();

		foreach ( self::SAME as $words ) {
			foreach ( $words as $word ) {
				$first[ self::letters( $word ) ] = self::letters( $words[0] );
			}
		}

		$meanings = array_map( static fn( string $meaning ): array => array( $meaning ), $first );

		foreach ( self::KINDS as $whole => $kinds ) {
			$whole = $first[ self::letters( (string) $whole ) ] ?? self::letters( (string) $whole );

			foreach ( $kinds as $kind ) {
				$letters = self::letters( $kind );

				$meanings[ $letters ] = array_values( array_unique( array( ...( $meanings[ $letters ] ?? array( $letters ) ), $whole ) ) );
			}
		}

		return $meanings;
	}

	/**
	 * A word in lowercase, without its accents, as a search finds it.
	 *
	 * @param string $word The word.
	 * @return string
	 */
	private static function letters( string $word ): string {
		return remove_accents( mb_strtolower( $word ) );
	}

	/**
	 * The words each word finds, by its letters without accents: those that say the same, then the kinds of what they
	 * say, and those that say the same as these.
	 *
	 * @return array<string,list<string>>
	 */
	private static function found(): array {
		$same = array();

		foreach ( self::SAME as $words ) {
			foreach ( $words as $word ) {
				$same[ self::letters( $word ) ] = $words;
			}
		}

		$found = array();

		foreach ( array_keys( $same + self::KINDS ) as $word ) {
			$letters = self::letters( (string) $word );
			$words   = $same[ $letters ] ?? array( (string) $word );

			foreach ( $words as $one ) {
				foreach ( self::KINDS[ $one ] ?? array() as $kind ) {
					array_push( $words, ...( $same[ self::letters( $kind ) ] ?? array( $kind ) ) );
				}
			}

			$found[ $letters ] = array_values( array_unique( $words ) );
		}

		return $found;
	}
}
