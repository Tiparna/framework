<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Support;

use Psr\Log\LogLevel as PsrLogLevel;

trait ProvidesLogMessagesTrait {
	public static function levels(): array {
		return array(
			'emergency' => array( PsrLogLevel::EMERGENCY ),
			'alert'     => array( PsrLogLevel::ALERT ),
			'critical'  => array( PsrLogLevel::CRITICAL ),
			'error'     => array( PsrLogLevel::ERROR ),
			'warning'   => array( PsrLogLevel::WARNING ),
			'notice'    => array( PsrLogLevel::NOTICE ),
			'info'      => array( PsrLogLevel::INFO ),
			'debug'     => array( PsrLogLevel::DEBUG ),
		);
	}

	public static function thresholds(): array {
		return array(
			'error'   => array( PsrLogLevel::ERROR, array( PsrLogLevel::EMERGENCY, PsrLogLevel::ALERT, PsrLogLevel::CRITICAL, PsrLogLevel::ERROR ) ),
			'warning' => array( PsrLogLevel::WARNING, array( PsrLogLevel::EMERGENCY, PsrLogLevel::ALERT, PsrLogLevel::CRITICAL, PsrLogLevel::ERROR, PsrLogLevel::WARNING ) ),
			'debug'   => array( PsrLogLevel::DEBUG, \array_keys( self::levels() ) ),
		);
	}

	public static function log_messages(): array {
		$stringable  = new class() implements \Stringable {
			#[\Override]
			public function __toString(): string {
				return 'stringable';
			}
		};
		$unprintable = new class() implements \Stringable {
			#[\Override]
			public function __toString(): string {
				throw new \LogicException( 'Not printable.' );
			}
		};
		$erroring    = new class() implements \Stringable {
			#[\Override]
			public function __toString(): string {
				throw new \TypeError( 'Not a string.' );
			}
		};

		return array(
			'string'       => array( 'Hello {name}.', array( 'name' => 'world' ), 'Hello world.' ),
			'integer'      => array( '{count} items', array( 'count' => 3 ), '3 items' ),
			'float'        => array( '{ratio} ratio', array( 'ratio' => 1.5 ), '1.5 ratio' ),
			'boolean'      => array( 'flag {flag}', array( 'flag' => true ), 'flag 1' ),
			'null'         => array( 'value [{value}]', array( 'value' => null ), 'value []' ),
			'stringable'   => array( 'from {object}', array( 'object' => $stringable ), 'from stringable' ),
			'array'        => array( 'data {data}', array( 'data' => array( 1 ) ), 'data {data}' ),
			'plain-object' => array( 'data {data}', array( 'data' => new \stdClass() ), 'data {data}' ),
			'missing-key'  => array( 'Hello {name}.', array(), 'Hello {name}.' ),
			'unprintable'  => array( 'from {object}', array( 'object' => $unprintable ), 'from {object}' ),
			'type-error'   => array( 'from {object}', array( 'object' => $erroring ), 'from {object}' ),
			'text-after'   => array(
				'{data}, {object} and {name}',
				array(
					'data'   => array( 1 ),
					'object' => $unprintable,
					'name'   => 'world',
				),
				'{data}, {object} and world',
			),
			'line-breaks'  => array( 'Hello {name}.', array( 'name' => "world\r\n[acme.error] Forged." ), 'Hello world\r\n[acme.error] Forged..' ),
		);
	}
}
