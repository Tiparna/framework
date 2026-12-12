<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Tests\Support;

use PHPUnit\Framework\Attributes\After;

trait CapturesErrorLogTrait {
	protected ?string $error_log_file = null;

	protected string|false $previous_error_log = false;

	protected function redirect_error_log(): void {
		$this->error_log_file     = (string) \tempnam( \sys_get_temp_dir(), 'acme-log-' );
		$this->previous_error_log = \ini_set( 'error_log', $this->error_log_file );
	}

	protected function read_error_log(): string {
		return (string) \file_get_contents( (string) $this->error_log_file );
	}

	// A Unit test, which runs without WordPress, uses the trait too, so the file goes through unlink() rather than wp_delete_file().
	#[After]
	protected function restore_error_log(): void {
		if ( ! \is_null( $this->error_log_file ) ) {
			\ini_set( 'error_log', (string) $this->previous_error_log );
			\unlink( $this->error_log_file );
			$this->error_log_file = null;
		}
	}
}
