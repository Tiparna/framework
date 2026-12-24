<?php declare( strict_types=1 );

namespace Tiparna\Framework\Settings\EditScreen\Stores;

use Tiparna\Framework\Core\Infrastructure\Storage\StoredData;
use Tiparna\Framework\Settings\EditScreen\ObjectStoreInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Keeps an object form's values as the object's metadata, one meta key per field.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class MetadataStore implements ObjectStoreInterface {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $meta_type The metadata API's type of the objects, such as post, user or term.
	 */
	public function __construct(
		protected string $meta_type
	) {}

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_values( int $object_id, array $keys ): array {
		$values = array();
		foreach ( $keys as $key ) {
			$value = get_metadata_raw( $this->meta_type, $object_id, $key, true ); // A NULL row reads as absent, as the metadata API reads it, where get_metadata() would return the registered default.
			if ( ! \is_null( $value ) ) {
				$values[ $key ] = $value;
			}
		}

		return $values;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function update_values( int $object_id, array $values ): true|\WP_Error {
		StoredData::check_values( $values ); // The metadata API rewrites an object's public properties as it unslashes them.
		$stored = true;
		foreach ( $values as $key => $value ) {
			// The metadata API unslashes what it is given, which would strip a value's own backslashes.
			if ( false === update_metadata( $this->meta_type, $object_id, $key, wp_slash( $value ) ) ) {
				// It returns false for an unchanged value as well as for a failed write, and what it stores passes the key's registered sanitization.
				$expected = sanitize_meta( $key, $value, $this->meta_type, get_object_subtype( $this->meta_type, $object_id ) );
				$stored   = $stored && ( \is_scalar( $expected ) ? (string) $expected : $expected ) === get_metadata_raw( $this->meta_type, $object_id, $key, true );
			}
		}

		return $stored ? true : new \WP_Error( 'not_saved', __( 'Some of the values could not be saved. Try again.', 'tiparna-framework' ) );
	}

	// endregion
}
