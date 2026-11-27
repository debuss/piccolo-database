<?php declare(strict_types=1);

use Piccolo\Database\Exception\InvalidDefinitionException;
use Piccolo\Database\ProcedureRunnerInterface;
use Piccolo\Database\Testing\FakeProcedureRunner;
use PHPUnit\Framework\AssertionFailedError;
use StoredProcedures\Exception\{MultipleResultsException, NoResultsException, ProcedureErrorException};
use Tests\Fixtures\{CountCountries, CountryRow, FetchCountries, FetchCountryByIso, InsertCountry, WithoutAttribute};

test('gives the rows given for a query, or computed from it', function () {
    $procedures = new FakeProcedureRunner()
        ->willReturnRows(FetchCountries::class, [new CountryRow(1, 'FR', 'France'), new CountryRow(2, 'FI', 'Finland')])
        ->willReturnRows(FetchCountryByIso::class, fn (FetchCountryByIso $query) => [new CountryRow(3, $query->iso, 'Germany')]);

    expect($procedures->all(new FetchCountries('F')))->toHaveCount(2)
        ->and($procedures->first(new FetchCountries('F'))->iso)->toBe('FR')
        ->and($procedures->single(new FetchCountryByIso('DE'))->iso)->toBe('DE')
        ->and($procedures->resultSet(new FetchCountries('F'))->rows()[1]->name)->toBe('Finland');
});

test('fails or gives null as the ProcedureRunner, when there is no row or several', function () {
    $procedures = new FakeProcedureRunner()
        ->willReturnRows(FetchCountryByIso::class, [])
        ->willReturnRows(FetchCountries::class, [new CountryRow(1, 'FR', 'France'), new CountryRow(2, 'FI', 'Finland')]);

    expect($procedures->firstOrNull(new FetchCountryByIso('ZZ')))->toBeNull()
        ->and($procedures->singleOrNull(new FetchCountryByIso('ZZ')))->toBeNull()
        ->and(fn () => $procedures->first(new FetchCountryByIso('ZZ')))->toThrow(NoResultsException::class, "No results found for 'sp_fetch_country_by_iso'.")
        ->and(fn () => $procedures->single(new FetchCountryByIso('ZZ')))->toThrow(NoResultsException::class)
        ->and(fn () => $procedures->single(new FetchCountries('F')))->toThrow(MultipleResultsException::class)
        ->and(fn () => $procedures->singleOrNull(new FetchCountries('F')))->toThrow(MultipleResultsException::class);
});

test('gives the value of a scalar query, and the result of a command', function () {
    $procedures = new FakeProcedureRunner()
        ->willReturnScalar(CountCountries::class, 42)
        ->willReturnResult(InsertCountry::class, outputs: ['p_id' => 7], affectedRows: 1);

    $result = $procedures->execute(new InsertCountry('FI', 'Finland'));

    expect($procedures->scalar(new CountCountries()))->toBe(42)
        ->and($result->getOutputValue('p_id'))->toBe(7)
        ->and($result->getAffectedRows())->toBe(1);
});

test('throws the exception given for a call', function () {
    $procedures = new FakeProcedureRunner()->willThrow(InsertCountry::class, new ProcedureErrorException('Duplicate ISO', 'sp_insert_country', '45000'));

    $procedures->execute(new InsertCountry('FR', 'France'));
})->throws(ProcedureErrorException::class, 'Duplicate ISO');

test('runs the callback of a transaction with itself', function () {
    $procedures = new FakeProcedureRunner()->willReturnScalar(CountCountries::class, 1);

    expect($procedures->transaction(fn (ProcedureRunnerInterface $p) => $p->scalar(new CountCountries())))->toBe(1);
});

test('records the calls, and asserts them', function () {
    $procedures = new FakeProcedureRunner()->willReturnResult(InsertCountry::class);

    $procedures->execute(new InsertCountry('FI', 'Finland'));
    $procedures->execute(new InsertCountry('SE', 'Sweden'));

    expect($procedures->calls())->toHaveCount(2)
        ->and($procedures->calls(InsertCountry::class)[1]->iso)->toBe('SE');

    $procedures->assertCalled(InsertCountry::class)
        ->assertCalled(InsertCountry::class, fn (InsertCountry $command) => $command->iso === 'FI')
        ->assertNotCalled(CountCountries::class);
});

test('fails the assertions with the calls made', function (Closure $assertion, string $message) {
    $procedures = new FakeProcedureRunner()->willReturnResult(InsertCountry::class);
    $procedures->execute(new InsertCountry('FI', 'Finland'));

    expect(fn () => $assertion($procedures))->toThrow(AssertionFailedError::class, $message);
})->with([
    'not called' => [fn (FakeProcedureRunner $p) => $p->assertCalled(CountCountries::class), 'Tests\Fixtures\CountCountries was not called'],
    'never with the values' => [fn (FakeProcedureRunner $p) => $p->assertCalled(InsertCountry::class, fn (InsertCountry $c) => $c->iso === 'SE'), 'Tests\Fixtures\InsertCountry was called 1 time(s), never with the expected values'],
    'called' => [fn (FakeProcedureRunner $p) => $p->assertNotCalled(InsertCountry::class), 'Tests\Fixtures\InsertCountry was called 1 time(s)'],
]);

test('fails a call without result given, with the name of its procedure', function () {
    new FakeProcedureRunner()->scalar(new CountCountries());
})->throws(LogicException::class, 'No result is given for Tests\Fixtures\CountCountries (sp_count_countries)');

test('fails when the rows are not objects of the row class', function () {
    new FakeProcedureRunner()->willReturnRows(FetchCountries::class, [new stdClass()])->all(new FetchCountries('F'));
})->throws(LogicException::class, 'The rows of Tests\Fixtures\FetchCountries must be Tests\Fixtures\CountryRow objects, stdClass given');

test('fails as the ProcedureRunner when the class is not declared correctly', function () {
    new FakeProcedureRunner()->willReturnScalar(WithoutAttribute::class, 1)->scalar(new WithoutAttribute());
})->throws(InvalidDefinitionException::class);
