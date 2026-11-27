<?php declare(strict_types=1);

/*
 * Checked by PHPStan only (composer analyse): the types the runner gives to the applications analysed with PHPStan.
 */

use Piccolo\Database\ProcedureRunnerInterface;
use StoredProcedures\ResultSet;
use Tests\Fixtures\{CountryRow, FetchCountryByIso, InsertCountry};

use function PHPStan\Testing\assertType;

function runnerTypes(ProcedureRunnerInterface $procedures): void
{
    assertType('list<' . CountryRow::class . '>', $procedures->all(new FetchCountryByIso('FR')));
    assertType(CountryRow::class, $procedures->first(new FetchCountryByIso('FR')));
    assertType(CountryRow::class . '|null', $procedures->firstOrNull(new FetchCountryByIso('FR')));
    assertType(CountryRow::class, $procedures->single(new FetchCountryByIso('FR')));
    assertType(CountryRow::class . '|null', $procedures->singleOrNull(new FetchCountryByIso('FR')));
    assertType(ResultSet::class . '<' . CountryRow::class . '>', $procedures->resultSet(new FetchCountryByIso('FR')));
    assertType('list<' . CountryRow::class . '>', $procedures->transaction(
        static fn (ProcedureRunnerInterface $p): array => $p->all(new FetchCountryByIso('FR'))
    ));
    assertType(ResultSet::class . '<array<string, mixed>|stdClass>', $procedures->execute(new InsertCountry('FI', 'Finland')));
}
