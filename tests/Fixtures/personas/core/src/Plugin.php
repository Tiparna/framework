<?php declare( strict_types=1 );

namespace Acme\PersonaCore;

use Acme\PersonaCore\Scoped\DI\Container;
use Acme\PersonaCore\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\Capability\CapabilityGrants;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\Infrastructure\Logging\ErrorLogLogger;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\Scheduler;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\SchedulerInterface;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\PluginBoot;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\PluginKernel;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\PluginRequirements;

\defined( 'ABSPATH' ) || exit;

/**
 * Composes the plugin from its logger, scheduler, migrations and components, inside the framework's boot boundary.
 *
 * @since   1.0.0
 * @version 1.0.0
 */
final class Plugin {
	// region FIELDS AND CONSTANTS

	/**
	 * The plugin's slug, which is also its text domain, its log source and, in snake case, the root of its hook names.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     string
	 */
	public const string SLUG = 'acme-persona-core';

	/**
	 * The prefix of the names the plugin stores its data under, and its Action Scheduler group.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     string
	 */
	public const string PREFIX = 'acme_pc';

	/**
	 * The top-level components, in hook-registration order.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     list<class-string>
	 */
	public const array COMPONENTS = array(
		Scheduler::class,
		AdminNotices::class,
		CapabilityGrants::class,
		Greeting::class,
	);

	/**
	 * The plugin's stored data by kind, which uninstall and deactivation read.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     array{option_prefixes: list<non-empty-string>, user_meta_site_prefixes: list<non-empty-string>, user_meta_global: list<non-empty-string>, user_meta_global_prefixes: list<non-empty-string>, network_options: list<non-empty-string>, capabilities: list<non-empty-string>, scheduled_hooks: list<non-empty-string>, as_groups: list<non-empty-string>}
	 */
	public const array FOOTPRINT = array(
		'option_prefixes'           => array( self::PREFIX . '_', '_transient_' . self::PREFIX . '_', '_transient_timeout_' . self::PREFIX . '_' ),
		'user_meta_site_prefixes'   => array( self::PREFIX . '_' ),
		'user_meta_global'          => array( 'acme_greeting' ),
		'user_meta_global_prefixes' => array( self::PREFIX . '_' ),
		'network_options'           => array( 'acme_pc_network_notices' ),
		'capabilities'              => array( Capabilities::VIEW_GREETING ),
		'scheduled_hooks'           => array( 'acme_persona_core/migration/run' ),
		'as_groups'                 => array( self::PREFIX ),
	);

	/**
	 * The boot boundary, whose status tells whether the plugin booted.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     PluginBoot
	 */
	public readonly PluginBoot $boundary;

	/**
	 * The scheduler of the plugin's background work, which the migration runner continues through.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     Scheduler
	 */
	public readonly Scheduler $scheduler;

	/**
	 * The migration runner, once the composition built it.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     MigrationRunner|null
	 */
	protected(set) ?MigrationRunner $migrations = null;

	/**
	 * The kernel, once the composition built it, which tells which components their gates kept off.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     PluginKernel|null
	 */
	protected(set) ?PluginKernel $kernel = null;

	/**
	 * The logger every part of the plugin writes to.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     PsrLoggerInterface
	 */
	protected readonly PsrLoggerInterface $logger;

	/**
	 * The plugin's identity, which every framework class the root builds takes.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     PluginIdentity
	 */
	protected readonly PluginIdentity $identity;

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 */
	public function __construct() {
		$this->identity  = new PluginIdentity( ACME_PC_FILE, self::SLUG, self::PREFIX );
		$this->logger    = new ErrorLogLogger( $this->identity );
		$this->scheduler = new Scheduler( $this->identity, $this->logger );
		$this->boundary  = new PluginBoot( $this->identity, $this->logger );
	}

	// endregion

	// region METHODS

	/**
	 * Runs the composition inside the framework's boot boundary.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @return  void
	 */
	public function boot(): void {
		$this->boundary->run( $this->compose( ... ) );
	}

	/**
	 * Unschedules the footprint's jobs on the current site, logging each one that could not be unscheduled.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @return  void
	 */
	public function deactivate(): void {
		$this->scheduler->unschedule_footprint( self::FOOTPRINT );
	}

	// endregion

	// region HELPERS

	/**
	 * Checks what the plugin needs beyond its floors, registers the migrations, then builds the kernel and boots the plugin's components, the scheduler first.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @return  bool
	 */
	protected function compose(): bool {
		if ( ! PluginRequirements::check( $this->identity, array( 'PHP extension mbstring' => \extension_loaded( 'mbstring' ) ) ) ) {
			return false;
		}

		$this->migrations = new MigrationRunner( $this->identity, Migrations::get_steps(), $this->logger, $this->scheduler );
		$this->migrations->register_hooks();

		$this->kernel = new PluginKernel( new Container( $this->get_definitions() ) );
		$this->kernel->boot( self::COMPONENTS );

		return true;
	}

	/**
	 * Returns the objects the container hands out instead of building, keyed by the type a component asks for.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @return  array<class-string, object>
	 */
	protected function get_definitions(): array {
		return array(
			PluginIdentity::class     => $this->identity,
			PsrLoggerInterface::class => $this->logger,
			CapabilityGrants::class   => new CapabilityGrants( $this->identity, Capabilities::GRANTS, $this->logger ),
			Scheduler::class          => $this->scheduler,
			SchedulerInterface::class => $this->scheduler,
		);
	}

	// endregion
}
