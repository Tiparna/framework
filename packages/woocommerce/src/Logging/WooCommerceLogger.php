<?php declare( strict_types=1 );

namespace Tiparna\Framework\WooCommerce\Logging;

use Automattic\WooCommerce\Utilities\LoggingUtil;
use Psr\Log\InvalidArgumentException as PsrInvalidArgumentException;
use Psr\Log\LogLevel as PsrLogLevel;
use Tiparna\Framework\Core\Infrastructure\Logging\AbstractLogger;
use Tiparna\Framework\Core\PluginIdentity;

\defined( 'ABSPATH' ) || exit;

/**
 * Writes log records to WooCommerce's log under the plugin's source, and to the PHP error log the errors WooCommerce drops and every record its log cannot take.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class WooCommerceLogger extends AbstractLogger {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   PluginIdentity $identity  The identity of the plugin, whose slug is the source that files every record under it in WooCommerce's log.
	 * @param   string|null    $threshold Optional. The lowest level to log, which replaces the default of warning, or of every level under WP_DEBUG. Default is null.
	 *
	 * @throws  PsrInvalidArgumentException Thrown when the threshold is not a PSR-3 level.
	 */
	public function __construct(
		protected PluginIdentity $identity,
		?string $threshold = null
	) {
		parent::__construct( $threshold );
	}

	// endregion

	// region INHERITED METHODS

	/**
	 * Writes a record to WooCommerce's log, or to the PHP error log when WooCommerce is absent, its logger throws or it drops an error.
	 *
	 * Records below the threshold are dropped, and without one, records below warning are dropped unless WP_DEBUG is on. WooCommerce then applies its own logging switch and threshold.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed              $level   The record's level, one of the PsrLogLevel constants.
	 * @param   string|\Stringable $message The message, with placeholders.
	 * @param   array<mixed>       $context The values to interpolate, and any Throwable to write after the message under the exception key.
	 *
	 * @throws  PsrInvalidArgumentException Thrown when the level is not a PSR-3 level.
	 *
	 * @return  void
	 */
	#[\Override]
	public function log( mixed $level, string|\Stringable $message, array $context = array() ): void {
		$severity = $this->get_severity( $level );
		if ( $severity < $this->get_threshold() ) {
			return;
		}

		$message = $this->interpolate( (string) $message, $context );
		$failure = '';
		if ( \function_exists( 'wc_get_logger' ) ) { // Resolved on each record, so constructing the logger never needs WooCommerce.
			try {
				wc_get_logger()->log( $level, $message, array( 'source' => $this->identity->slug ) + $this->get_encodable_context( $context ) ); // WooCommerce's file handler encodes the context as JSON.
				if ( $severity < $this->get_severity( PsrLogLevel::ERROR ) || ( LoggingUtil::logging_is_enabled() && \WC_Log_Levels::get_level_severity( LoggingUtil::get_level_threshold() ) <= $severity ) ) {
					return;
				}
			} catch ( \Throwable $exception ) { // WooCommerce runs other plugins' filters and log handlers without catching what they throw.
				$failure = "\nThe logger failed: $exception";
			}
		}

		\error_log( $this->format_record( $this->identity, $level, $message, $context ) . $failure ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- A record that WooCommerce does not take must stay visible.
	}

	// endregion
}
