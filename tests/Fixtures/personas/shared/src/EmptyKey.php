<?php declare( strict_types=1 );

namespace Acme\PersonaShared;

use Acme\PersonaShared\Scoped\DeepWebSolutions\Framework\Shared\Error\ErrorInterface;

/**
 * The failure of a lookup that asked for no key.
 *
 * @since   1.0.0
 * @version 1.0.0
 */
final readonly class EmptyKey implements ErrorInterface {}
