<?php declare( strict_types=1 );

namespace Acme\ConsumerB;

use Acme\ConsumerB\Scoped\DI\Container;
use Acme\ConsumerB\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;
use Acme\ConsumerB\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Acme\ConsumerB\Scoped\Tiparna\Framework\Core\Infrastructure\Logging\ErrorLogLogger;
use Acme\ConsumerB\Scoped\Tiparna\Framework\Core\PluginBoot;
use Acme\ConsumerB\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Acme\ConsumerB\Scoped\Tiparna\Framework\Core\PluginKernel;

\defined( 'ABSPATH' ) || exit;

/**
 * Composes the plugin from its logger and components, inside the framework's boot boundary.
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
	public const string SLUG = 'acme-consumer-b';

	/**
	 * The prefix of the names the plugin stores its data under.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     string
	 */
	public const string PREFIX = 'acme_cb';

	/**
	 * The top-level components, in hook-registration order.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     list<class-string>
	 */
	public const array COMPONENTS = array(
		AdminNotices::class,
		Settings::class,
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
		$this->identity = new PluginIdentity( ACME_CB_FILE, self::SLUG, self::PREFIX );
		$this->logger   = new ErrorLogLogger( $this->identity );
		$this->boundary = new PluginBoot( $this->identity, $this->logger );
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

	// endregion

	// region HELPERS

	/**
	 * Builds the kernel and boots the plugin's components.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @return  bool
	 */
	protected function compose(): bool {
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
		);
	}

	// endregion
}
