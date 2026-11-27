<?php declare(strict_types=1);

namespace Piccolo\Database;

/**
 * A procedure changing data (INSERT, UPDATE, DELETE): its result gives the number of affected rows and the values of
 * its OUT and INOUT parameters (see Output and Param).
 */
interface Command extends Call {}
