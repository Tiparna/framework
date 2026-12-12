<?php declare( strict_types=1 );

namespace Acme\PersonaShared;

use Acme\PersonaShared\Scoped\DeepWebSolutions\Framework\Shared\Serialization\ArrayableInterface;
use Acme\PersonaShared\Scoped\DeepWebSolutions\Framework\Shared\ValueObject\AbstractValueObject;

/**
 * A point on a plane, equal to any point with the same coordinates and stored as its coordinates.
 *
 * @since   1.0.0
 * @version 1.0.0
 */
final readonly class Point extends AbstractValueObject implements ArrayableInterface {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @param   int $x The horizontal coordinate.
	 * @param   int $y The vertical coordinate.
	 */
	public function __construct(
		public int $x,
		public int $y
	) {}

	// endregion

	// region INHERITED METHODS

	/**
	 * Returns the point's coordinates.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @return  array{x: int, y: int}
	 */
	#[\Override]
	public function to_array(): array {
		return array(
			'x' => $this->x,
			'y' => $this->y,
		);
	}

	// endregion

	// region FACTORY METHODS

	/**
	 * Returns the point that a row of coordinates describes, or null when either coordinate is not an integer.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @param   array<mixed> $row The row.
	 *
	 * @return  self|null
	 */
	#[\Override]
	public static function from_array( array $row ): ?self {
		return \is_int( $row['x'] ?? null ) && \is_int( $row['y'] ?? null ) ? new self( $row['x'], $row['y'] ) : null;
	}

	// endregion
}
