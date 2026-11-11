<?php
/**
 * Plugin Name:       Bible Verse Tooltips – Prodigal Verse
 * Plugin URI:        https://prodigal.org/prodigal-verse-bible-verse-tooltips/
 * Description:       Bible verses appear on hover. Three translations included, and the plugin makes no external requests at all — it works fully offline.
 * Version:           1.0.3
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Prodigal
 * Author URI:        https://prodigal.org/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       prodigal-verse
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

define( 'PRODIGAL_VERSE_VERSION', '1.0.3' );
define( 'PRODIGAL_VERSE_FILE', __FILE__ );
define( 'PRODIGAL_VERSE_DIR', plugin_dir_path( __FILE__ ) );

require PRODIGAL_VERSE_DIR . 'includes/class-reference-parser.php';
require PRODIGAL_VERSE_DIR . 'includes/class-passage.php';
require PRODIGAL_VERSE_DIR . 'includes/interface-verse-provider.php';
require PRODIGAL_VERSE_DIR . 'includes/class-local-file-provider.php';
require PRODIGAL_VERSE_DIR . 'includes/class-provider-registry.php';
require PRODIGAL_VERSE_DIR . 'includes/class-renderer.php';
require PRODIGAL_VERSE_DIR . 'includes/class-shortcode.php';
require PRODIGAL_VERSE_DIR . 'includes/class-autolinker.php';
require PRODIGAL_VERSE_DIR . 'includes/class-assets.php';
require PRODIGAL_VERSE_DIR . 'includes/class-settings.php';
require PRODIGAL_VERSE_DIR . 'includes/class-rest.php';
require PRODIGAL_VERSE_DIR . 'includes/class-plugin.php';

Prodigal_Verse_Plugin::boot();
