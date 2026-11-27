<?php declare(strict_types=1);

namespace Piccolo\Database\Attribute;

use Attribute;

/**
 * The stored procedure a class calls (see Query, ScalarQuery and Command):
 *
 *  #[StoredProcedure('sp_fetch_country_by_iso', timeout: 5)]
 *  final readonly class FetchCountryByIso implements Query
 *
 * The parameters of the procedure are the promoted parameters of the constructor, in their order (see Param), then the
 * OUT parameters of the class (see Output).
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class StoredProcedure
{

    /**
     * @param non-empty-string $name The name of the procedure (or of the PostgreSQL function), schema included if any.
     * @param positive-int|null $timeout The maximum duration of the call in seconds, instead of the one of the
     *                                   connection (SQL Server and PostgreSQL, see SqlConnection::withTimeout()).
     */
    public function __construct(
        public string $name,
        public ?int $timeout = null
    ) {}
}
