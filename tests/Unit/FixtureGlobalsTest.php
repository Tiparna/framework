<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Unit;

use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Const_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class FixtureGlobalsTest extends TestCase {
	protected const string FIXTURES = __DIR__ . '/../Fixtures';

	public static function plugin_fixtures(): array {
		$fixtures = array();
		foreach ( array( 'consumer-*', 'personas/*' ) as $pattern ) {
			$entries = \glob( self::FIXTURES . "/$pattern/*.php" );
			self::assertIsArray( $entries );

			foreach ( $entries as $entry ) {
				if ( 1 === \preg_match( '/^[ \t\/*#@]*Plugin Name:/mi', (string) \file_get_contents( $entry ) ) ) {
					$fixtures[ \str_replace( '/', '-', \substr( \dirname( $entry ), \strlen( self::FIXTURES ) + 1 ) ) ] = array( $entry );
				}
			}
		}

		return $fixtures;
	}

	// Any code can call a global, so a plugin declares only its contract there.
	#[DataProvider( 'plugin_fixtures' )]
	public function test_every_global_is_tagged_api( string $entry ): void {
		$root     = \dirname( $entry );
		$includes = \glob( "$root/includes/*.php" );
		$models   = \glob( "$root/models/*.php" );
		self::assertIsArray( $includes );
		self::assertIsArray( $models );

		// The loader skips the includes whose names start with an underscore.
		$loaded = \array_filter( $includes, static fn ( string $file ): bool => ! \str_starts_with( \basename( $file ), '_' ) );

		$untagged = array();
		foreach ( \array_filter( array( $entry, "$root/functions.php", ...$loaded, ...$models ), \is_file( ... ) ) as $file ) {
			$nodes = new ParserFactory()->createForHostVersion()->parse( (string) \file_get_contents( $file ) );
			foreach ( new NodeFinder()->find( $nodes, self::declares_global( ... ) ) as $node ) {
				if ( 1 !== \preg_match( '/^[ \t]*\/?\*+[ \t]*@api\s/m', (string) $node->getDocComment()?->getText() ) ) {
					$untagged[] = \basename( $file ) . ':' . $node->getStartLine();
				}
			}
		}

		self::assertSame( array(), $untagged );
	}

	protected static function declares_global( Node $node ): bool {
		if ( $node instanceof Expression ) {
			$call = $node->expr instanceof BinaryOp ? $node->expr->right : $node->expr; // defined( … ) || define( … ) is one statement.
			return $call instanceof FuncCall && $call->name instanceof Name && 'define' === $call->name->toLowerString();
		}

		return $node instanceof Function_ || $node instanceof Const_ || ( $node instanceof ClassLike && ! \is_null( $node->name ) );
	}
}
