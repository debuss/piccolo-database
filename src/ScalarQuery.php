<?php declare(strict_types=1);

namespace Piccolo\Database;

/**
 * A procedure returning a single value: the first column of its first row (e.g. a count).
 */
interface ScalarQuery extends Call {}
