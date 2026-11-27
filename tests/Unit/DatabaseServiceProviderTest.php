<?php declare(strict_types=1);

use Borsch\Config\Config;
use Piccolo\Container\{Container, ContainerBuilder};
use Piccolo\Database\{ManagedConnection, ProcedureRunner, ProcedureRunnerInterface};
use Piccolo\Database\Definition\DefinitionReader;
use Piccolo\Database\ServiceProvider\DatabaseServiceProvider;
use StoredProcedures\Exception\UnsupportedDriverException;
use StoredProcedures\SqlConnection;
use Tests\Fixtures\FetchCountries;

/**
 * @param array<string, mixed> $config
 */
function databaseContainer(array $config): Container
{
    return new ContainerBuilder()
        ->instance(Config::class, new Config($config))
        ->addProvider(new DatabaseServiceProvider())
        ->build();
}

test('gives the procedure runner, without connecting before the first call', function () {
    $container = databaseContainer([]);

    expect($container->get(ProcedureRunnerInterface::class))->toBeInstanceOf(ProcedureRunner::class)
        ->and($container->get(ProcedureRunnerInterface::class))->toBe($container->get(ProcedureRunner::class))
        ->and($container->get(ManagedConnection::class))->toBeInstanceOf(ManagedConnection::class);
});

test('fails clearly on the first call when DB_DSN is not configured', function () {
    databaseContainer([])->get(ManagedConnection::class)->connection();
})->throws(InvalidArgumentException::class, 'DB_DSN is not configured');

test('creates the connection with the PDO data source', function () {
    // PDO connects to SQLite, which the stored procedures do not support: the data source was used
    databaseContainer(['DB_DSN' => 'sqlite::memory:'])->get(SqlConnection::class);
})->throws(UnsupportedDriverException::class, 'Unsupported database driver: sqlite');

test('names the parameters with the prefix of DB_PARAMETER_PREFIX', function () {
    $reader = databaseContainer(['DB_PARAMETER_PREFIX' => 'p_'])->get(DefinitionReader::class);

    expect(array_keys($reader->read(new FetchCountries('F'))->parameters(new FetchCountries('F'))))
        ->toBe(['p_letter', 'p_continent', 'p_since', 'p_limit']);
});

test('fails clearly when a number of seconds is invalid', function (string $id) {
    $container = databaseContainer([$id => 'soon', 'DB_DSN' => 'sqlite::memory:']);

    $container->get($id === 'DB_TIMEOUT' ? SqlConnection::class : ManagedConnection::class);
})->with(['DB_TIMEOUT', 'DB_PING_AFTER'])->throws(InvalidArgumentException::class, 'must be a number of seconds, "soon" given');

test('resets the managed connection with the container, after each request of a worker', function () {
    $container = databaseContainer([]);
    $managed = $container->get(ManagedConnection::class);

    expect($managed)->toBeInstanceOf(Piccolo\Container\Resettable::class);

    // Nothing to reset without connection: it does not fail
    $container->reset();
});
