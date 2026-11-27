<?php declare(strict_types=1);

namespace Piccolo\Database\Testing;

use Closure;
use LogicException;
use PHPUnit\Framework\Assert;
use Piccolo\Database\{Call, Command, ProcedureRunnerInterface, Query, ScalarQuery};
use Piccolo\Database\Definition\DefinitionReader;
use StoredProcedures\Exception\{MultipleResultsException, NoResultsException};
use StoredProcedures\ResultSet;
use Throwable;

/**
 * A ProcedureRunner for the tests of the repositories, without database:
 *
 *  $procedures = new FakeProcedureRunner()
 *      ->willReturnRows(FetchCountryByIso::class, fn (FetchCountryByIso $query) => [new CountryRow(1, $query->iso, 'France')])
 *      ->willReturnScalar(CountCountries::class, 42)
 *      ->willReturnResult(InsertCountry::class, outputs: ['p_id' => 42], affectedRows: 1)
 *      ->willThrow(DeleteCountry::class, new ProcedureErrorException('The country has cities'));
 *
 *  $repository = new CountryRepository($procedures);
 *  // ...
 *  $procedures->assertCalled(InsertCountry::class, fn (InsertCountry $command) => $command->iso === 'FI');
 *
 * The definition of each class called is read as by the ProcedureRunner, so that a class not declared correctly fails
 * in the tests too. A call without result given fails with the name of the class and of its procedure.
 */
final class FakeProcedureRunner implements ProcedureRunnerInterface
{

    /** @var array<class-string, Closure(Call): mixed> */
    private array $results = [];

    /** @var list<Call> */
    private array $calls = [];

    private readonly DefinitionReader $definitions;

    public function __construct()
    {
        $this->definitions = new DefinitionReader();
    }

    /**
     * The rows of a query: a list of objects of its row class, or a callback receiving the query and returning them.
     *
     * @template TQuery of Query<object>
     * @param class-string<TQuery> $class
     * @param list<object>|Closure(TQuery): list<object> $rows
     */
    public function willReturnRows(string $class, array|Closure $rows): self
    {
        return $this->will($class, $rows instanceof Closure ? $rows : static fn () => $rows);
    }

    /**
     * The value of a scalar query, or a callback receiving the query and returning it.
     *
     * @template TQuery of ScalarQuery
     * @param class-string<TQuery> $class
     */
    public function willReturnScalar(string $class, mixed $value): self
    {
        return $this->will($class, $value instanceof Closure ? $value : static fn () => $value);
    }

    /**
     * The values of the OUT and INOUT parameters and the affected rows of a command, or a callback receiving the command
     * and returning its result.
     *
     * @template TCommand of Command
     * @param class-string<TCommand> $class
     * @param array<string, mixed> $outputs
     * @param (Closure(TCommand): ResultSet<array<string, mixed>|\stdClass>)|null $result
     */
    public function willReturnResult(string $class, array $outputs = [], int $affectedRows = 0, ?Closure $result = null): self
    {
        return $this->will($class, $result ?? static fn () => new ResultSet([], $outputs, $affectedRows));
    }

    /**
     * The exception thrown by the call, e.g. a ProcedureErrorException raised by the procedure.
     *
     * @param class-string<Call> $class
     */
    public function willThrow(string $class, Throwable $exception): self
    {
        return $this->will($class, static fn () => throw $exception);
    }

    /**
     * The calls made so far, in order, or only the ones of a class.
     *
     * @template TCall of Call
     * @param class-string<TCall>|null $class
     * @return ($class is null ? list<Call> : list<TCall>)
     */
    public function calls(?string $class = null): array
    {
        return $class === null
            ? $this->calls
            : array_values(array_filter($this->calls, static fn (Call $call) => $call instanceof $class));
    }

    /**
     * The class was called, at least once matching the callback when one is given.
     *
     * @template TCall of Call
     * @param class-string<TCall> $class
     * @param (Closure(TCall): bool)|null $matches
     */
    public function assertCalled(string $class, ?Closure $matches = null): self
    {
        $calls = $this->calls($class);
        $matching = $matches === null ? $calls : array_filter($calls, $matches);

        self::assert($matching !== [], $calls === []
            ? sprintf('%s was not called', $class)
            : sprintf('%s was called %d time(s), never with the expected values', $class, count($calls)));

        return $this;
    }

    /**
     * @param class-string<Call> $class
     */
    public function assertNotCalled(string $class): self
    {
        $count = count($this->calls($class));

        self::assert($count === 0, sprintf('%s was called %d time(s)', $class, $count));

        return $this;
    }

    public function all(Query $query): array
    {
        return $this->rows($query);
    }

    public function first(Query $query): object
    {
        return $this->rows($query)[0] ?? throw new NoResultsException(sprintf(
            "No results found for '%s'.",
            $this->definitions->read($query)->name
        ));
    }

    public function firstOrNull(Query $query): ?object
    {
        return $this->rows($query)[0] ?? null;
    }

    public function single(Query $query): object
    {
        $rows = $this->rows($query);

        if (count($rows) > 1) {
            throw new MultipleResultsException(sprintf(
                "Expected a single result for '%s', but multiple rows were returned.",
                $this->definitions->read($query)->name
            ));
        }

        return $rows[0] ?? throw new NoResultsException(sprintf(
            "No results found for '%s'.",
            $this->definitions->read($query)->name
        ));
    }

    public function singleOrNull(Query $query): ?object
    {
        try {
            return $this->single($query);
        } catch (NoResultsException) {
            return null;
        }
    }

    /**
     * @template TRow of object
     * @param Query<TRow> $query
     * @return ResultSet<TRow>
     */
    public function resultSet(Query $query): ResultSet
    {
        // The rows are already objects of the row class: the Hydrator gives them as they are
        return new ResultSet([$this->rows($query)], class: $query->rowClass());
    }

    public function scalar(ScalarQuery $query): mixed
    {
        return $this->call($query);
    }

    public function execute(Command $command): ResultSet
    {
        $result = $this->call($command);

        return $result instanceof ResultSet ? $result : throw new LogicException(sprintf(
            'The result of %s must be a %s',
            $command::class,
            ResultSet::class
        ));
    }

    public function transaction(Closure $callback): mixed
    {
        return $callback($this);
    }

    /**
     * @template TRow of object
     * @param Query<TRow> $query
     * @return list<TRow>
     */
    private function rows(Query $query): array
    {
        $rows = $this->call($query);
        $class = $query->rowClass();

        if (!is_array($rows) || !array_is_list($rows)) {
            throw new LogicException(sprintf('The rows of %s must be a list of %s', $query::class, $class));
        }

        foreach ($rows as $row) {
            if (!$row instanceof $class) {
                throw new LogicException(sprintf(
                    'The rows of %s must be %s objects, %s given',
                    $query::class,
                    $class,
                    get_debug_type($row)
                ));
            }
        }

        /** @var list<TRow> $rows */
        return $rows;
    }

    private function call(Call $call): mixed
    {
        $definition = $this->definitions->read($call);
        $this->calls[] = $call;

        $result = $this->results[$call::class] ?? throw new LogicException(sprintf(
            'No result is given for %s (%s): call willReturnRows(), willReturnScalar(), willReturnResult() or willThrow() first',
            $call::class,
            $definition->name
        ));

        return $result($call);
    }

    /**
     * @param class-string $class
     * @param Closure $result
     */
    private function will(string $class, Closure $result): self
    {
        $this->results[$class] = $result;

        return $this;
    }

    private static function assert(bool $condition, string $message): void
    {
        if (class_exists(Assert::class)) {
            Assert::assertTrue($condition, $message);
        } elseif (!$condition) {
            throw new LogicException($message);
        }
    }
}
