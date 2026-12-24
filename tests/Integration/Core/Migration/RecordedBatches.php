<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Core\Migration;

use Tiparna\Framework\Core\Migration\BatchedMigrationStepInterface;

final class RecordedBatches implements BatchedMigrationStepInterface {
	public int $processed = 0;

	public array $last_ids = array();

	public function __construct(
		protected int $batches,
		protected ?\Closure $after_each = null
	) {}

	#[\Override]
	public function process_batch( int $last_id ): ?int {
		++$this->processed;
		$this->last_ids[] = $last_id;
		if ( ! \is_null( $this->after_each ) ) {
			( $this->after_each )( $this->processed );
		}

		return $last_id + 1 < $this->batches ? $last_id + 1 : null;
	}
}
