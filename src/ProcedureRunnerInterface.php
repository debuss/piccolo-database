<?php declare(strict_types=1);

namespace Piccolo\Database;

use Closure;
use StoredProcedures\Exception\{MultipleResultsException, NoResultsException, StoredProcedureException};
use StoredProcedures\ResultSet;

/**
 * Calls the stored procedures, given as objects (see Query, ScalarQuery and Command):
 *
 *  $country = $procedures->singleOrNull(new FetchCountryByIso('FR'));        // ?CountryRow
 *  $result = $procedures->execute(new InsertCountry('FI', 'Finland'));
 *  $id = $result->getOutputValue('p_id');
 *
 * There is no way to run a SQL query: the database is only accessed through its stored procedures.
 *
 * Every method throws the StoredProcedureException of debuss-a/stored-procedures when the call fails
 * (ProcedureErrorException for an error raised by the procedure, ConnectionLostException, TimeoutException, ...).
 */
interface ProcedureRunnerInterface
{

    /**
     * @template TRow of object
     * @param Query<TRow> $query
     * @return list<TRow>
     *
     * @throws StoredProcedureException
     */
    public function all(Query $query): array;

    /**
     * @template TRow of object
     * @param Query<TRow> $query
     * @return TRow
     *
     * @throws NoResultsException When the procedure returns no row.
     * @throws StoredProcedureException
     */
    public function first(Query $query): object;

    /**
     * @template TRow of object
     * @param Query<TRow> $query
     * @return TRow|null
     *
     * @throws StoredProcedureException
     */
    public function firstOrNull(Query $query): ?object;

    /**
     * @template TRow of object
     * @param Query<TRow> $query
     * @return TRow
     *
     * @throws NoResultsException When the procedure returns no row.
     * @throws MultipleResultsException When the procedure returns several rows.
     * @throws StoredProcedureException
     */
    public function single(Query $query): object;

    /**
     * @template TRow of object
     * @param Query<TRow> $query
     * @return TRow|null Null when the procedure returns no row.
     *
     * @throws MultipleResultsException When the procedure returns several rows.
     * @throws StoredProcedureException
     */
    public function singleOrNull(Query $query): ?object;

    /**
     * The whole result, e.g. for a procedure returning several row sets ($result->rowSet(1, OrderRow::class)).
     *
     * @template TRow of object
     * @param Query<TRow> $query
     * @return ResultSet<TRow>
     *
     * @throws StoredProcedureException
     */
    public function resultSet(Query $query): ResultSet;

    /**
     * The first column of the first row, or null when there is no row.
     *
     * @throws StoredProcedureException
     */
    public function scalar(ScalarQuery $query): mixed;

    /**
     * The result gives the affected rows (getAffectedRows()) and the values of the OUT and INOUT parameters
     * (getOutputValue()).
     *
     * @return ResultSet<array<string, mixed>|\stdClass>
     *
     * @throws StoredProcedureException
     */
    public function execute(Command $command): ResultSet;

    /**
     * Runs the calls of the callback in a transaction: committed when it returns, rolled back (and the exception
     * thrown again) when it throws. Within a transaction already started, the callback joins it.
     *
     * @template T
     * @param Closure(self): T $callback
     * @return T
     *
     * @throws StoredProcedureException When the transaction cannot be started or committed.
     */
    public function transaction(Closure $callback): mixed;
}
