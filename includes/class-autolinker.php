<?php
/**
 * Automatic reference detection (§4.4, FR-3.8..3.18).
 *
 * Operates on the DOM, never on raw markup (FR-3.10): the content is
 * parsed with DOMDocument and only TEXT NODES are modified, so attribute
 * values (title="John 3:16") can never be corrupted and anchors can
 * never nest — the classic failure mode in this plugin category.
 *
 * Render-time only (FR-3.16): nothing here ever touches stored post
 * content.
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Detects unmarked Bible references in rendered content.
 */
class Prodigal_Verse_Autolinker {

	/** @var Prodigal_Verse_Reference_Parser */
	private $parser;

	/** @var Prodigal_Verse_Provider_Registry */
	private $registry;

	/** @var Prodigal_Verse_Renderer */
	private $renderer;

	/** @var string Site default translation ID. */
	private $version_id;

	/** @var bool FR-3.12: chapter-only refs are opt-in. */
	private $link_chapters;

	/** @var string[] FR-3.14: lower-cased strings never to link. */
	private $exclusions;

	/** @var string|null Candidate regex, built lazily. */
	private $pattern;

	/** @var string|null Cheap prefilter regex (FR-3.15). */
	private $prefilter;

	/**
	 * Constructor.
	 *
	 * @param Prodigal_Verse_Reference_Parser  $parser Reference parser.
	 * @param Prodigal_Verse_Provider_Registry $registry Provider registry.
	 * @param Prodigal_Verse_Renderer          $renderer Markup renderer.
	 * @param string                           $version_id Translation ID.
	 * @param bool                             $link_chapters Whether chapter-only references are linked.
	 * @param array                            $exclusions Phrases never to link.
	 */
	public function __construct(
		Prodigal_Verse_Reference_Parser $parser,
		Prodigal_Verse_Provider_Registry $registry,
		Prodigal_Verse_Renderer $renderer,
		string $version_id,
		bool $link_chapters = false,
		array $exclusions = array()
	) {
		$this->parser        = $parser;
		$this->registry      = $registry;
		$this->renderer      = $renderer;
		$this->version_id    = $version_id;
		$this->link_chapters = $link_chapters;
		$this->exclusions    = array_filter( array_map( 'strtolower', array_map( 'trim', $exclusions ) ) );
	}

	/**
	 * Elements whose subtrees are never scanned (FR-3.11). Blockquotes,
	 * lists, and table cells are deliberately NOT here — Scripture is
	 * frequently quoted there.
	 */
	const SKIP_ELEMENTS = array(
		'a',
		'h1',
		'h2',
		'h3',
		'h4',
		'h5',
		'h6',
		'code',
		'pre',
		'kbd',
		'samp',
		'var',
		'script',
		'style',
		'textarea',
		'select',
		'option',
		'button',
		'svg',
		'math',
	);

	/**
	 * Filter callback for rendered content.
	 *
	 * @param string $content Rendered HTML (shortcodes already expanded).
	 * @return string
	 */
	public function filter( string $content ): string {
		if ( '' === $content ) {
			return $content;
		}
		// FR-3.15: cheap prefilter before any DOM work. Most pages have
		// no candidate and must pay (well under) a millisecond.
		if ( ! preg_match( $this->prefilter_pattern(), $content ) ) {
			return $content;
		}
		return $this->process( $content );
	}

	/**
	 * Full DOM pass. Public for tests; production goes through filter().
	 *
	 * @param string $content Rendered HTML fragment.
	 * @return string
	 */
	public function process( string $content ): string {
		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		// The XML prolog pins UTF-8 (DOMDocument otherwise assumes
		// Latin-1); LIBXML flags keep libxml from adding <html><body>
		// wrappers of its own around the wrapper we control.
		$ok = $dom->loadHTML(
			'<?xml encoding="UTF-8"><div id="pv-root">' . $content . '</div>',
			LIBXML_NOENT | LIBXML_NONET
		);
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$root = $ok ? $dom->getElementById( 'pv-root' ) : null;
		if ( null === $root ) {
			return $content; // Unparseable markup: return untouched.
		}

		$xpath = new DOMXPath( $dom );
		$skip  = array();
		foreach ( self::SKIP_ELEMENTS as $el ) {
			$skip[] = sprintf( 'ancestor::%s', $el );
		}
		// FR-3.11: .pv-verse (shortcode output), data-pv-skip, .pv-no-autolink.
		$skip[] = 'ancestor::*[@data-pv-skip]';
		$skip[] = 'ancestor::*[contains(concat(" ", normalize-space(@class), " "), " pv-verse ")]';
		$skip[] = 'ancestor::*[contains(concat(" ", normalize-space(@class), " "), " pv-no-autolink ")]';

		$nodes = $xpath->query(
			'.//text()[not(' . implode( ' or ', $skip ) . ')]',
			$root
		);

		$changed = false;
		foreach ( $nodes as $node ) {
			$changed = $this->process_text_node( $dom, $node ) || $changed;
		}
		if ( ! $changed ) {
			return $content;
		}

		$out = '';
		foreach ( $root->childNodes as $child ) {
			$out .= $dom->saveHTML( $child );
		}
		return $out;
	}

	/**
	 * Replace references inside one text node with anchor elements.
	 *
	 * @param DOMDocument $dom  Owner document.
	 * @param DOMText     $node Text node to scan.
	 * @return bool Whether a replacement happened.
	 */
	private function process_text_node( DOMDocument $dom, DOMText $node ): bool {
		$text = $node->nodeValue;
		if ( '' === trim( $text ) ) {
			return false;
		}
		if ( ! preg_match_all( $this->candidate_pattern(), $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return false;
		}

		$fragment = $dom->createDocumentFragment();
		$cursor   = 0;
		$linked   = 0;

		foreach ( $m[0] as list( $candidate, $byte_offset ) ) {
			$refs = $this->linkable( $candidate );
			if ( null === $refs ) {
				continue; // Not parseable / excluded / lookup miss: leave as text.
			}
			if ( $byte_offset > $cursor ) {
				$fragment->appendChild( $dom->createTextNode( substr( $text, $cursor, $byte_offset - $cursor ) ) );
			}
			$el = $dom->createElement( $this->renderer_tag() );
			foreach ( $this->renderer->link_attributes( $refs ) as $name => $value ) {
				$el->setAttribute( $name, $value );
			}
			$el->appendChild( $dom->createTextNode( $candidate ) );
			$fragment->appendChild( $el );
			$cursor = $byte_offset + strlen( $candidate );
			++$linked;
		}

		if ( 0 === $linked ) {
			return false;
		}
		if ( $cursor < strlen( $text ) ) {
			$fragment->appendChild( $dom->createTextNode( substr( $text, $cursor ) ) );
		}
		$node->parentNode->replaceChild( $fragment, $node );
		return true;
	}

	/**
	 * Validate a candidate: parse, honor the exclusion list, resolve.
	 *
	 * @param string $candidate Matched text.
	 * @return Prodigal_Verse_Passage[]|null
	 */
	private function linkable( string $candidate ): ?array {
		if ( in_array( strtolower( trim( $candidate ) ), $this->exclusions, true ) ) {
			return null;
		}
		$parsed = $this->parser->parse( $candidate );
		if ( null === $parsed ) {
			return null;
		}
		$passages = array();
		foreach ( $parsed as $ref ) {
			// Chapter-only refs are linked only when the site opted in
			// (FR-3.12); single-chapter books never produce chapter-only
			// refs from the autolink pattern, so no exception is needed.
			if ( null === $ref['verse_start'] && ! $this->link_chapters ) {
				return null;
			}
			$passage = $this->registry->get_passage( $ref, $this->version_id );
			if ( null === $passage ) {
				return null; // FR-2.5 territory: a miss is left as plain text.
			}
			$passages[] = $passage;
		}
		return $passages ? $passages : null;
	}

	/**
	 * Element name for generated links, mirroring the renderer.
	 */
	private function renderer_tag(): string {
		// Tag choice mirrors the renderer: anchor normally, button when
		// the chapter link is disabled (FR-4.2).
		return $this->renderer->uses_anchor() ? 'a' : 'button';
	}

	/**
	 * Candidate regex: book token + chapter:verse[-end], optionally
	 * chapter-only when enabled. Built once from the parser's aliases.
	 */
	private function candidate_pattern(): string {
		if ( null !== $this->pattern ) {
			return $this->pattern;
		}
		$books         = $this->book_alternation();
		$num           = '(?:[1-3]|I{1,3}|1st|2nd|3rd|First|Second|Third)';
		$verse         = $this->link_chapters
			? '\d{1,3}(?::\d{1,3})?'
			: '\d{1,3}:\d{1,3}';
		$this->pattern = sprintf(
			'/(?<![\p{L}\d.])(?:%s\s+)?(?:%s)\.?\s+%s(?:\s?[-\x{2013}]\s?\d{1,3})?(?![\d:])/iu',
			$num,
			$books,
			$verse
		);
		return $this->pattern;
	}

	/**
	 * FR-3.15 prefilter: one regex, no DOM. A known book token, then
	 * chapter[:verse] within a few characters.
	 */
	private function prefilter_pattern(): string {
		if ( null !== $this->prefilter ) {
			return $this->prefilter;
		}
		$verse           = $this->link_chapters ? '\d' : '\d{1,3}:\d';
		$this->prefilter = sprintf( '/(?:%s)\.?\s+%s/iu', $this->book_alternation(), $verse );
		return $this->prefilter;
	}

	/**
	 * Regex alternation of every known book alias.
	 */
	private function book_alternation(): string {
		$aliases = $this->parser->all_aliases();
		// Longest first so "1 corinthians" wins over "1 cor".
		usort(
			$aliases,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		return implode(
			'|',
			array_map(
				static function ( $a ) {
					return preg_quote( $a, '/' );
				},
				$aliases
			)
		);
	}
}
