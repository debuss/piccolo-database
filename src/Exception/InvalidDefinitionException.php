<?php declare(strict_types=1);

namespace Piccolo\Database\Exception;

use LogicException;

/**
 * A class calling a stored procedure is not declared correctly: a mistake of the code, not of the database.
 */
final class InvalidDefinitionException extends LogicException {}
