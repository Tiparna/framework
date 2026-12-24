<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Unit\Core;

use DI\ContainerBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface as PsrContainerInterface;
use Tiparna\Framework\Core\ComponentInterface;
use Tiparna\Framework\Core\CompositeComponentInterface;
use Tiparna\Framework\Core\ConditionalComponentInterface;
use Tiparna\Framework\Core\PluginKernel;
use Tiparna\Framework\Core\Shared\Exception\LogicException;
use Tiparna\Framework\Tests\Fixtures\Core\GatedOutComposite;
use Tiparna\Framework\Tests\Fixtures\Core\UnloadableComponent;

final class Journal {
	public array $entries = array();
}

abstract class RecordingComponent implements ComponentInterface {
	public function __construct(
		protected Journal $journal
	) {
		$this->record( 'construct' );
	}

	#[\Override]
	public function register_hooks(): void {
		$this->record( 'register' );
	}

	protected function record( string $event ): void {
		$this->journal->entries[] = "$event " . \substr( (string) \strrchr( static::class, '\\' ), 1 );
	}
}

final class CompositeA extends RecordingComponent implements CompositeComponentInterface {
	#[\Override]
	public static function get_child_component_classes(): array {
		return array( ComponentB::class, ComponentC::class );
	}
}

final class ComponentB extends RecordingComponent {}

final class ComponentC extends RecordingComponent {}

final class ComponentD extends RecordingComponent {}

final class CompositeP extends RecordingComponent implements CompositeComponentInterface {
	#[\Override]
	public static function get_child_component_classes(): array {
		return array( LoadingL1::class, GatedOutL2::class, UngatedL3::class );
	}
}

final class LoadingL1 extends RecordingComponent implements ConditionalComponentInterface {
	#[\Override]
	public static function should_load(): bool {
		return true;
	}
}

final class GatedOutL2 extends RecordingComponent implements ConditionalComponentInterface {
	#[\Override]
	public static function should_load(): bool {
		return false;
	}
}

final class UngatedL3 extends RecordingComponent {}

final class ConditionalOnly implements ConditionalComponentInterface {
	public function __construct(
		protected Journal $journal
	) {}

	#[\Override]
	public static function should_load(): bool {
		return true;
	}

	#[\Override]
	public function register_hooks(): void {
		$this->journal->entries[] = 'register ConditionalOnly';
	}
}

final class CycleStart extends RecordingComponent implements CompositeComponentInterface {
	#[\Override]
	public static function get_child_component_classes(): array {
		return array( CycleEnd::class );
	}
}

final class CycleEnd extends RecordingComponent implements CompositeComponentInterface {
	#[\Override]
	public static function get_child_component_classes(): array {
		return array( CycleStart::class );
	}
}

final class ThrowingComponent extends RecordingComponent {
	public function __construct(
		Journal $journal
	) {
		throw new \RuntimeException( 'Construction failed.' );
	}
}

#[CoversClass( PluginKernel::class )]
final class PluginKernelTest extends TestCase {
	public static function invalid_trees(): array {
		return array(
			'repeated-root'    => array( array( ComponentD::class, ComponentD::class ), "Component '" . ComponentD::class . "' appears twice in the tree." ),
			'repeated-child'   => array( array( CompositeA::class, ComponentB::class ), "Component '" . ComponentB::class . "' appears twice in the tree." ),
			'gated-out-repeat' => array( array( GatedOutL2::class, GatedOutL2::class ), "Component '" . GatedOutL2::class . "' appears twice in the tree." ),
			'cycle'            => array( array( CycleStart::class ), "Component '" . CycleStart::class . "' appears twice in the tree." ),
			'plain-class'      => array( array( ComponentD::class, Journal::class ), "Class '" . Journal::class . "' does not implement ComponentInterface." ),
		);
	}

	public static function failing_constructions(): array {
		return array(
			'definition'  => array( array( ComponentD::class => static fn (): never => throw new \RuntimeException( 'Construction failed.' ) ), ComponentD::class ),
			'constructor' => array( array(), ThrowingComponent::class ),
		);
	}

	public function test_boot_constructs_every_component_depth_first_before_registering_any(): void {
		$journal = new Journal();
		$kernel  = new PluginKernel( self::container( $journal ) );

		$kernel->boot( array( CompositeA::class, ComponentD::class ) );

		self::assertSame(
			array( 'construct CompositeA', 'construct ComponentB', 'construct ComponentC', 'construct ComponentD', 'register CompositeA', 'register ComponentB', 'register ComponentC', 'register ComponentD' ),
			$journal->entries
		);
	}

	public function test_a_second_boot_adds_disjoint_roots(): void {
		$journal = new Journal();
		$kernel  = new PluginKernel( self::container( $journal ) );

		$kernel->boot( array( ComponentD::class ) );
		$kernel->boot( array( CompositeA::class ) );

		self::assertSame(
			array( 'construct ComponentD', 'register ComponentD', 'construct CompositeA', 'construct ComponentB', 'construct ComponentC', 'register CompositeA', 'register ComponentB', 'register ComponentC' ),
			$journal->entries
		);
	}

	public function test_a_second_boot_reaching_a_class_already_walked_throws_before_it_registers_anything(): void {
		$journal = new Journal();
		$kernel  = new PluginKernel( self::container( $journal ) );
		$kernel->boot( array( CompositeA::class ) );

		$thrown = self::boot_and_catch( $kernel, array( ComponentD::class, ComponentB::class ) );

		self::assertInstanceOf( LogicException::class, $thrown );
		self::assertSame( "Component '" . ComponentB::class . "' appears twice in the tree.", $thrown->getMessage() );
		self::assertSame( array( 'register CompositeA', 'register ComponentB', 'register ComponentC' ), \array_values( \preg_grep( '/^register /', $journal->entries ) ?: array() ) );
	}

	public function test_a_gated_out_composite_is_autoloaded_and_skipped_and_its_children_are_never_autoloaded(): void {
		$kernel = new PluginKernel( self::container( new Journal(), array( GatedOutComposite::class => static fn (): never => throw new \RuntimeException( 'GatedOutComposite was constructed.' ) ) ) );
		self::assertFalse( \class_exists( GatedOutComposite::class, false ) );

		$kernel->boot( array( GatedOutComposite::class ) );

		self::assertTrue( \class_exists( GatedOutComposite::class, false ) );
		self::assertSame( array( GatedOutComposite::class ), $kernel->skipped );
		self::assertFalse( \class_exists( UnloadableComponent::class, false ) );
	}

	public function test_a_gated_out_child_is_skipped_while_its_siblings_load(): void {
		$journal = new Journal();
		$kernel  = new PluginKernel( self::container( $journal ) );

		$kernel->boot( array( CompositeP::class ) );

		self::assertSame(
			array( 'construct CompositeP', 'construct LoadingL1', 'construct UngatedL3', 'register CompositeP', 'register LoadingL1', 'register UngatedL3' ),
			$journal->entries
		);
		self::assertSame( array( GatedOutL2::class ), $kernel->skipped );
	}

	public function test_a_class_that_implements_only_the_conditional_interface_boots_as_a_component(): void {
		$journal = new Journal();

		new PluginKernel( self::container( $journal ) )->boot( array( ConditionalOnly::class ) );

		self::assertSame( array( 'register ConditionalOnly' ), $journal->entries );
	}

	#[DataProvider( 'invalid_trees' )]
	public function test_an_invalid_tree_throws_before_any_component_registers( array $roots, string $message ): void {
		$journal = new Journal();

		$thrown = self::boot_and_catch( new PluginKernel( self::container( $journal ) ), $roots );

		self::assertInstanceOf( LogicException::class, $thrown );
		self::assertSame( $message, $thrown->getMessage() );
		self::assertSame( array(), \preg_grep( '/^register /', $journal->entries ) );
	}

	#[DataProvider( 'failing_constructions' )]
	public function test_a_failing_construction_propagates_before_any_component_registers( array $definitions, string $failing ): void {
		$journal = new Journal();

		$thrown = self::boot_and_catch( new PluginKernel( self::container( $journal, $definitions ) ), array( CompositeA::class, $failing ) );

		self::assertInstanceOf( \RuntimeException::class, $thrown );
		self::assertSame( 'Construction failed.', $thrown->getMessage() );
		self::assertSame( array( 'construct CompositeA', 'construct ComponentB', 'construct ComponentC' ), $journal->entries );
	}

	public function test_an_entry_of_another_class_throws_before_any_component_registers(): void {
		$journal = new Journal();
		$kernel  = new PluginKernel( self::container( $journal, array( ComponentD::class => static fn ( Journal $journal ): UngatedL3 => new UngatedL3( $journal ) ) ) );

		$thrown = self::boot_and_catch( $kernel, array( CompositeA::class, ComponentD::class ) );

		self::assertInstanceOf( LogicException::class, $thrown );
		self::assertStringContainsString( "'" . UngatedL3::class . "'", $thrown->getMessage() );
		self::assertSame( array( 'construct CompositeA', 'construct ComponentB', 'construct ComponentC', 'construct UngatedL3' ), $journal->entries );
	}

	protected static function container( Journal $journal, array $definitions = array() ): PsrContainerInterface {
		return new ContainerBuilder()->addDefinitions( array( Journal::class => $journal ), $definitions )->build();
	}

	protected static function boot_and_catch( PluginKernel $kernel, array $roots ): \Throwable {
		try {
			$kernel->boot( $roots );
		} catch ( \Throwable $thrown ) {
			return $thrown;
		}

		self::fail( 'boot() did not throw.' );
	}
}
