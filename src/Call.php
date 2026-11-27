<?php declare(strict_types=1);

namespace Piccolo\Database;

/**
 * A call of a stored procedure: a class with the StoredProcedure attribute, whose promoted constructor parameters are
 * the parameters of the procedure. Implement Query, ScalarQuery or Command rather than this interface.
 *
 * The constructor validates the values before the call (plain PHP, throwing an exception), so that an invalid value
 * fails with a clear message instead of an error of the database.
 */
interface Call {}
