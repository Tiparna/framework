<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Tests\Integration\Core\Migration;

use DeepWebSolutions\Framework\Core\Migration\BatchedMigrationStepInterface;

final class RecordedBatches implements BatchedMigrationStepInterface {
	public int $processed = 0;

	public function __construct(
		protected int $batches,
		protected ?\Closure $after_each = null
	) {}

	#[\Override]
	public function process_batch(): bool {
		++$this->processed;
		if ( ! \is_null( $this->after_each ) ) {
			( $this->after_each )( $this->processed );
		}

		return $this->processed < $this->batches;
	}
}
