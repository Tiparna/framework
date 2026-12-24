<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Support;

// The using test isolates storage, whose prefix each field's id starts with.
trait DeclaresFieldsTrait {
	protected function field( string $type, string $name, array $keys = array() ): array {
		return $keys + array(
			'type'  => $type,
			'id'    => "{$this->prefix}_$name",
			'title' => \ucfirst( $name ),
		);
	}
}
