<?php declare(strict_types=1);

namespace Tests\Fixtures;

use InvalidArgumentException;
use Piccolo\Database\{Command, Query, ScalarQuery};
use Piccolo\Database\Attribute\{Output, Param, StoredProcedure};
use Psr\Log\AbstractLogger;
use StoredProcedures\{DbType, ParameterMode};
use Stringable;

final readonly class CountryRow
{
    public function __construct(
        public int $id,
        public string $iso,
        public string $name
    ) {}
}

enum Continent: string
{
    case Europe = 'EU';
    case Asia = 'AS';
}

/** @implements Query<CountryRow> */
#[StoredProcedure('sp_fetch_country_by_iso', timeout: 5)]
final readonly class FetchCountryByIso implements Query
{
    public function __construct(
        #[Param('p_iso')] public string $iso
    ) {
        if (!preg_match('/^[A-Z]{2}$/', $iso)) {
            throw new InvalidArgumentException('An ISO code has two capital letters');
        }
    }

    public function rowClass(): string
    {
        return CountryRow::class;
    }
}

/** @implements Query<CountryRow> */
#[StoredProcedure('sp_fetch_countries')]
final readonly class FetchCountries implements Query
{
    public function __construct(
        public string $letter,
        public Continent $continent = Continent::Europe,
        #[Param(type: DbType::DATE)] public ?string $since = null,
        private int $limit = 10
    ) {}

    public function rowClass(): string
    {
        return CountryRow::class;
    }
}

#[StoredProcedure('sp_count_countries')]
final readonly class CountCountries implements ScalarQuery {}

#[StoredProcedure('sp_insert_country')]
#[Output('p_id', DbType::INTEGER)]
final readonly class InsertCountry implements Command
{
    public function __construct(
        #[Param('p_iso')] public string $iso,
        #[Param('p_name')] public string $name,
        #[Param('p_label', mode: ParameterMode::INOUT, size: 100)] public string $label = ''
    ) {}
}

final readonly class WithoutAttribute implements ScalarQuery {}

#[StoredProcedure('sp_not_promoted')]
final readonly class NotPromoted implements ScalarQuery
{
    public string $value;

    public function __construct(string $value)
    {
        $this->value = $value;
    }
}

#[StoredProcedure('sp_out_parameter')]
final readonly class OutParameter implements Command
{
    public function __construct(
        #[Param(mode: ParameterMode::OUT)] public ?int $id = null
    ) {}
}

#[StoredProcedure('sp_duplicates')]
#[Output('P_ISO')]
final readonly class DuplicateNames implements Command
{
    public function __construct(
        #[Param('p_iso')] public string $iso
    ) {}
}

#[StoredProcedure(' ')]
final readonly class EmptyName implements ScalarQuery {}

final class ArrayLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string}> */
    public array $records = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => (string)$level, 'message' => (string)$message];
    }
}
