<?php declare(strict_types=1);

namespace Piccolo\Database;

use Closure;
use Piccolo\Container\Resettable;
use Psr\Log\{LoggerInterface, NullLogger};
use StoredProcedures\Exception\StoredProcedureException;
use StoredProcedures\SqlConnection;
use Throwable;

/**
 * The connection to the database, made for long-running workers as for the classic PHP requests:
 *
 * - it is opened on the first call only: a request not using the database does not connect to it;
 * - a lost connection (server restarted, idle timeout, failover, ...) is replaced on the next call;
 * - after a while without call (60 seconds by default), the next call checks it first with a trivial query (ping()),
 *   allowed to a user only granted EXECUTE, and replaces it when it is lost, instead of failing;
 * - during a transaction, the connection is never checked nor replaced: a call on a lost connection fails, rather than
 *   going on outside the transaction;
 * - after each request of a worker (reset()), a transaction left open is rolled back and logged as an error, so that it
 *   does not reach the next request.
 */
final class ManagedConnection implements Resettable
{

    private ?SqlConnection $connection = null;

    private float $lastUsedAt = 0.0;

    private int $transactions = 0;

    private readonly Closure $clock;

    /**
     * @param Closure(): SqlConnection $factory Creates a new connection (and its PDO instance).
     * @param int $pingAfter The seconds without call after which the connection is checked first, 0 to never check it.
     * @param (Closure(): float)|null $clock The current time in seconds, microtime(true) by default.
     */
    public function __construct(
        private readonly Closure $factory,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly int $pingAfter = 60,
        ?Closure $clock = null
    ) {
        $this->clock = $clock ?? static fn (): float => microtime(true);
    }

    /**
     * The connection for the next call: the current one, or a new one when there is none yet or it is lost.
     */
    public function connection(): SqlConnection
    {
        $now = ($this->clock)();

        if ($this->connection !== null && $this->transactions === 0 && !$this->usable($now)) {
            $this->logger->info('The connection to the database is lost: reconnecting');
            $this->connection = null;
        }

        $this->lastUsedAt = $now;

        return $this->connection ??= ($this->factory)();
    }

    /**
     * Runs the callback in a transaction: committed when it returns, rolled back when it throws (see
     * SqlConnection::transaction()). The connection is kept as it is until the end of the transaction.
     *
     * @template T
     * @param Closure(): T $callback
     * @return T
     *
     * @throws StoredProcedureException When the transaction cannot be started or committed.
     */
    public function transaction(Closure $callback): mixed
    {
        $connection = $this->connection();
        $this->transactions++;

        try {
            return $connection->transaction(static fn () => $callback());
        } finally {
            $this->transactions--;
        }
    }

    /**
     * After each request of a worker: rolls back a transaction left open, and forgets a lost connection.
     */
    public function reset(): void
    {
        if ($this->connection === null) {
            return;
        }

        $this->transactions = 0;

        if ($this->connection->inTransaction()) {
            $this->logger->error('A transaction was left open at the end of the request: it is rolled back');

            try {
                $this->connection->rollBack();
            } catch (Throwable $exception) {
                $this->logger->error('The transaction left open cannot be rolled back: the connection is closed', [
                    'exception' => $exception,
                ]);
                $this->connection = null;

                return;
            }
        }

        if ($this->connection->isConnectionLost()) {
            $this->connection = null;
        }
    }

    private function usable(float $now): bool
    {
        if ($this->connection === null || $this->connection->isConnectionLost()) {
            return false;
        }

        return $this->pingAfter === 0 || $now - $this->lastUsedAt < $this->pingAfter || $this->connection->ping();
    }
}
