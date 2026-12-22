<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Unit;

use Composer\Semver\Constraint\Constraint;
use Composer\Semver\VersionParser;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class NpmOverridesTest extends TestCase {
	protected const string ROOT = __DIR__ . '/../../';

	public function test_every_override_lifts_a_package_that_a_dependent_still_holds_below_it(): void {
		$manifest = \json_decode( (string) \file_get_contents( self::ROOT . 'package.json' ), true, flags: \JSON_THROW_ON_ERROR );
		$lock     = \json_decode( (string) \file_get_contents( self::ROOT . 'package-lock.json' ), true, flags: \JSON_THROW_ON_ERROR );
		self::assertIsArray( $manifest );
		self::assertIsArray( $lock );
		self::assertIsArray( $lock['packages'] ?? null );

		$parser = new VersionParser();
		foreach ( $manifest['overrides'] ?? array() as $key => $value ) {
			// A nested entry scopes its override to the dependents below the package its key names.
			$rules = \is_array( $value ) ? \array_map( static fn ( string $range ): array => array( $key, $range ), $value ) : array( $key => array( '', $value ) );
			foreach ( $rules as $name => list( $parent, $range ) ) {
				$floor   = new Constraint( '>=', $parser->parseConstraints( $range )->getLowerBound()->getVersion() );
				$holding = array();
				foreach ( $lock['packages'] as $path => $package ) {
					$wanted = $package['dependencies'][ $name ] ?? $package['optionalDependencies'][ $name ] ?? null;
					if ( '' !== $path && ( '' === $parent || \str_ends_with( $path, "node_modules/$parent" ) ) && \is_string( $wanted ) && ! $parser->parseConstraints( $wanted )->matches( $floor ) ) {
						$holding[] = $path;
					}
				}

				self::assertNotSame( array(), $holding, \sprintf( 'Every package that requires %1$s%2$s now allows %3$s, so its override in package.json can go.', $name, '' === $parent ? '' : " under $parent", $range ) );
			}
		}
	}
}
