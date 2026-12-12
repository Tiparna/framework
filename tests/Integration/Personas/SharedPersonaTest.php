<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Tests\Integration\Personas;

use DeepWebSolutions\Framework\Tests\Support\RunsProcessesTrait;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class SharedPersonaTest extends TestCase {
	use RunsProcessesTrait;

	protected const string BUILD = __DIR__ . '/../../Fixtures/personas/shared';

	// The script runs in its own PHP process, so WordPress never loads beside the scoped shared package.
	public function test_the_scoped_package_parses_versions_throws_its_mirrors_matches_and_narrows_results_and_compares_and_round_trips_value_objects_in_plain_php(): void {
		self::assertFileExists( self::BUILD . '/vendor-prefixed/scoper-autoload.php', 'Build personas/shared first with `composer fixtures:build`.' );

		list( $exit_code, $output, $errors ) = self::run_process( array( \PHP_BINARY, self::BUILD . '/run.php' ) );
		self::assertSame( 0, $exit_code, $errors . $output );

		self::assertSame(
			array(
				'wordpress' => false,
				'version'   => array( '2.1.0-rc.1', 1 ),
				'rejected'  => 'Acme\\PersonaShared\\Scoped\\DeepWebSolutions\\Framework\\Shared\\Exception\\InvalidArgumentException',
				'results'   => array( 'found acme', 'unknown acme' ),
				'narrowed'  => array( 'found box', 'unknown other', 'empty key' ),
				'equality'  => array( true, false ),
				'arrayable' => array(
					array(
						'x' => 1,
						'y' => 2,
					),
					true,
					null,
				),
			),
			\json_decode( $output, true, flags: \JSON_THROW_ON_ERROR )
		);
	}
}
