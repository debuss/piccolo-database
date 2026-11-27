<?php declare(strict_types=1);

namespace Piccolo\Database\ServiceProvider;

use Borsch\Config\Config;
use InvalidArgumentException;
use PDO;
use Piccolo\Container\{ContainerBuilder, ServiceProvider};
use Piccolo\Database\{ManagedConnection, ProcedureRunner, ProcedureRunnerInterface};
use Piccolo\Database\Definition\DefinitionReader;
use Psr\Container\ContainerInterface;
use Psr\Log\{LoggerInterface, NullLogger};
use StoredProcedures\SqlConnection;

/**
 * Database Service Provider
 *
 * Registered in config/container.php: $builder->addProvider(new DatabaseServiceProvider());
 *
 * Configured with environment variables (or config/configuration.php):
 * - DB_DSN: the PDO data source, e.g. `pgsql:host=db;dbname=app`, `mysql:host=db;dbname=app;charset=utf8mb4` or
 *   `sqlsrv:Server=db;Database=app`;
 * - DB_USER, DB_PASSWORD: a user only granted EXECUTE on the procedures;
 * - DB_TIMEOUT: the maximum duration of a call in seconds (SQL Server and PostgreSQL), none by default;
 * - DB_MATCH_PARAMETERS_BY_NAME: `true` to match the parameters by name with MySQL and SQL Server, instead of by position
 *   (one metadata query per procedure, see debuss-a/stored-procedures);
 * - DB_PARAMETER_PREFIX: the prefix of the names of the parameters inferred from the properties, e.g. `p_`;
 * - DB_PING_AFTER: the seconds without call after which the connection is checked before the next one, 60 by default,
 *   0 to never check it.
 *
 * Services:
 * - SqlConnection (transient): a new connection, created by the ManagedConnection when needed. Register it again for
 *   other PDO options, or inflect it to add interceptors: $builder->inflect(SqlConnection::class, fn ($c) => $c->addInterceptor(...));
 * - ManagedConnection (singleton, reset after each request of a worker), DefinitionReader (singleton);
 * - ProcedureRunnerInterface: the ProcedureRunner (singleton).
 */
class DatabaseServiceProvider implements ServiceProvider
{

    public function register(ContainerBuilder $builder): void
    {
        $builder->transient(
            SqlConnection::class,
            static function (Config $config, ?LoggerInterface $logger = null): SqlConnection {
                $dsn = self::string($config, 'DB_DSN');
                $timeout = self::seconds($config, 'DB_TIMEOUT', 0);
                if ($dsn === '') {
                    throw new InvalidArgumentException(
                        'DB_DSN is not configured: set the PDO data source of the database, e.g. pgsql:host=db;dbname=app'
                    );
                }

                $connection = new SqlConnection(
                    new PDO(
                        $dsn,
                        self::string($config, 'DB_USER') ?: null,
                        self::string($config, 'DB_PASSWORD') ?: null,
                        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                    ),
                    $logger,
                    filter_var(self::string($config, 'DB_MATCH_PARAMETERS_BY_NAME'), FILTER_VALIDATE_BOOL)
                );

                return $timeout === 0 ? $connection : $connection->withTimeout($timeout);
            }
        );

        $builder->singleton(
            ManagedConnection::class,
            static fn (ContainerInterface $container, Config $config, ?LoggerInterface $logger = null): ManagedConnection =>
                new ManagedConnection(
                    static fn (): SqlConnection => $container->get(SqlConnection::class),
                    $logger ?? new NullLogger(),
                    self::seconds($config, 'DB_PING_AFTER', 60)
                )
        );

        $builder->singleton(
            DefinitionReader::class,
            static fn (Config $config): DefinitionReader => new DefinitionReader(self::string($config, 'DB_PARAMETER_PREFIX'))
        );

        $builder->singleton(ProcedureRunner::class);
        $builder->alias(ProcedureRunnerInterface::class, ProcedureRunner::class);
    }

    private static function string(Config $config, string $id): string
    {
        $value = $config->getOrDefault($id, '');

        return is_scalar($value) ? trim((string)$value) : '';
    }

    /**
     * @return int<0, max>
     *
     * @throws InvalidArgumentException When the value is not a number of seconds.
     */
    private static function seconds(Config $config, string $id, int $default): int
    {
        $value = self::string($config, $id);
        if ($value === '') {
            return max(0, $default);
        }

        $seconds = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return is_int($seconds) ? $seconds : throw new InvalidArgumentException(
            sprintf('%s must be a number of seconds, "%s" given', $id, $value)
        );
    }
}
