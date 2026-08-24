<?php
/**
 * [prodigal_verse] shortcode (FR-1.1..1.6).
 *
 * The tag carries the plugin's own prefix. FR-1.1 originally chose
 * `bibleverse`, with `verse` as an opportunistic alias, on the grounds
 * that WordPress resolves shortcode collisions last-registration-wins
 * and a generic tag can be silently hijacked. The directory requires
 * the same thing for a stricter reason — every registered name must be
 * distinctly prefixed — so a single prefixed tag satisfies both, and
 * the alias is gone.
 *
 * Authors rarely type either form: the editor button writes it.
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the [prodigal_verse] shortcode.
 */
class Prodigal_Verse_Shortcode {

	const TAG = 'prodigal_verse';

	/** Option holding versions authors asked for that are not bundled (FR-2.6). */
	const UNKNOWN_OPTION = 'prodigal_verse_unknown_versions';

	/** Upper bound on that log; it is a hint, not an audit trail. */
	const MAX_UNKNOWN = 20;

	/** @var Prodigal_Verse_Reference_Parser */
	private $parser;

	/** @var Prodigal_Verse_Provider_Registry */
	private $registry;

	/** @var Prodigal_Verse_Renderer */
	private $renderer;

	/** @var string Site default translation. */
	private $default_version;

	/** @var callable Returns whether the viewer can see parse errors (FR-2.4). */
	private $can_edit;

	/** @var array<string,true> Version IDs that failed lookup this request (FR-2.6). */
	private $unknown_versions = array();

	/**
	 * Constructor.
	 *
	 * @param Prodigal_Verse_Reference_Parser  $parser Reference parser.
	 * @param Prodigal_Verse_Provider_Registry $registry Provider registry.
	 * @param Prodigal_Verse_Renderer          $renderer Markup renderer.
	 * @param string                           $default_version Site default translation ID.
	 * @param ?callable                        $can_edit Returns whether the viewer sees parse errors; null uses the capability check.
	 */
	public function __construct(
		Prodigal_Verse_Reference_Parser $parser,
		Prodigal_Verse_Provider_Registry $registry,
		Prodigal_Verse_Renderer $renderer,
		string $default_version,
		?callable $can_edit = null
	) {
		$this->parser          = $parser;
		$this->registry        = $registry;
		$this->renderer        = $renderer;
		$this->default_version = $default_version;
		if ( null === $can_edit ) {
			$can_edit = static function () {
				return function_exists( 'current_user_can' ) && current_user_can( 'edit_posts' );
			};
		}
		$this->can_edit = $can_edit;
	}

	/**
	 * Registers WordPress hooks.
	 */
	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array|string $atts    Attributes ('' when none).
	 * @param string|null  $content Enclosed anchor text.
	 * @return string
	 */
	public function render( $atts, $content = null ): string {
		$atts = is_array( $atts ) ? $atts : array();

		// FR-1.3 positional shorthand: [prodigal_verse "John 3:16"].
		$ref_input = isset( $atts['ref'] ) ? $atts['ref'] : ( isset( $atts[0] ) ? $atts[0] : '' );
		$ref_input = trim( (string) $ref_input, " \t\"'" );

		$anchor = is_string( $content ) && '' !== trim( wp_strip_all_tags( $content ) )
			? trim( wp_strip_all_tags( $content ) )
			: ( isset( $atts['text'] ) && '' !== trim( (string) $atts['text'] )
				? trim( (string) $atts['text'] )
				: $ref_input );

		if ( '' === $ref_input ) {
			return esc_html( $anchor );
		}

		$refs = $this->parser->parse( $ref_input );
		if ( null === $refs ) {
			return $this->renderer->render_invalid(
				$anchor,
				sprintf(
					/* translators: %s: the unparseable reference. */
					__( 'Prodigal Verse: could not parse the reference "%s".', 'prodigal-verse' ),
					$ref_input
				),
				call_user_func( $this->can_edit )
			);
		}

		$requested_version = isset( $atts['version'] ) ? (string) $atts['version'] : '';
		$version           = $this->resolve_version( $requested_version );
		if ( '' !== trim( $requested_version )
			&& isset( $this->unknown_versions[ strtolower( trim( $requested_version ) ) ] ) ) {
			$this->log_unknown_version( strtolower( trim( $requested_version ) ), $ref_input );
		}

		$passages = array();
		foreach ( $refs as $ref ) {
			$passage = $this->registry->get_passage( $ref, $version );
			if ( null === $passage ) {
				// FR-2.5: parses but does not exist -> plain text.
				return $this->renderer->render_invalid(
					$anchor,
					sprintf(
						/* translators: %s: the reference that has no text. */
						__( 'Prodigal Verse: "%s" was not found in the selected translation.', 'prodigal-verse' ),
						$ref['display']
					),
					call_user_func( $this->can_edit )
				);
			}
			$passages[] = $passage;
		}

		return $this->renderer->render_link( $passages, $anchor );
	}

	/**
	 * Case-insensitive version resolution with FR-2.6 fallback.
	 *
	 * @param string $requested Version attribute value.
	 * @return string Valid version ID.
	 */
	private function resolve_version( string $requested ): string {
		$requested = strtolower( trim( $requested ) );
		if ( '' === $requested ) {
			return $this->default_version;
		}
		foreach ( $this->registry->get_versions() as $v ) {
			if ( strtolower( $v['id'] ) === $requested || strtolower( $v['abbr'] ) === $requested ) {
				return $v['id'];
			}
		}
		// FR-2.6: unknown version falls back; noted for the settings page.
		$this->unknown_versions[ $requested ] = true;
		return $this->default_version;
	}

	/**
	 * Version IDs requested but not bundled, for the admin notice.
	 *
	 * @return string[]
	 */
	public function unknown_versions(): array {
		return array_keys( $this->unknown_versions );
	}

	/**
	 * Records an unrecognized version for the settings page (FR-2.6).
	 *
	 * Front-end renders must stay write-free in the common case, so the
	 * stored log is only touched when this version/reference pair is new.
	 * Capped at MAX_UNKNOWN entries: the list is a hint for the site
	 * owner, not an audit trail, and it must never grow unbounded.
	 *
	 * @param string $version Unrecognized version as authored.
	 * @param string $ref     Reference it appeared on.
	 */
	private function log_unknown_version( string $version, string $ref ): void {
		$log = get_option( self::UNKNOWN_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		if ( isset( $log[ $version ] ) || count( $log ) >= self::MAX_UNKNOWN ) {
			return;
		}
		$log[ $version ] = array(
			'ref'  => $ref,
			'time' => time(),
		);
		update_option( self::UNKNOWN_OPTION, $log, false );
	}

	/**
	 * The stored unknown-version log, newest last.
	 *
	 * @return array<string,array>
	 */
	public static function unknown_version_log(): array {
		$log = get_option( self::UNKNOWN_OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Clears the unknown-version log (settings page dismiss action).
	 */
	public static function clear_unknown_version_log(): void {
		delete_option( self::UNKNOWN_OPTION );
	}
}
