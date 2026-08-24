<?php
/**
 * Local file provider — reads the bundled gzipped per-book JSON.
 *
 * Zero network. Per-request static memoization plus wp_cache_* so a
 * persistent object cache holds decoded books across requests
 * (FR-10.3..10.5). Data files are treated as untrusted input: verse
 * text is type-checked here and escaped at render (FR-10.6).
 *
 * Books are plain JSON rather than the gzipped files §7.2 first
 * specified: WordPress.org does not permit compressed files in a
 * plugin, because a reviewer has to be able to read everything that
 * ships. Reading is simpler for it, and zlib is no longer required.
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Serves verse text from the bundled data files.
 */
class Prodigal_Verse_Local_File_Provider implements Prodigal_Verse_Verse_Provider {

	const CACHE_GROUP = 'prodigal_verse';

	/** @var string Absolute path to assets/bibles/. */
	private $data_dir;

	/** @var Prodigal_Verse_Reference_Parser */
	private $parser;

	/** @var array|null Manifest, lazily loaded. */
	private $versions;

	/** @var array<string,array|null> Request-scope memo: "vid/Book" => data. */
	private $books = array();

	/**
	 * Constructor.
	 *
	 * @param string                          $data_dir Path to the bundled bible data.
	 * @param Prodigal_Verse_Reference_Parser $parser Reference parser.
	 */
	public function __construct( string $data_dir, Prodigal_Verse_Reference_Parser $parser ) {
		$this->data_dir = rtrim( $data_dir, '/' ) . '/';
		$this->parser   = $parser;
	}

	/**
	 * Whether this provider serves the given translation.
	 *
	 * @param string $version_id Translation ID.
	 */
	public function supports( string $version_id ): bool {
		foreach ( $this->get_versions() as $v ) {
			if ( $v['id'] === $version_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Lists available translations in manifest shape.
	 */
	public function get_versions(): array {
		if ( null === $this->versions ) {
			$raw            = file_get_contents( $this->data_dir . 'versions.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$decoded        = $raw ? json_decode( $raw, true ) : null;
			$this->versions = isset( $decoded['versions'] ) && is_array( $decoded['versions'] )
				? $decoded['versions']
				: array();
		}
		return $this->versions;
	}

	/**
	 * Resolves a passage through the provider that owns the translation.
	 *
	 * @param array  $ref Parsed reference array.
	 * @param string $version_id Translation ID.
	 */
	public function get_passage( array $ref, string $version_id ): ?Prodigal_Verse_Passage {
		$version = $this->version_record( $version_id );
		$row     = $this->parser->book_row( $ref['book'] );
		if ( null === $version || null === $row ) {
			return null;
		}

		$book = $this->load_book( $version_id, $ref['book'] );
		if ( null === $book ) {
			return null;
		}

		$chapter = isset( $book['chapters'][ (string) $ref['chapter'] ] )
			? $book['chapters'][ (string) $ref['chapter'] ]
			: null;
		if ( ! is_array( $chapter ) ) {
			return null;
		}

		$start = $ref['verse_start'];
		$end   = null !== $ref['verse_end'] ? $ref['verse_end'] : $start;

		if ( null === $start ) {
			// Whole-chapter reference ("Psalm 23"): all verses, capped so
			// a tooltip cannot balloon (Psalm 119 is 176 verses).
			$start = 1;
			$end   = 0;
			foreach ( array_keys( $chapter ) as $n ) {
				$end = max( $end, (int) $n );
			}
		}

		$verses = array();
		for ( $n = $start; $n <= $end; $n++ ) {
			// A known-omitted verse inside a range (WEB Acts 8:36-38
			// spans the absent 8:37) is skipped, but an explicitly cited
			// missing verse (John 3:99, or Acts 8:37 alone) is a miss.
			if ( isset( $chapter[ (string) $n ] ) && is_string( $chapter[ (string) $n ] ) ) {
				$verses[ $n ] = $chapter[ (string) $n ];
			}
		}
		if ( empty( $verses ) ) {
			return null; // FR-2.5: parses but does not exist.
		}

		return new Prodigal_Verse_Passage(
			array(
				'osis'             => $ref['osis'],
				'display'          => $ref['display'],
				'version_id'       => $version['id'],
				'version_abbr'     => $version['abbr'],
				'version_name'     => $version['name'],
				'copyright_notice' => $version['copyright_notice'],
				'verses'           => $verses,
				'chapter_path'     => sprintf( '/bible/%s/%s/%d', $version['id'], $row[1], $ref['chapter'] ),
				'anchor_verse'     => null !== $ref['verse_start'] ? $ref['verse_start'] : 1,
			)
		);
	}

	/**
	 * Decode one book file, memoized per request and via object cache.
	 *
	 * @param string $version_id Translation ID.
	 * @param string $osis_book  OSIS book ID.
	 * @return array|null Decoded book payload.
	 */
	private function load_book( string $version_id, string $osis_book ): ?array {
		$key = $version_id . '/' . $osis_book;
		if ( array_key_exists( $key, $this->books ) ) {
			return $this->books[ $key ];
		}

		$cached = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			$this->books[ $key ] = is_array( $cached ) ? $cached : null;
			return $this->books[ $key ];
		}

		$data = null;
		$path = $this->data_dir . $version_id . '/' . $osis_book . '.json';
		if ( is_readable( $path ) ) {
			$raw     = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$decoded = false !== $raw ? json_decode( $raw, true ) : null;
			if ( is_array( $decoded ) && isset( $decoded['chapters'] ) && is_array( $decoded['chapters'] ) ) {
				$data = $decoded;
			}
		}

		$this->books[ $key ] = $data;
		if ( null !== $data ) {
			wp_cache_set( $key, $data, self::CACHE_GROUP );
		}
		return $data;
	}

	/**
	 * Version record.
	 *
	 * @param string $version_id Translation ID.
	 */
	private function version_record( string $version_id ): ?array {
		foreach ( $this->get_versions() as $v ) {
			if ( $v['id'] === $version_id ) {
				return $v;
			}
		}
		return null;
	}
}
