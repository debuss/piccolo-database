<?php declare(strict_types=1);

use Piccolo\Database\Definition\DefinitionReader;
use Piccolo\Database\Exception\InvalidDefinitionException;
use StoredProcedures\{DbType, ParameterMode, SqlParameter};
use Tests\Fixtures\{Continent,
    CountCountries,
    DuplicateNames,
    EmptyName,
    FetchCountries,
    FetchCountryByIso,
    InsertCountry,
    NotPromoted,
    OutParameter,
    WithoutAttribute};

/**
 * @param array<string, SqlParameter> $parameters
 * @return array<string, array{mixed, DbType, ParameterMode, int}>
 */
function summarize(array $parameters): array
{
    return array_map(static fn (SqlParameter $p) => [$p->value, $p->type, $p->mode, $p->size], $parameters);
}

test('reads the name and the timeout of the procedure', function () {
    $definition = new DefinitionReader()->read(new FetchCountryByIso('FR'));

    expect($definition->name)->toBe('sp_fetch_country_by_iso')
        ->and($definition->timeout)->toBe(5)
        ->and(new DefinitionReader()->read(new CountCountries())->timeout)->toBeNull();
});

test('gives the promoted parameters of the constructor in their order, with the prefix and inferred types', function () {
    $definition = new DefinitionReader('p_')->read(new FetchCountries('F', Continent::Asia));

    expect(summarize($definition->parameters(new FetchCountries('F', Continent::Asia))))->toBe([
        'p_letter' => ['F', DbType::STRING, ParameterMode::IN, 4000],
        'p_continent' => [Continent::Asia, DbType::STRING, ParameterMode::IN, 4000],
        // The type given by the attribute, whatever the value
        'p_since' => [null, DbType::DATE, ParameterMode::IN, 4000],
        // A private property is read too
        'p_limit' => [10, DbType::INTEGER, ParameterMode::IN, 4000],
    ]);
});

test('names the parameters as the properties without prefix', function () {
    $parameters = new DefinitionReader()->read(new FetchCountries('F'))->parameters(new FetchCountries('F'));

    expect(array_keys($parameters))->toBe(['letter', 'continent', 'since', 'limit']);
});

test('keeps the names given by the attribute, without prefix', function () {
    $parameters = new DefinitionReader('x_')->read(new FetchCountryByIso('FR'))->parameters(new FetchCountryByIso('FR'));

    expect(array_keys($parameters))->toBe(['p_iso']);
});

test('gives the INOUT parameters, then the OUT ones declared on the class', function () {
    $command = new InsertCountry('FI', 'Finland');

    expect(summarize(new DefinitionReader()->read($command)->parameters($command)))->toBe([
        'p_iso' => ['FI', DbType::STRING, ParameterMode::IN, 4000],
        'p_name' => ['Finland', DbType::STRING, ParameterMode::IN, 4000],
        'p_label' => ['', DbType::STRING, ParameterMode::INOUT, 100],
        'p_id' => [null, DbType::INTEGER, ParameterMode::OUT, 4000],
    ]);
});

test('gives the values of each call', function () {
    $definition = new DefinitionReader()->read(new FetchCountryByIso('FR'));

    expect($definition->parameters(new FetchCountryByIso('DE'))['p_iso']->value)->toBe('DE');
});

test('reads a class once', function () {
    $reader = new DefinitionReader();

    expect($reader->read(new FetchCountryByIso('FR')))->toBe($reader->read(new FetchCountryByIso('DE')));
});

test('fails clearly when the class is not declared correctly', function (object $call, string $message) {
    expect(fn () => new DefinitionReader()->read($call))->toThrow(InvalidDefinitionException::class, $message);
})->with([
    'without attribute' => [new WithoutAttribute(), 'Tests\Fixtures\WithoutAttribute calls no stored procedure: add the #[Piccolo\Database\Attribute\StoredProcedure] attribute to it'],
    'without name' => [new EmptyName(), 'The stored procedure of Tests\Fixtures\EmptyName has no name'],
    'a parameter not promoted' => [new NotPromoted('value'), 'The parameter $value of Tests\Fixtures\NotPromoted::__construct() must be promoted'],
    'an OUT parameter in the constructor' => [new OutParameter(), 'cannot be an OUT parameter, which has no value to give: declare it on the class with #[Piccolo\Database\Attribute\Output]'],
    'twice the same name' => [new DuplicateNames('FR'), 'The stored procedure of Tests\Fixtures\DuplicateNames has several parameters named "P_ISO"'],
]);
