<?php declare(strict_types=1);

namespace Piccolo\Database;

/**
 * A procedure returning rows, mapped to objects of the row class by the Hydrator of debuss-a/stored-procedures (the
 * columns fill the constructor parameters of the same name, ignoring case and underscores):
 *
 *  /** @implements Query<CountryRow> *\/
 *  #[StoredProcedure('sp_fetch_country_by_iso')]
 *  final readonly class FetchCountryByIso implements Query
 *  {
 *      public function __construct(#[Param('p_iso')] public string $iso) {}
 *
 *      public function rowClass(): string
 *      {
 *          return CountryRow::class;
 *      }
 *  }
 *
 * The row class belongs to the Infrastructure, next to the procedure (its Column attributes are a detail of the
 * database): the repository turns the rows into objects of the Domain.
 *
 * @template TRow of object
 */
interface Query extends Call
{

    /**
     * @return class-string<TRow>
     */
    public function rowClass(): string;
}
