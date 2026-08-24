<?php
/**
 * Provider registry (FR-11.2): routes lookups by translation.
 *
 * @package Prodigal_Verse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Routes verse lookups to the provider that owns each translation.
 */
class Prodigal_Verse_Provider_Registry {

	/** @var Prodigal_Verse_Verse_Provider[] */
	private $providers = array();

	/**
	 * Registers WordPress hooks.
	 *
	 * @param Prodigal_Verse_Verse_Provider $provider Provider to register.
	 */
	public function register( Prodigal_Verse_Verse_Provider $provider ): void {
		$this->providers[] = $provider;
	}

	/**
	 * @param string $version_id Translation ID.
	 * @return Prodigal_Verse_Verse_Provider|null
	 */
	public function for_version( string $version_id ): ?Prodigal_Verse_Verse_Provider {
		foreach ( $this->providers as $provider ) {
			if ( $provider->supports( $version_id ) ) {
				return $provider;
			}
		}
		return null;
	}

	/**
	 * Resolves a passage through the provider that owns the translation.
	 *
	 * @param array  $ref Parsed reference array.
	 * @param string $version_id Translation ID.
	 */
	public function get_passage( array $ref, string $version_id ): ?Prodigal_Verse_Passage {
		$provider = $this->for_version( $version_id );
		return $provider ? $provider->get_passage( $ref, $version_id ) : null;
	}

	/**
	 * Union of every provider's translations, manifest-shaped.
	 *
	 * @return array[]
	 */
	public function get_versions(): array {
		$seen = array();
		foreach ( $this->providers as $provider ) {
			foreach ( $provider->get_versions() as $v ) {
				if ( isset( $v['id'] ) && ! isset( $seen[ $v['id'] ] ) ) {
					$seen[ $v['id'] ] = $v;
				}
			}
		}
		return array_values( $seen );
	}
}
