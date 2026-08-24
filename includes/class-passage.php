<?php
/**
 * Passage value object: one resolved reference in one translation.
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Value object: one resolved reference in one translation.
 */
class Prodigal_Verse_Passage {

	/** @var string OSIS ID, e.g. "John.3.16-John.3.18". */
	public $osis;

	/** @var string Human reference, e.g. "John 3:16-18". */
	public $display;

	/** @var string Translation ID, e.g. "web". */
	public $version_id;

	/** @var string Translation abbreviation, e.g. "WEB". */
	public $version_abbr;

	/** @var string Translation full name. */
	public $version_name;

	/** @var string|null License notice that MUST render when non-null (FR-5.6). */
	public $copyright_notice;

	/** @var array<int,string> Verse number => text, in order. */
	public $verses;

	/** @var string Reader chapter URL path, e.g. "/bible/web/john/3". */
	public $chapter_path;

	/** @var int Verse the chapter link should anchor to (FR-5.2). */
	public $anchor_verse;

	/**
	 * Constructor.
	 *
	 * @param array $fields Property values.
	 */
	public function __construct( array $fields ) {
		foreach ( $fields as $k => $v ) {
			if ( property_exists( $this, $k ) ) {
				$this->$k = $v;
			}
		}
	}

	/**
	 * Flat text of the passage (for editor previews and JSON island).
	 *
	 * @return string
	 */
	public function text(): string {
		return implode( ' ', $this->verses );
	}
}
