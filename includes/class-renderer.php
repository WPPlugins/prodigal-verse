<?php
/**
 * Renderer: verse anchor markup + the per-page JSON island.
 *
 * Both authoring paths (shortcode and autolinker) render through this
 * class, so their output is identical (FR-3.17). Verse data is emitted
 * once per page in a single JSON island keyed by data-pv-id (FR-4.3),
 * never duplicated into data- attributes.
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds verse link markup and the per-page JSON island.
 */
class Prodigal_Verse_Renderer {

	const READER_BASE = 'https://prodigal.org';
	const UTM         = 'utm_source=wp-plugin&utm_medium=verse-tooltip';

	/** @var array<string,array> pv-id => island entry. */
	private $island = array();

	/** @var int */
	private $counter = 0;

	/** @var bool Site setting: show the "Read full chapter" link. */
	private $show_chapter_link;

	/** @var bool Site setting: show the Prodigal badge (default OFF, guideline 10). */
	private $show_badge;

	/**
	 * Constructor.
	 *
	 * @param bool $show_chapter_link Whether the chapter link is enabled.
	 * @param bool $show_badge Whether the badge credit is enabled.
	 */
	public function __construct( bool $show_chapter_link = true, bool $show_badge = false ) {
		/** Documented in FR-9.5. */
		$this->show_chapter_link = (bool) apply_filters( 'prodigal_verse_show_chapter_link', $show_chapter_link );
		$this->show_badge        = (bool) $show_badge;
	}

	/**
	 * Render one verse link wrapping the given anchor text.
	 *
	 * @param Prodigal_Verse_Passage[] $passages    Resolved passages (>=1).
	 * @param string                   $anchor_text Plain-text anchor.
	 * @return string HTML.
	 */
	public function render_link( array $passages, string $anchor_text ): string {
		$attrs = $this->link_attributes( $passages );
		$tag   = $this->show_chapter_link ? 'a' : 'button';

		$html = '<' . $tag;
		foreach ( $attrs as $name => $value ) {
			$html .= sprintf( ' %s="%s"', $name, 'href' === $name ? esc_url( $value ) : esc_attr( $value ) );
		}
		return $html . '>' . esc_html( $anchor_text ) . '</' . $tag . '>';
	}

	/**
	 * Attribute map for a verse link — shared by the string path above
	 * and the autolinker's DOM path so the two can never drift.
	 *
	 * Registers the passages in the island as a side effect.
	 *
	 * @param Prodigal_Verse_Passage[] $passages Resolved passages.
	 * @return array<string,string>
	 */
	public function link_attributes( array $passages ): array {
		$id    = 'pv-' . ( ++$this->counter );
		$first = $passages[0];

		$this->island[ $id ] = array(
			'ref'      => implode(
				'; ',
				array_map(
					static function ( $p ) {
						return $p->display;
					},
					$passages
				)
			),
			'passages' => array_map( array( $this, 'island_passage' ), $passages ),
		);

		$attrs = array(
			'class'           => 'pv-verse',
			'data-pv-id'      => $id,
			'data-pv-ref'     => $first->osis,
			'data-pv-version' => $first->version_id,
		);
		if ( $this->show_chapter_link ) {
			$attrs['href']   = $this->chapter_url( $first );
			$attrs['rel']    = 'nofollow noopener';
			$attrs['target'] = '_blank';
		} else {
			// FR-4.2: no outbound URL in the markup at all.
			$attrs['type'] = 'button';
		}
		return $attrs;
	}

	/**
	 * Invalid-reference fallback (FR-2.3/2.4): plain text for visitors,
	 * a subtle indicator for editors.
	 *
	 * @param string $anchor_text Original anchor text.
	 * @param string $reason      Problem description (editors only).
	 * @param bool   $can_edit    Whether the current viewer edits posts.
	 * @return string HTML.
	 */
	public function render_invalid( string $anchor_text, string $reason, bool $can_edit ): string {
		if ( ! $can_edit ) {
			return esc_html( $anchor_text );
		}
		return sprintf(
			'<span class="pv-invalid" title="%s">%s</span>',
			esc_attr( $reason ),
			esc_html( $anchor_text )
		);
	}

	/**
	 * Has output.
	 */
	public function has_output(): bool {
		return ! empty( $this->island );
	}

	/**
	 * Whether verse links render as anchors (chapter link enabled) or
	 * as buttons (FR-4.2). The autolinker mirrors this choice.
	 */
	public function uses_anchor(): bool {
		return $this->show_chapter_link;
	}

	/**
	 * The single per-page JSON island (FR-4.3). Print in the footer.
	 *
	 * @return string HTML, empty when no verses rendered.
	 */
	public function island_html(): string {
		if ( empty( $this->island ) ) {
			return '';
		}
		$payload = array(
			'config' => array(
				'chapterLink' => $this->show_chapter_link,
				'badge'       => $this->show_badge,
				'badgeUrl'    => self::READER_BASE . '/?utm_source=wp-plugin&utm_medium=verse-badge',
				'i18n'        => array(
					'readFullChapter' => __( 'Read full chapter', 'prodigal-verse' ),
					// Rendered as "Brought to you by" plus the Prodigal
					// wordmark. The wordmark images are decorative in both
					// themes (only one is ever displayed, and a display:none
					// image leaves the accessibility tree), so the link
					// carries the complete phrase as its accessible name.
					'broughtToYouBy'  => __( 'Brought to you by', 'prodigal-verse' ),
					'badgeLabel'      => __( 'Brought to you by Prodigal', 'prodigal-verse' ),
					'prodigal'        => __( 'Prodigal', 'prodigal-verse' ),
					'close'           => __( 'Close', 'prodigal-verse' ),
				),
			),
			'refs'   => $this->island,
		);
		if ( $this->show_badge ) {
			$payload['config']['badgeLogo']     = $this->asset_url( 'assets/img/prodigal-logo-light.svg' );
			$payload['config']['badgeLogoDark'] = $this->asset_url( 'assets/img/prodigal-logo-dark.svg' );
		}
		return sprintf(
			'<script type="application/json" id="pv-data">%s</script>',
			wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT )
		);
	}

	/**
	 * URL for a bundled plugin asset.
	 *
	 * Falls back to a plugin-relative path outside WordPress (tests and
	 * the standalone harness), where plugins_url() does not exist.
	 *
	 * @param string $relative Path relative to the plugin root.
	 */
	private function asset_url( string $relative ): string {
		if ( function_exists( 'plugins_url' ) && defined( 'PRODIGAL_VERSE_FILE' ) ) {
			return plugins_url( $relative, PRODIGAL_VERSE_FILE );
		}
		return $relative;
	}

	/**
	 * Island passage.
	 *
	 * @param Prodigal_Verse_Passage $p Passage.
	 */
	private function island_passage( Prodigal_Verse_Passage $p ): array {
		$entry = array(
			'display' => $p->display,
			'abbr'    => $p->version_abbr,
			'name'    => $p->version_name,
			'verses'  => (object) $p->verses,
			'notice'  => $p->copyright_notice,
		);
		if ( $this->show_chapter_link ) {
			$entry['url'] = $this->chapter_url( $p );
		}
		return $entry;
	}

	/**
	 * Chapter url.
	 *
	 * @param Prodigal_Verse_Passage $p Passage.
	 */
	private function chapter_url( Prodigal_Verse_Passage $p ): string {
		return sprintf(
			'%s%s?%s#v%d',
			self::READER_BASE,
			$p->chapter_path,
			self::UTM,
			$p->anchor_verse
		);
	}
}
