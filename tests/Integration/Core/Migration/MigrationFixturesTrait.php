<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Core\Migration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Tiparna\Framework\Core\Infrastructure\Storage\OptionRows;
use Tiparna\Framework\Core\PluginIdentity;

trait MigrationFixturesTrait {
	protected PluginIdentity $identity;

	protected string $option;

	protected string $hook_root;

	// The slug differs from the prefix, so a row tells the runner's hook from its stored names.
	#[Before]
	protected function use_a_fresh_identity(): void {
		$suffix          = \bin2hex( \random_bytes( 4 ) );
		$this->identity  = new PluginIdentity( \dirname( __DIR__, 3 ) . '/Fixtures/Core/acme-boot.php', "acme-runner-$suffix", "acme_db_$suffix" );
		$this->option    = "acme_db_{$suffix}_revision";
		$this->hook_root = "acme_runner_$suffix";

		// The runner runs a batched step only once its plugin has booted.
		do_action( "$this->hook_root/boot/succeeded" );
	}

	#[After]
	protected function delete_runner_options(): void {
		foreach ( array( '', '_error', '_high_water', '_first_run', '_lock', '_position' ) as $suffix ) {
			delete_option( $this->option . $suffix );
		}
	}

	protected function get_lock(): mixed {
		return OptionRows::get( "{$this->option}_lock" )?->value;
	}

	protected function age_lock(): void {
		update_option( "{$this->option}_lock", array( 'time' => \time() - 601 ) + $this->get_lock(), false );
	}
}
