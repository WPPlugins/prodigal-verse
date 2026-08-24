<?php
/**
 * Internal REST route for the editor modal preview (FR-3.4).
 *
 * Reads from local files only — no external request. Requires
 * edit_posts and a valid nonce (enforced by cookie auth + permission
 * callback).
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Internal REST preview route for the editor modal.
 */
class Prodigal_Verse_Rest {

	/** @var Prodigal_Verse_Reference_Parser */
	private $parser;

	/** @var Prodigal_Verse_Provider_Registry */
	private $registry;

	/** @var string */
	private $default_version;

	/**
	 * Constructor.
	 *
	 * @param Prodigal_Verse_Reference_Parser  $parser Reference parser.
	 * @param Prodigal_Verse_Provider_Registry $registry Provider registry.
	 * @param string                           $default_version Site default translation ID.
	 */
	public function __construct(
		Prodigal_Verse_Reference_Parser $parser,
		Prodigal_Verse_Provider_Registry $registry,
		string $default_version
	) {
		$this->parser          = $parser;
		$this->registry        = $registry;
		$this->default_version = $default_version;
	}

	/**
	 * Registers WordPress hooks.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Registers the REST routes.
	 */
	public function routes(): void {
		register_rest_route(
			'prodigal-verse/v1',
			'/preview',
			array(
				'methods'             => 'GET',
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'ref'     => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'version' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
				),
				'callback'            => array( $this, 'preview' ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function preview( $request ) {
		$refs = $this->parser->parse( (string) $request['ref'] );
		if ( null === $refs ) {
			return new WP_Error(
				'pv_unparseable',
				__( 'That reference could not be understood.', 'prodigal-verse' ),
				array( 'status' => 400 )
			);
		}

		$version = $request['version'] ? (string) $request['version'] : $this->default_version;
		if ( null === $this->registry->for_version( $version ) ) {
			$version = $this->default_version;
		}

		$passages = array();
		foreach ( $refs as $ref ) {
			$passage = $this->registry->get_passage( $ref, $version );
			if ( null === $passage ) {
				return new WP_Error(
					'pv_not_found',
					sprintf(
						/* translators: %s: reference display. */
						__( '“%s” was not found in this translation.', 'prodigal-verse' ),
						$ref['display']
					),
					array( 'status' => 404 )
				);
			}
			$passages[] = array(
				'display' => $passage->display,
				'osis'    => $passage->osis,
				'text'    => $passage->text(),
				'abbr'    => $passage->version_abbr,
				'name'    => $passage->version_name,
			);
		}

		return rest_ensure_response(
			array(
				'version'  => $version,
				'passages' => $passages,
			)
		);
	}
}
