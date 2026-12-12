<?php declare( strict_types=1 );

namespace Acme\PersonaShared;

use Acme\PersonaShared\Scoped\DeepWebSolutions\Framework\Shared\Result\AbstractResult;
use Acme\PersonaShared\Scoped\DeepWebSolutions\Framework\Shared\Result\Failure;
use Acme\PersonaShared\Scoped\DeepWebSolutions\Framework\Shared\Result\Success;

/**
 * Looks values up by their keys.
 *
 * @since   1.0.0
 * @version 1.0.0
 */
final readonly class Catalog {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @param   array<string, string> $values The values, keyed by their keys.
	 */
	public function __construct(
		public array $values
	) {}

	// endregion

	// region METHODS

	/**
	 * Returns the value the key holds, or the failure that says why it holds none.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @param   string $key The key.
	 *
	 * @return  AbstractResult<string, EmptyKey|UnknownKey>
	 */
	#[\NoDiscard]
	public function find( string $key ): AbstractResult {
		if ( '' === $key ) {
			return Failure::from( new EmptyKey() );
		}

		return isset( $this->values[ $key ] ) ? Success::from( $this->values[ $key ] ) : Failure::from( new UnknownKey( $key ) );
	}

	/**
	 * Returns what a lookup of the key found, in words.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @param   string $key The key.
	 *
	 * @return  string
	 */
	public function describe( string $key ): string {
		$found = $this->find( $key );
		if ( $found->is_success() ) {
			return "found $found->value";
		}

		return $found->error instanceof EmptyKey ? 'empty key' : "unknown {$found->error->key}";
	}

	// endregion
}
