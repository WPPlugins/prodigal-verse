<?php
/**
 * Verse provider contract (FR-11.1).
 *
 * Version 1 registers exactly one implementation (Local_File_Provider), but
 * every consumer — shortcode, autolinker, renderer, REST preview —
 * goes through this interface and the registry. A future licensed-
 * translation Api_Provider drops in without touching any of them
 * (FR-11.4). Do not collapse this abstraction.
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

interface Prodigal_Verse_Verse_Provider {

	/**
	 * Whether this provider serves the given translation.
	 *
	 * @param string $version_id Translation ID ("web").
	 * @return bool
	 */
	public function supports( string $version_id ): bool;

	/**
	 * Resolve a normalized reference to verse text.
	 *
	 * @param array  $ref        Parsed reference from the reference parser
	 *                           (osis, book, chapter, verse_start, verse_end, display).
	 * @param string $version_id Translation ID.
	 * @return Prodigal_Verse_Passage|null Null when the passage does not
	 *                                     exist (FR-2.5) — never an error.
	 */
	public function get_passage( array $ref, string $version_id ): ?Prodigal_Verse_Passage;

	/**
	 * Available translations, in versions.json manifest shape (AD-3).
	 *
	 * @return array[]
	 */
	public function get_versions(): array;
}
