<?php declare(strict_types=1);

use Mockery\MockInterface;
use Piccolo\Database\{ManagedConnection, ProcedureRunner, ProcedureRunnerInterface};
use Piccolo\Database\Definition\DefinitionReader;
use StoredProcedures\Exception\{MultipleResultsException, NoResultsException};
use StoredProcedures\{ParameterMode, ResultSet, SqlConnection, SqlParameter};
use Tests\Fixtures\{CountCountries, CountryRow, FetchCountries, FetchCountryByIso, InsertCountry};

/**
 * @return array{ProcedureRunner, MockInterface&SqlConnection}
 */
function runner(): array
{
    $connection = sqlConnection();
    $connection->allows('isConnectionLost')->andReturnFalse();

    return [new ProcedureRunner(new ManagedConnection(static fn () => $connection), new DefinitionReader('p_')), $connection];
}

/**
 * Matches the parameters given to the connection: their names and values, in order.
 */
function parameters(array $expected): Mockery\Matcher\Closure
{
    return Mockery::on(static fn (array $parameters) => array_map(
        static fn (SqlParameter $parameter) => $parameter->value,
        $parameters
    ) === $expected);
}

test('gives the rows of a query, mapped to its row class', function () {
    [$runner, $connection] = runner();
    $rows = [new CountryRow(1, 'FR', 'France'), new CountryRow(2, 'FI', 'Finland')];

    $connection->expects('query')
        ->with('sp_fetch_countries', parameters(['p_letter' => 'F', 'p_continent' => Tests\Fixtures\Continent::Europe, 'p_since' => null, 'p_limit' => 10]), CountryRow::class)
        ->andReturn(new ResultSet([$rows], class: CountryRow::class));

    expect($runner->all(new FetchCountries('F')))->toBe($rows);
});

test('calls a procedure with its timeout', function () {
    [$runner, $connection] = runner();
    $limited = sqlConnection();
    $row = new CountryRow(1, 'FR', 'France');

    $connection->expects('withTimeout')->with(5)->andReturn($limited);
    $limited->expects('querySingle')->with('sp_fetch_country_by_iso', parameters(['p_iso' => 'FR']), CountryRow::class)->andReturn($row);

    expect($runner->single(new FetchCountryByIso('FR')))->toBe($row);
});

test('gives the first row, or null', function () {
    [$runner, $connection] = runner();
    $row = new CountryRow(1, 'FR', 'France');

    $connection->expects('queryFirst')->with('sp_fetch_countries', Mockery::any(), CountryRow::class)->andReturn($row);
    $connection->expects('queryFirstOrDefault')->with('sp_fetch_countries', Mockery::any(), null, CountryRow::class)->andReturnNull();

    expect($runner->first(new FetchCountries('F')))->toBe($row)
        ->and($runner->firstOrNull(new FetchCountries('F')))->toBeNull();
});

test('gives null for a single row when there is none, but fails when there are several', function () {
    [$runner, $connection] = runner();
    $connection->allows('withTimeout')->andReturnSelf();

    $connection->expects('querySingle')->andThrow(new NoResultsException('none'));
    expect($runner->singleOrNull(new FetchCountryByIso('ZZ')))->toBeNull();

    $connection->expects('querySingle')->andThrow(new MultipleResultsException('several'));
    expect(fn () => $runner->singleOrNull(new FetchCountryByIso('FR')))->toThrow(MultipleResultsException::class);
});

test('gives the whole result of a query', function () {
    [$runner, $connection] = runner();
    $result = new ResultSet([[], []], class: CountryRow::class);

    $connection->expects('query')->andReturn($result);

    expect($runner->resultSet(new FetchCountries('F')))->toBe($result);
});

test('gives the value of a scalar query', function () {
    [$runner, $connection] = runner();

    $connection->expects('queryScalar')->with('sp_count_countries', [])->andReturn(42);

    expect($runner->scalar(new CountCountries()))->toBe(42);
});

test('executes a command with its INOUT and OUT parameters', function () {
    [$runner, $connection] = runner();
    $result = new ResultSet([], ['p_id' => 7, 'p_label' => 'Finland (FI)'], 1);

    $connection->expects('execute')
        ->with('sp_insert_country', Mockery::on(static fn (array $parameters) => array_map(
            static fn (SqlParameter $parameter) => $parameter->mode,
            $parameters
        ) === ['p_iso' => ParameterMode::IN, 'p_name' => ParameterMode::IN, 'p_label' => ParameterMode::INOUT, 'p_id' => ParameterMode::OUT]))
        ->andReturn($result);

    expect($runner->execute(new InsertCountry('FI', 'Finland')))->toBe($result);
});

test('runs the calls of a transaction on the same connection, giving itself to the callback', function () {
    [$runner, $connection] = runner();

    $connection->expects('transaction')->andReturnUsing(static fn (Closure $callback) => $callback($connection));
    $connection->expects('queryScalar')->andReturn(3);

    $result = $runner->transaction(function (ProcedureRunnerInterface $procedures) use ($runner) {
        expect($procedures)->toBe($runner);

        return $procedures->scalar(new CountCountries());
    });

    expect($result)->toBe(3);
});
