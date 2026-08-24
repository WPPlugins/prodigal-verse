<?php
/**
 * Settings page (§6): Settings -> Prodigal Verse.
 *
 * Exactly five fields (translation, auto-link, chapter-only, exclusion
 * list, two attribution toggles) plus usage instructions — nothing else
 * goes in the UI (FR-9.4); developer knobs are filters and constants.
 *
 * Attribution defaults are load-bearing for directory review
 * (guideline 10): chapter link ON (functional), badge OFF (credit).
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings page and option access.
 */
class Prodigal_Verse_Settings {

	const OPTION = 'prodigal_verse_settings';

	/** @var Prodigal_Verse_Provider_Registry */
	private $registry;

	/**
	 * Constructor.
	 *
	 * @param Prodigal_Verse_Provider_Registry $registry Provider registry.
	 */
	public function __construct( Prodigal_Verse_Provider_Registry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Default settings values.
	 */
	public static function defaults(): array {
		return array(
			'version'          => 'web',
			'autolink'         => true,
			'autolink_chapter' => false,
			'exclusions'       => '',
			'chapter_link'     => true,
			'badge'            => false,
		);
	}

	/**
	 * Saved settings merged over defaults.
	 */
	public static function get(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Registers WordPress hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
	}

	/**
	 * Adds the options page under Settings.
	 */
	public function add_page(): void {
		add_options_page(
			__( 'Prodigal Verse', 'prodigal-verse' ),
			__( 'Prodigal Verse', 'prodigal-verse' ),
			'manage_options',
			'prodigal-verse',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Registers the settings group and sanitizer.
	 */
	public function register_setting(): void {
		register_setting(
			'prodigal_verse',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * @param mixed $input Raw form input.
	 * @return array Clean settings.
	 */
	public function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$clean = self::defaults();

		$ids = array_column( $this->registry->get_versions(), 'id' );
		if ( isset( $input['version'] ) && in_array( $input['version'], $ids, true ) ) {
			$clean['version'] = $input['version'];
		}
		$clean['autolink']         = ! empty( $input['autolink'] );
		$clean['autolink_chapter'] = ! empty( $input['autolink_chapter'] );
		$clean['chapter_link']     = ! empty( $input['chapter_link'] );
		$clean['badge']            = ! empty( $input['badge'] );
		if ( isset( $input['exclusions'] ) ) {
			$clean['exclusions'] = implode(
				"\n",
				array_filter(
					array_map(
						'sanitize_text_field',
						explode( "\n", (string) $input['exclusions'] )
					)
				)
			);
		}
		return $clean;
	}

	/**
	 * Exclusion list as an array of phrases.
	 *
	 * @return string[]
	 */
	public static function exclusion_list(): array {
		$s = self::get();
		return array_filter( array_map( 'trim', explode( "\n", $s['exclusions'] ) ) );
	}

	/**
	 * Notice listing references that asked for an unbundled translation
	 * and fell back to the site default (FR-2.6).
	 */
	private function render_unknown_version_notice(): void {
		$log = Prodigal_Verse_Shortcode::unknown_version_log();
		if ( empty( $log ) ) {
			return;
		}
		$dismiss = wp_nonce_url(
			add_query_arg(
				array(
					'page'             => 'prodigal-verse',
					'pv_clear_unknown' => '1',
				),
				admin_url( 'options-general.php' )
			),
			'pv_clear_unknown'
		);
		?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'Some verses asked for a translation that isn’t installed.', 'prodigal-verse' ); ?></strong>
				<?php esc_html_e( 'They were shown in your default translation instead.', 'prodigal-verse' ); ?>
			</p>
			<ul style="list-style:disc;margin-left:2em">
				<?php foreach ( $log as $version => $entry ) : ?>
					<li>
						<?php
						printf(
							/* translators: 1: translation the author asked for, 2: the reference it appeared on. */
							esc_html__( '%1$s — first seen on %2$s', 'prodigal-verse' ),
							'<code>' . esc_html( $version ) . '</code>',
							'<code>' . esc_html( is_array( $entry ) && isset( $entry['ref'] ) ? $entry['ref'] : '' ) . '</code>'
						);
						?>
					</li>
				<?php endforeach; ?>
			</ul>
			<p>
				<a href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss this list', 'prodigal-verse' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Renders the settings screen.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// FR-2.6 dismiss action for the unknown-translation notice.
		if ( isset( $_GET['pv_clear_unknown'] )
			&& isset( $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'pv_clear_unknown' ) ) {
			Prodigal_Verse_Shortcode::clear_unknown_version_log();
		}

		$s = self::get();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Prodigal Verse', 'prodigal-verse' ); ?></h1>
			<?php $this->render_unknown_version_notice(); ?>
			<form action="options.php" method="post">
				<?php settings_fields( 'prodigal_verse' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="pv-version"><?php esc_html_e( 'Default Bible translation', 'prodigal-verse' ); ?></label>
						</th>
						<td>
							<select id="pv-version" name="<?php echo esc_attr( self::OPTION ); ?>[version]">
								<?php foreach ( $this->registry->get_versions() as $v ) : ?>
									<option value="<?php echo esc_attr( $v['id'] ); ?>" <?php selected( $s['version'], $v['id'] ); ?>>
										<?php
										echo esc_html(
											sprintf(
											/* translators: 1: translation name, 2: abbreviation. */
												__( '%1$s (%2$s)', 'prodigal-verse' ),
												$v['name'],
												$v['abbr']
											)
										);
										?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Automatically link Bible references', 'prodigal-verse' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[autolink]" value="1" <?php checked( $s['autolink'] ); ?>>
								<?php esc_html_e( 'Find Bible references I haven’t marked up and turn them into verse links.', 'prodigal-verse' ); ?>
							</label>
							<br>
							<label style="margin-left:1.5em;display:inline-block;margin-top:.5em">
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[autolink_chapter]" value="1" <?php checked( $s['autolink_chapter'] ); ?> <?php disabled( ! $s['autolink'] ); ?>>
								<?php esc_html_e( 'Also link whole-chapter references such as “Psalm 23” or “Romans 8”.', 'prodigal-verse' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="pv-exclusions"><?php esc_html_e( 'Never link these', 'prodigal-verse' ); ?></label>
						</th>
						<td>
							<textarea id="pv-exclusions" name="<?php echo esc_attr( self::OPTION ); ?>[exclusions]" rows="4" cols="40"><?php echo esc_textarea( $s['exclusions'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One phrase per line. Useful if a name or number on your site is being matched by mistake.', 'prodigal-verse' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Show “Read full chapter” link', 'prodigal-verse' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[chapter_link]" value="1" <?php checked( $s['chapter_link'] ); ?>>
								<?php esc_html_e( 'Include a link to read the full chapter on prodigal.org. Opens in a new tab.', 'prodigal-verse' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Show Prodigal attribution', 'prodigal-verse' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[badge]" value="1" <?php checked( $s['badge'] ); ?>>
								<?php esc_html_e( 'Show the Prodigal logo and credit in verse tooltips. Optional — it helps support development of this free plugin.', 'prodigal-verse' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'How to Use It', 'prodigal-verse' ); ?></h2>
			<p><?php esc_html_e( 'References you have already written — like John 3:16 — are linked automatically. Nothing to do.', 'prodigal-verse' ); ?></p>
			<p><?php esc_html_e( 'To hang a verse on your own words instead of the citation, wrap any phrase in the Prodigal Verse shortcode:', 'prodigal-verse' ); ?></p>
			<p><code>[prodigal_verse ref="John 3:16"]for God so loved the world[/prodigal_verse]</code></p>
			<p><?php esc_html_e( 'Pick a translation for a single verse:', 'prodigal-verse' ); ?>
				<code>[prodigal_verse ref="John 3:16" version="KJV"]…[/prodigal_verse]</code></p>
			<p><?php esc_html_e( 'Ranges and multiple passages work too:', 'prodigal-verse' ); ?>
				<code>[prodigal_verse ref="Ephesians 2:8-9"]…[/prodigal_verse]</code>
				<code>[prodigal_verse ref="John 3:16; Romans 5:8"]…[/prodigal_verse]</code></p>
			<p><?php esc_html_e( 'Bundled translation IDs: web (World English Bible), kjv (King James Version), bsb (Berean Standard Bible).', 'prodigal-verse' ); ?></p>
			<p><?php esc_html_e( 'The “Insert Bible Verse” button in the editor toolbar does all of this for you. Where available, [verse] also works as a shorthand.', 'prodigal-verse' ); ?></p>
			<p>
				<?php esc_html_e( 'Try it — hover this: ', 'prodigal-verse' ); ?>
				<?php echo do_shortcode( '[prodigal_verse ref="John 3:16"]a live example[/prodigal_verse]' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</p>
		</div>
		<?php
	}
}
