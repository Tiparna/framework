<?php declare( strict_types=1 );

namespace Tiparna\Framework\Settings\EditScreen;

use Tiparna\Framework\Core\Shared\Exception\InvalidArgumentException;

\defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the values an object form keeps for each object it edits.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
interface ObjectStoreInterface {
	/**
	 * Returns the object's stored values under those of the keys it has, so that a stored empty value differs from an absent key.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int          $object_id The object's id.
	 * @param   list<string> $keys      The keys to read.
	 *
	 * @return  array<string, mixed>
	 */
	public function get_values( int $object_id, array $keys ): array;

	/**
	 * Stores the values under their keys for the object, each as given and each a scalar, null or an array of them.
	 *
	 * The form shows the error's message to the user who saved. WordPress and WooCommerce often report no failed write, so a store that writes through them reads the values back.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int                                     $object_id The object's id.
	 * @param   array<string, scalar|array<mixed>|null> $values    The values, keyed by their keys.
	 *
	 * @throws  InvalidArgumentException Thrown when a value holds anything but scalars, null and arrays, before any value is stored.
	 *
	 * @return  true|\WP_Error True once every value is stored, or an error that tells the user what was not.
	 */
	public function update_values( int $object_id, array $values ): true|\WP_Error;
}
