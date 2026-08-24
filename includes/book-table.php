<?php
/**
 * Canonical book table: OSIS ID => [display, slug, chapters, aliases].
 *
 * - display: how the book appears in rendered references ("Psalm 23",
 *   so Ps uses the singular; the books list name is the slug's source).
 * - slug:    URL path segment on the prodigal.org reader. PERMANENT
 *   (FR-12.5) — generated from the same names the reader build uses.
 * - chapters: canon chapter count (single-chapter books normalize as
 *   Book.1.N — Phlm.1.6, never Phlm.6).
 * - aliases: lower-case book tokens accepted by the parser, WITHOUT the
 *   1/2/3 prefix for numbered books (the parser normalizes "1", "I",
 *   "First" separately). Trailing periods are stripped before lookup.
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

return array(
	'Gen'    => array( 'Genesis', 'genesis', 50, array( 'genesis', 'gen', 'ge', 'gn' ) ),
	'Exod'   => array( 'Exodus', 'exodus', 40, array( 'exodus', 'exod', 'exo', 'ex' ) ),
	'Lev'    => array( 'Leviticus', 'leviticus', 27, array( 'leviticus', 'lev', 'le', 'lv' ) ),
	'Num'    => array( 'Numbers', 'numbers', 36, array( 'numbers', 'num', 'nu', 'nm', 'nb' ) ),
	'Deut'   => array( 'Deuteronomy', 'deuteronomy', 34, array( 'deuteronomy', 'deut', 'deu', 'dt', 'de' ) ),
	'Josh'   => array( 'Joshua', 'joshua', 24, array( 'joshua', 'josh', 'jos', 'jsh' ) ),
	'Judg'   => array( 'Judges', 'judges', 21, array( 'judges', 'judg', 'jdg', 'jdgs', 'jg' ) ),
	'Ruth'   => array( 'Ruth', 'ruth', 4, array( 'ruth', 'rth', 'ru' ) ),
	'1Sam'   => array( '1 Samuel', '1-samuel', 31, array() ),
	'2Sam'   => array( '2 Samuel', '2-samuel', 24, array() ),
	'1Kgs'   => array( '1 Kings', '1-kings', 22, array() ),
	'2Kgs'   => array( '2 Kings', '2-kings', 25, array() ),
	'1Chr'   => array( '1 Chronicles', '1-chronicles', 29, array() ),
	'2Chr'   => array( '2 Chronicles', '2-chronicles', 36, array() ),
	'Ezra'   => array( 'Ezra', 'ezra', 10, array( 'ezra', 'ezr' ) ),
	'Neh'    => array( 'Nehemiah', 'nehemiah', 13, array( 'nehemiah', 'neh', 'ne' ) ),
	'Esth'   => array( 'Esther', 'esther', 10, array( 'esther', 'esth', 'est', 'es' ) ),
	'Job'    => array( 'Job', 'job', 42, array( 'job', 'jb' ) ),
	'Ps'     => array( 'Psalm', 'psalms', 150, array( 'psalms', 'psalm', 'pss', 'psa', 'psm', 'ps' ) ),
	'Prov'   => array( 'Proverbs', 'proverbs', 31, array( 'proverbs', 'prov', 'prv', 'pro', 'pr' ) ),
	'Eccl'   => array( 'Ecclesiastes', 'ecclesiastes', 12, array( 'ecclesiastes', 'eccles', 'eccl', 'ecc', 'ec' ) ),
	'Song'   => array( 'Song of Solomon', 'song-of-solomon', 8, array( 'song of solomon', 'song of songs', 'song', 'sos', 'canticles', 'cant' ) ),
	'Isa'    => array( 'Isaiah', 'isaiah', 66, array( 'isaiah', 'isa', 'is' ) ),
	'Jer'    => array( 'Jeremiah', 'jeremiah', 52, array( 'jeremiah', 'jer', 'je', 'jr' ) ),
	'Lam'    => array( 'Lamentations', 'lamentations', 5, array( 'lamentations', 'lam', 'la' ) ),
	'Ezek'   => array( 'Ezekiel', 'ezekiel', 48, array( 'ezekiel', 'ezek', 'eze', 'ezk' ) ),
	'Dan'    => array( 'Daniel', 'daniel', 12, array( 'daniel', 'dan', 'da', 'dn' ) ),
	'Hos'    => array( 'Hosea', 'hosea', 14, array( 'hosea', 'hos', 'ho' ) ),
	'Joel'   => array( 'Joel', 'joel', 3, array( 'joel', 'joe', 'jl' ) ),
	'Amos'   => array( 'Amos', 'amos', 9, array( 'amos', 'am' ) ),
	'Obad'   => array( 'Obadiah', 'obadiah', 1, array( 'obadiah', 'obad', 'oba', 'ob' ) ),
	'Jonah'  => array( 'Jonah', 'jonah', 4, array( 'jonah', 'jon', 'jnh' ) ),
	'Mic'    => array( 'Micah', 'micah', 7, array( 'micah', 'mic', 'mc' ) ),
	'Nah'    => array( 'Nahum', 'nahum', 3, array( 'nahum', 'nah', 'na' ) ),
	'Hab'    => array( 'Habakkuk', 'habakkuk', 3, array( 'habakkuk', 'hab', 'hb' ) ),
	'Zeph'   => array( 'Zephaniah', 'zephaniah', 3, array( 'zephaniah', 'zeph', 'zep', 'zp' ) ),
	'Hag'    => array( 'Haggai', 'haggai', 2, array( 'haggai', 'hag', 'hg' ) ),
	'Zech'   => array( 'Zechariah', 'zechariah', 14, array( 'zechariah', 'zech', 'zec', 'zc' ) ),
	'Mal'    => array( 'Malachi', 'malachi', 4, array( 'malachi', 'mal', 'ml' ) ),
	'Matt'   => array( 'Matthew', 'matthew', 28, array( 'matthew', 'matt', 'mat', 'mt' ) ),
	'Mark'   => array( 'Mark', 'mark', 16, array( 'mark', 'mrk', 'mk', 'mr' ) ),
	'Luke'   => array( 'Luke', 'luke', 24, array( 'luke', 'luk', 'lk' ) ),
	'John'   => array( 'John', 'john', 21, array( 'john', 'joh', 'jhn', 'jn' ) ),
	'Acts'   => array( 'Acts', 'acts', 28, array( 'acts', 'act', 'ac' ) ),
	'Rom'    => array( 'Romans', 'romans', 16, array( 'romans', 'rom', 'ro', 'rm' ) ),
	'1Cor'   => array( '1 Corinthians', '1-corinthians', 16, array() ),
	'2Cor'   => array( '2 Corinthians', '2-corinthians', 13, array() ),
	'Gal'    => array( 'Galatians', 'galatians', 6, array( 'galatians', 'gal', 'ga' ) ),
	'Eph'    => array( 'Ephesians', 'ephesians', 6, array( 'ephesians', 'eph', 'ep' ) ),
	'Phil'   => array( 'Philippians', 'philippians', 4, array( 'philippians', 'philip', 'phil', 'php', 'pp' ) ),
	'Col'    => array( 'Colossians', 'colossians', 4, array( 'colossians', 'col' ) ),
	'1Thess' => array( '1 Thessalonians', '1-thessalonians', 5, array() ),
	'2Thess' => array( '2 Thessalonians', '2-thessalonians', 3, array() ),
	'1Tim'   => array( '1 Timothy', '1-timothy', 6, array() ),
	'2Tim'   => array( '2 Timothy', '2-timothy', 4, array() ),
	'Titus'  => array( 'Titus', 'titus', 3, array( 'titus', 'tit' ) ),
	'Phlm'   => array( 'Philemon', 'philemon', 1, array( 'philemon', 'phlm', 'phm', 'pm' ) ),
	'Heb'    => array( 'Hebrews', 'hebrews', 13, array( 'hebrews', 'heb' ) ),
	'Jas'    => array( 'James', 'james', 5, array( 'james', 'jas', 'jam', 'jm' ) ),
	'1Pet'   => array( '1 Peter', '1-peter', 5, array() ),
	'2Pet'   => array( '2 Peter', '2-peter', 3, array() ),
	'1John'  => array( '1 John', '1-john', 5, array() ),
	'2John'  => array( '2 John', '2-john', 1, array() ),
	'3John'  => array( '3 John', '3-john', 1, array() ),
	'Jude'   => array( 'Jude', 'jude', 1, array( 'jude', 'jud', 'jd' ) ),
	'Rev'    => array( 'Revelation', 'revelation', 22, array( 'revelation', 'revelations', 'rev', 're' ) ),
);
