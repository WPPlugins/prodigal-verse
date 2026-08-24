<?php
/**
 * Human reference -> OSIS normalization (FR-2.1..2.5, Appendix B).
 *
 * Pure PHP, no WordPress dependencies — unit-testable in isolation.
 * Every consumer (shortcode, autolinker, REST preview) goes through
 * parse(); nothing else in the plugin interprets reference syntax.
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parses "John 3:16; Rom 5:8" style references into normalized passages.
 */
class Prodigal_Verse_Reference_Parser {

	/**
	 * Strict allowlist for the whole ref attribute (FR-2.2, NFR-3.2).
	 * Letters, digits, spaces, and . : ; , - – — only. Anything else
	 * (markup, quotes, entities) is rejected before any further work.
	 */
	const ALLOWED = '/\A[\p{L}\d .:;\x{2013}\x{2014}-]{1,200}\z/u';

	/**
	 * One reference: book part, chapter, optional :verse[-end].
	 * Book part = optional 1..3/roman/ordinal prefix + alphabetic body
	 * (may contain spaces/periods, e.g. "Song of Solomon", "1 Cor.").
	 */
	const REF = '/\A\s*(?<book>(?:(?:[1-3]|i{1,3}|first|second|third)\s*)?\p{L}[\p{L} .]*?)\s*\.?\s+(?<c>\d{1,3})(?:\s*:\s*(?<v1>\d{1,3}))?(?:\s*[-\x{2013}\x{2014}]\s*(?<v2>\d{1,3}))?\s*\z/iu';

	/** @var array<string,array> osis => [display, slug, chapters, aliases] */
	private $books;

	/** @var array<string,string> standalone alias => osis */
	private $alias_map = array();

	/** @var array<string,array<int,string>> numbered body alias => [n => osis] */
	private $numbered_map;

	/**
	 * Constructor.
	 *
	 * @param ?array $book_table Book table override for tests.
	 */
	public function __construct( ?array $book_table = null ) {
		$this->books = null !== $book_table ? $book_table : require __DIR__ . '/book-table.php';

		foreach ( $this->books as $osis => $row ) {
			foreach ( $row[3] as $alias ) {
				$this->alias_map[ $alias ] = $osis;
			}
		}

		$numbered           = array(
			'samuel'        => array(
				1 => '1Sam',
				2 => '2Sam',
			),
			'kings'         => array(
				1 => '1Kgs',
				2 => '2Kgs',
			),
			'chronicles'    => array(
				1 => '1Chr',
				2 => '2Chr',
			),
			'corinthians'   => array(
				1 => '1Cor',
				2 => '2Cor',
			),
			'thessalonians' => array(
				1 => '1Thess',
				2 => '2Thess',
			),
			'timothy'       => array(
				1 => '1Tim',
				2 => '2Tim',
			),
			'peter'         => array(
				1 => '1Pet',
				2 => '2Pet',
			),
			'john'          => array(
				1 => '1John',
				2 => '2John',
				3 => '3John',
			),
		);
		$short              = array(
			'samuel'        => array( 'sam', 'sa', 'sm' ),
			'kings'         => array( 'kgs', 'kin', 'kg', 'ki' ),
			'chronicles'    => array( 'chron', 'chr', 'ch' ),
			'corinthians'   => array( 'cor', 'co' ),
			'thessalonians' => array( 'thess', 'thes', 'th' ),
			'timothy'       => array( 'tim', 'ti' ),
			'peter'         => array( 'pet', 'pe', 'pt' ),
			'john'          => array( 'joh', 'jhn', 'jn' ),
		);
		$this->numbered_map = $numbered;
		foreach ( $short as $body => $aliases ) {
			foreach ( $aliases as $alias ) {
				$this->numbered_map[ $alias ] = $numbered[ $body ];
			}
		}
	}

	/**
	 * Parse a full ref attribute, possibly multiple refs joined by ";".
	 *
	 * @param string $input Raw ref attribute value.
	 * @return array|null List of passage arrays, or null on any failure
	 *                    (FR-2.3: all-or-nothing; a bad segment fails
	 *                    the whole attribute).
	 */
	public function parse( $input ) {
		if ( ! is_string( $input ) || ! preg_match( self::ALLOWED, $input ) ) {
			return null;
		}
		$refs = array();
		foreach ( explode( ';', $input ) as $segment ) {
			if ( '' === trim( $segment ) ) {
				return null;
			}
			$ref = $this->parse_single( $segment );
			if ( null === $ref ) {
				return null;
			}
			$refs[] = $ref;
		}
		return $refs ? $refs : null;
	}

	/**
	 * Parse one reference ("John 3:16-18").
	 *
	 * @param string $segment Single reference string.
	 * @return array|null {osis, book, chapter, verse_start, verse_end, display}.
	 */
	public function parse_single( $segment ) {
		if ( ! preg_match( self::REF, $segment, $m ) ) {
			return null;
		}
		$osis_book = $this->resolve_book( $m['book'] );
		if ( null === $osis_book ) {
			return null;
		}

		$row     = $this->books[ $osis_book ];
		$chapter = (int) $m['c'];
		$v1      = isset( $m['v1'] ) && '' !== $m['v1'] ? (int) $m['v1'] : null;
		$v2      = isset( $m['v2'] ) && '' !== $m['v2'] ? (int) $m['v2'] : null;

		// Single-chapter books: "Philemon 6" cites verse 6 of chapter 1,
		// "Philemon 6-7" and "Jude 1-3" are verse ranges. "Philemon 1:6"
		// also works. Bare "Jude 1" stays a whole-chapter reference.
		if ( 1 === $row[2] && null === $v1 && ( 1 !== $chapter || null !== $v2 ) ) {
			$v1      = $chapter;
			$chapter = 1;
		}

		if ( 0 === $chapter || 0 === $v1 || 0 === $v2 ) {
			return null;
		}
		if ( null !== $v2 && ( null === $v1 || $v2 <= $v1 ) ) {
			// Range without a start ("John 3-4" — a chapter range we do
			// not support), backwards, or empty.
			return null;
		}

		return array(
			'osis'        => $this->osis_id( $osis_book, $chapter, $v1, $v2 ),
			'book'        => $osis_book,
			'chapter'     => $chapter,
			'verse_start' => $v1,
			'verse_end'   => $v2,
			'display'     => $this->display( $row[0], $chapter, $v1, $v2, 1 === $row[2] ),
		);
	}

	/**
	 * Resolve a book token ("1 Cor.", "I Corinthians", "psalms") to OSIS.
	 *
	 * @param string $token Book part of a reference.
	 * @return string|null OSIS book ID.
	 */
	public function resolve_book( $token ) {
		$token = strtolower( trim( $token ) );
		$token = rtrim( $token, '.' );
		$token = preg_replace( '/\s+/', ' ', $token );

		// Standalone names first — otherwise "Isaiah" would be read as
		// the roman prefix "I" plus a book called "saiah".
		if ( isset( $this->alias_map[ $token ] ) ) {
			return $this->alias_map[ $token ];
		}

		// Split off a numbered-book prefix: "1", "I".."III", "First"...
		$n = 0;
		if ( preg_match( '/\A([1-3]|i{1,3}|first|second|third)\s*(?=\p{L})(.+)\z/iu', $token, $m ) ) {
			$map    = array(
				'i'      => 1,
				'ii'     => 2,
				'iii'    => 3,
				'first'  => 1,
				'second' => 2,
				'third'  => 3,
			);
			$prefix = strtolower( $m[1] );
			$n      = isset( $map[ $prefix ] ) ? $map[ $prefix ] : (int) $prefix;
			$body   = trim( $m[2], ' .' );
			// "1 Jn", "1Cor", "First John" — numbered bodies only.
			if ( isset( $this->numbered_map[ $body ][ $n ] ) ) {
				return $this->numbered_map[ $body ][ $n ];
			}
			return null;
		}

		return null;
	}

	/**
	 * Book table row for consumers (renderer needs display/slug).
	 *
	 * @param string $osis_book OSIS book ID.
	 * @return array|null [display, slug, chapters, aliases].
	 */
	public function book_row( $osis_book ) {
		return isset( $this->books[ $osis_book ] ) ? $this->books[ $osis_book ] : null;
	}

	/**
	 * The alias alternation used by the autolinker prefilter (FR-3.15).
	 *
	 * @return string[] Every book token the parser understands.
	 */
	public function all_aliases() {
		$aliases = array_keys( $this->alias_map );
		foreach ( $this->numbered_map as $body => $forms ) {
			$aliases[] = $body;
		}
		return array_unique( $aliases );
	}

	/**
	 * Osis id.
	 *
	 * @param mixed $book OSIS book ID.
	 * @param mixed $chapter Chapter number.
	 * @param mixed $v1 Start verse, or null.
	 * @param mixed $v2 End verse, or null.
	 */
	private function osis_id( $book, $chapter, $v1, $v2 ) {
		if ( null === $v1 ) {
			return sprintf( '%s.%d', $book, $chapter );
		}
		if ( null === $v2 ) {
			return sprintf( '%s.%d.%d', $book, $chapter, $v1 );
		}
		return sprintf( '%1$s.%2$d.%3$d-%1$s.%2$d.%4$d', $book, $chapter, $v1, $v2 );
	}

	/**
	 * Display.
	 *
	 * @param mixed $name Book display name.
	 * @param mixed $chapter Chapter number.
	 * @param mixed $v1 Start verse, or null.
	 * @param mixed $v2 End verse, or null.
	 * @param mixed $single_chapter Whether the book has one chapter.
	 */
	private function display( $name, $chapter, $v1, $v2, $single_chapter ) {
		if ( null === $v1 ) {
			return sprintf( '%s %d', $name, $chapter );
		}
		$verses = null === $v2 ? (string) $v1 : sprintf( '%d-%d', $v1, $v2 );
		if ( $single_chapter ) {
			return sprintf( '%s %s', $name, $verses );
		}
		return sprintf( '%s %d:%s', $name, $chapter, $verses );
	}
}
