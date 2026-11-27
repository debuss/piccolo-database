<?php declare(strict_types=1);

namespace Piccolo\Database;

use Closure;
use Piccolo\Database\Definition\DefinitionReader;
use StoredProcedures\Exception\NoResultsException;
use StoredProcedures\{ResultSet, SqlConnection};

/**
 * Calls the stored procedures with debuss-a/stored-procedures, on the managed connection.
 */
final readonly class ProcedureRunner implements ProcedureRunnerInterface
{

    public function __construct(
        private ManagedConnection $connection,
        private DefinitionReader $definitions
    ) {}

    public function all(Query $query): array
    {
        return $this->resultSet($query)->rows();
    }

    public function first(Query $query): object
    {
        [$connection, $name, $parameters] = $this->prepare($query);

        return $connection->queryFirst($name, $parameters, $query->rowClass());
    }

    public function firstOrNull(Query $query): ?object
    {
        [$connection, $name, $parameters] = $this->prepare($query);

        return $connection->queryFirstOrDefault($name, $parameters, null, $query->rowClass());
    }

    public function single(Query $query): object
    {
        [$connection, $name, $parameters] = $this->prepare($query);

        return $connection->querySingle($name, $parameters, $query->rowClass());
    }

    public function singleOrNull(Query $query): ?object
    {
        // Several rows are an error, as for single(): only no row gives null
        try {
            return $this->single($query);
        } catch (NoResultsException) {
            return null;
        }
    }

    public function resultSet(Query $query): ResultSet
    {
        [$connection, $name, $parameters] = $this->prepare($query);

        return $connection->query($name, $parameters, $query->rowClass());
    }

    public function scalar(ScalarQuery $query): mixed
    {
        [$connection, $name, $parameters] = $this->prepare($query);

        return $connection->queryScalar($name, $parameters);
    }

    public function execute(Command $command): ResultSet
    {
        [$connection, $name, $parameters] = $this->prepare($command);

        return $connection->execute($name, $parameters);
    }

    public function transaction(Closure $callback): mixed
    {
        return $this->connection->transaction(fn () => $callback($this));
    }

    /**
     * @return array{SqlConnection, non-empty-string, array<string, \StoredProcedures\SqlParameter>}
     */
    private function prepare(Call $call): array
    {
        $definition = $this->definitions->read($call);
        $connection = $this->connection->connection();

        return [
            $definition->timeout === null ? $connection : $connection->withTimeout($definition->timeout),
            $definition->name,
            $definition->parameters($call),
        ];
    }
}
