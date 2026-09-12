<?php
/**
 * Orchestrator: wires parser, providers, renderer, and hooks.
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin orchestrator.
 */
class Prodigal_Verse_Plugin {

	/** @var self|null */
	private static $instance;

	/** @var Prodigal_Verse_Reference_Parser */
	public $parser;

	/** @var Prodigal_Verse_Provider_Registry */
	public $registry;

	/** @var Prodigal_Verse_Renderer */
	public $renderer;

	/** @var Prodigal_Verse_Shortcode */
	public $shortcode;

	/** @var Prodigal_Verse_Autolinker|null */
	public $autolinker;

	/** @var array */
	private $settings;

	/**
	 * Returns the shared plugin instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Attaches plugin initialization to the init hook.
	 */
	public static function boot(): void {
		add_action( 'init', array( self::instance(), 'init' ) );
	}

	/**
	 * Wires parser, providers, renderer, and hooks together.
	 */
	public function init(): void {
		// Translations are not loaded manually here. WordPress has done
		// that automatically for directory-hosted plugins since 4.6, and
		// Plugin Check flags the old call as discouraged.
		//
		// There is no zlib check either: book data is plain JSON now, so
		// the extension is not needed at all.
		$this->settings = Prodigal_Verse_Settings::get();

		/** Documented in FR-9.5. */
		$default_version = (string) apply_filters( 'prodigal_verse_default_version', $this->settings['version'] );

		$this->parser   = new Prodigal_Verse_Reference_Parser();
		$this->registry = new Prodigal_Verse_Provider_Registry();
		$this->registry->register(
			new Prodigal_Verse_Local_File_Provider( PRODIGAL_VERSE_DIR . 'assets/bibles', $this->parser )
		);
		if ( ! $this->registry->for_version( $default_version ) ) {
			$default_version = 'web';
		}

		$this->renderer = new Prodigal_Verse_Renderer(
			(bool) $this->settings['chapter_link'],
			(bool) $this->settings['badge']
		);

		$this->shortcode = new Prodigal_Verse_Shortcode(
			$this->parser,
			$this->registry,
			$this->renderer,
			$default_version
		);
		$this->shortcode->register();

		// FR-1.6: shortcodes in excerpts and (WP-standard) widget text.
		add_filter( 'the_excerpt', 'do_shortcode', 11 );
		add_filter( 'widget_text_content', 'do_shortcode', 11 );

		/** Documented in FR-9.5. */
		$autolink_on = (bool) apply_filters( 'prodigal_verse_autolink_enabled', $this->settings['autolink'] );
		if ( $autolink_on ) {
			$this->autolinker = new Prodigal_Verse_Autolinker(
				$this->parser,
				$this->registry,
				$this->renderer,
				$default_version,
				(bool) $this->settings['autolink_chapter'],
				Prodigal_Verse_Settings::exclusion_list()
			);
			// Priority 12: after wpautop (10) and do_shortcode (11), so
			// detection sees final markup and never touches shortcode
			// output (FR-3.18) — those subtrees carry .pv-verse.
			add_filter( 'the_content', array( $this->autolinker, 'filter' ), 12 );
			add_filter( 'widget_text_content', array( $this->autolinker, 'filter' ), 12 );

			// R-5: page builders render their layouts without ever calling
			// `the_content`, so the hooks above never fire on builder pages.
			// Beaver Builder runs do_shortcode() on its layout but applies
			// no content filter; Elementor's text widget does run
			// `the_content`, but its other widgets do not — its own
			// whole-output filter covers them. Re-processing already-linked
			// markup is harmless: .pv-verse subtrees are skipped (FR-3.11).
			add_filter( 'fl_builder_after_render_shortcodes', array( $this->autolinker, 'filter' ), 12 );
			add_filter( 'elementor/frontend/the_content', array( $this->autolinker, 'filter' ), 12 );
		}

		$assets = new Prodigal_Verse_Assets(
			$this->renderer,
			plugins_url( '/', PRODIGAL_VERSE_FILE ),
			PRODIGAL_VERSE_DIR,
			PRODIGAL_VERSE_VERSION
		);
		$assets->register();

		if ( is_admin() ) {
			$settings_page = new Prodigal_Verse_Settings( $this->registry );
			$settings_page->register();
			add_action( 'admin_init', array( $this, 'privacy_policy' ) );
			add_action( 'enqueue_block_editor_assets', array( $this, 'editor_assets' ) );

			// Classic editor (FR-3.6), and Elementor's Text Editor widget,
			// which builds its toolbar from the same TinyMCE filters.
			//
			// Priority 11, not the default 10: Elementor calls
			// remove_all_filters( 'mce_buttons', 10 ) and the same for
			// mce_external_plugins before constructing its editor, which
			// strips every third-party button registered at 10. Anything
			// outside that priority survives, so one number buys the
			// button in both editors.
			add_filter( 'mce_external_plugins', array( $this, 'mce_plugin' ), 11 );
			add_filter( 'mce_buttons', array( $this, 'mce_button' ), 11 );
			add_action( 'admin_enqueue_scripts', array( $this, 'classic_editor_data' ) );
			// Elementor renders its own editor screen, so the standard
			// admin_enqueue_scripts hook suffixes never match there.
			add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'elementor_editor_data' ) );
		}

		$rest = new Prodigal_Verse_Rest( $this->parser, $this->registry, $default_version );
		$rest->register();
	}

	/**
	 * Registers the plugin's privacy-policy suggestion text.
	 */
	public function privacy_policy(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'Prodigal Verse', 'prodigal-verse' ),
				wp_kses_post( __( 'Prodigal Verse displays Bible verse text bundled with the plugin. It contacts no external server, sets no cookies, and collects no visitor data. Verse tooltips may contain a link to prodigal.org; the only outbound traffic is a visitor’s own click on that visible link.', 'prodigal-verse' ) )
			);
		}
	}

	/**
	 * Enqueues the block-editor integration script.
	 */
	public function editor_assets(): void {
		wp_enqueue_script(
			'prodigal-verse-editor',
			plugins_url( 'admin/js/editor-gutenberg.js', PRODIGAL_VERSE_FILE ),
			array( 'wp-rich-text', 'wp-block-editor', 'wp-element', 'wp-components', 'wp-i18n', 'wp-api-fetch' ),
			PRODIGAL_VERSE_VERSION,
			true
		);
		wp_add_inline_script( 'prodigal-verse-editor', $this->editor_data_js(), 'before' );
	}

	/**
	 * Registers the Classic-editor TinyMCE plugin file.
	 *
	 * @param array $plugins TinyMCE external plugin map.
	 */
	public function mce_plugin( array $plugins ): array {
		// TinyMCE loads external plugins by bare URL and WordPress appends
		// only its own core cache suffix, so without our version here a
		// browser keeps running the previous release's script after an
		// update -- which is how editors went on inserting the retired
		// [bibleverse] tag after the rename.
		$plugins['prodigal_verse'] = add_query_arg(
			'ver',
			PRODIGAL_VERSE_VERSION,
			plugins_url( 'admin/js/editor-classic.js', PRODIGAL_VERSE_FILE )
		);
		return $plugins;
	}

	/**
	 * Adds the verse button to the Classic-editor toolbar.
	 *
	 * @param array $buttons Toolbar button list.
	 */
	public function mce_button( array $buttons ): array {
		$buttons[] = 'prodigal_verse';
		return $buttons;
	}

	/**
	 * Provides editor data to Classic-editor screens.
	 *
	 * @param string $hook Admin page hook suffix.
	 */
	public function classic_editor_data( string $hook ): void {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$this->print_editor_data();
	}

	/**
	 * Provides editor data inside the Elementor editor.
	 */
	public function elementor_editor_data(): void {
		$this->print_editor_data();
	}

	/**
	 * Enqueues the inline script carrying versions and REST config.
	 */
	private function print_editor_data(): void {
		if ( wp_script_is( 'prodigal-verse-editor-data', 'enqueued' ) ) {
			return;
		}
		wp_register_script( 'prodigal-verse-editor-data', '', array(), PRODIGAL_VERSE_VERSION, true );
		wp_enqueue_script( 'prodigal-verse-editor-data' );
		wp_add_inline_script( 'prodigal-verse-editor-data', $this->editor_data_js(), 'before' );
	}

	/**
	 * Builds the inline JS exposing versions and REST config to editors.
	 */
	private function editor_data_js(): string {
		return sprintf(
			'window.pvEditorData = %s;',
			wp_json_encode(
				array(
					'versions'       => $this->registry->get_versions(),
					'defaultVersion' => $this->settings['version'],
					'restUrl'        => esc_url_raw( rest_url() ),
					'nonce'          => wp_create_nonce( 'wp_rest' ),
				)
			)
		);
	}
}
