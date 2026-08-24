<?php
/**
 * Conditional front-end assets (FR-4.4, NFR-1.7).
 *
 * Nothing is enqueued up front. The renderer knows by the footer
 * whether the page contains at least one verse; only then are the
 * tooltip CSS (inlined — it is under 4 KB) and JS (deferred) emitted,
 * along with the JSON island. Pages without verses ship zero bytes.
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Conditionally emits front-end assets for pages containing verses.
 */
class Prodigal_Verse_Assets {

	/** @var Prodigal_Verse_Renderer */
	private $renderer;

	/** @var string */
	private $plugin_url;

	/** @var string */
	private $plugin_dir;

	/** @var string */
	private $version;

	/**
	 * Constructor.
	 *
	 * @param Prodigal_Verse_Renderer $renderer Markup renderer.
	 * @param string                  $plugin_url Plugin base URL.
	 * @param string                  $plugin_dir Plugin base path.
	 * @param string                  $version Plugin version string.
	 */
	public function __construct( Prodigal_Verse_Renderer $renderer, string $plugin_url, string $plugin_dir, string $version ) {
		$this->renderer   = $renderer;
		$this->plugin_url = rtrim( $plugin_url, '/' ) . '/';
		$this->plugin_dir = rtrim( $plugin_dir, '/' ) . '/';
		$this->version    = $version;
	}

	/**
	 * Registers WordPress hooks.
	 */
	public function register(): void {
		// Register early so wp_print_scripts can resolve it from the footer.
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_footer', array( $this, 'print_footer' ), 20 );
		// The settings page renders a live demo tooltip (FR-9.2), so the
		// island and assets must also print in admin. print_footer emits
		// nothing on admin screens without a rendered verse.
		add_action( 'admin_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'admin_footer', array( $this, 'print_footer' ), 20 );
	}

	/**
	 * Registers the tooltip script handle.
	 */
	public function register_assets(): void {
		wp_register_script(
			'prodigal-verse-tooltip',
			$this->plugin_url . 'assets/js/tooltip.js',
			array(),
			$this->version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Footer: emit island + assets only when the page rendered verses.
	 */
	public function print_footer(): void {
		if ( ! $this->renderer->has_output() ) {
			return;
		}

		echo $this->renderer->island_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON island, encoded by wp_json_encode with HEX flags.

		$css_path = $this->plugin_dir . 'assets/css/tooltip.css';
		if ( is_readable( $css_path ) ) {
			// NFR-1.7: under 4 KB, so inline instead of a render-blocking request.
			$css = file_get_contents( $css_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			printf( '<style id="pv-tooltip-css">%s</style>', $css ); // phpcs:ignore WordPress.Security.EscapeOutput -- static plugin CSS.
		}

		wp_enqueue_script( 'prodigal-verse-tooltip' );
		wp_print_scripts( 'prodigal-verse-tooltip' );
	}
}
