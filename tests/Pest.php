<?php declare(strict_types=1);

require_once __DIR__ . '/Fixtures/Procedures.php';

/**
 * A SqlConnection mock, created by Mockery without connecting to a database.
 */
function sqlConnection(): Mockery\MockInterface&StoredProcedures\SqlConnection
{
    return Mockery::mock(StoredProcedures\SqlConnection::class);
}

afterEach(fn () => Mockery::close());
