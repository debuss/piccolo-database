<?php declare(strict_types=1);

use Piccolo\Database\ManagedConnection;
use StoredProcedures\Exception\ExecutionException;
use StoredProcedures\SqlConnection;
use Tests\Fixtures\ArrayLogger;

/**
 * A ManagedConnection creating the given connections in order, with a clock set by the test.
 *
 * @param list<SqlConnection> $connections
 * @return array{ManagedConnection, ArrayLogger, Closure(float): void, Closure(): int}
 */
function managedConnection(array $connections, int $pingAfter = 60): array
{
    $created = 0;
    $now = 1000.0;
    $logger = new ArrayLogger();

    $managed = new ManagedConnection(
        static function () use (&$created, $connections): SqlConnection {
            return $connections[$created++] ?? throw new LogicException('No more connection');
        },
        $logger,
        $pingAfter,
        static function () use (&$now): float {
            return $now;
        }
    );

    return [
        $managed,
        $logger,
        static function (float $seconds) use (&$now): void {
            $now += $seconds;
        },
        static function () use (&$created): int {
            return $created;
        },
    ];
}

test('connects on the first call only, then keeps the connection', function () {
    $connection = sqlConnection();
    $connection->allows('isConnectionLost')->andReturnFalse();
    [$managed, , , $created] = managedConnection([$connection]);

    expect($created())->toBe(0)
        ->and($managed->connection())->toBe($connection)
        ->and($managed->connection())->toBe($connection)
        ->and($created())->toBe(1);
});

test('replaces a lost connection on the next call', function () {
    $lost = sqlConnection();
    $lost->allows('isConnectionLost')->andReturnTrue();
    $new = sqlConnection();
    [$managed, $logger] = managedConnection([$lost, $new]);

    $managed->connection();

    expect($managed->connection())->toBe($new)
        ->and($logger->records)->toBe([['level' => 'info', 'message' => 'The connection to the database is lost: reconnecting']]);
});

test('checks the connection after a while without call, and replaces it when it is lost', function () {
    $idle = sqlConnection();
    $idle->allows('isConnectionLost')->andReturnFalse();
    $idle->expects('ping')->andReturnFalse();
    $new = sqlConnection();
    [$managed, , $wait] = managedConnection([$idle, $new], pingAfter: 60);

    $managed->connection();
    $wait(30);
    expect($managed->connection())->toBe($idle);

    $wait(60);
    expect($managed->connection())->toBe($new);
});

test('keeps a connection still usable after a while', function () {
    $connection = sqlConnection();
    $connection->allows('isConnectionLost')->andReturnFalse();
    $connection->expects('ping')->andReturnTrue();
    [$managed, , $wait] = managedConnection([$connection]);

    $managed->connection();
    $wait(120);

    expect($managed->connection())->toBe($connection);
});

test('never checks the connection when it is disabled', function () {
    $connection = sqlConnection();
    $connection->allows('isConnectionLost')->andReturnFalse();
    $connection->expects('ping')->never();
    [$managed, , $wait] = managedConnection([$connection], pingAfter: 0);

    $managed->connection();
    $wait(3600);

    expect($managed->connection())->toBe($connection);
});

test('keeps the connection during a transaction, even lost, rather than going on outside the transaction', function () {
    $connection = sqlConnection();
    $connection->allows('isConnectionLost')->andReturn(false);
    $connection->expects('transaction')->andReturnUsing(static fn (Closure $callback) => $callback($connection));
    [$managed, , $wait] = managedConnection([$connection, sqlConnection()]);

    $result = $managed->transaction(function () use ($managed, $connection, $wait) {
        $wait(3600);
        $connection->allows('isConnectionLost')->andReturnTrue();

        return $managed->connection();
    });

    expect($result)->toBe($connection);
});

test('rolls back a transaction left open at the end of a request, and logs it', function () {
    $connection = sqlConnection();
    $connection->allows('isConnectionLost')->andReturnFalse();
    $connection->expects('inTransaction')->andReturnTrue();
    $connection->expects('rollBack');
    [$managed, $logger] = managedConnection([$connection]);

    $managed->connection();
    $managed->reset();

    expect($managed->connection())->toBe($connection)
        ->and($logger->records)->toBe([['level' => 'error', 'message' => 'A transaction was left open at the end of the request: it is rolled back']]);
});

test('closes the connection when the transaction left open cannot be rolled back', function () {
    $broken = sqlConnection();
    $broken->allows('isConnectionLost')->andReturnFalse();
    $broken->expects('inTransaction')->andReturnTrue();
    $broken->expects('rollBack')->andThrow(new ExecutionException('ROLLBACK failed', 'ROLLBACK', '08S01'));
    $new = sqlConnection();
    [$managed, $logger] = managedConnection([$broken, $new]);

    $managed->connection();
    $managed->reset();

    expect($managed->connection())->toBe($new)
        ->and($logger->records[1])->toBe(['level' => 'error', 'message' => 'The transaction left open cannot be rolled back: the connection is closed']);
});

test('forgets a lost connection at the end of a request', function () {
    $lost = sqlConnection();
    $lost->allows('inTransaction')->andReturnFalse();
    $lost->allows('isConnectionLost')->andReturnTrue();
    $new = sqlConnection();
    [$managed, $logger, , $created] = managedConnection([$lost, $new]);

    $managed->connection();
    $managed->reset();

    // Forgotten by reset(): the next call does not find it lost, it creates a new one
    expect($managed->connection())->toBe($new)
        ->and($created())->toBe(2)
        ->and($logger->records)->toBe([]);
});

test('does nothing at the end of a request without connection', function () {
    [$managed, $logger, , $created] = managedConnection([]);

    $managed->reset();

    expect($created())->toBe(0)
        ->and($logger->records)->toBe([]);
});
