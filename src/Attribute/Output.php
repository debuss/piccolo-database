<?php declare(strict_types=1);

namespace Piccolo\Database\Attribute;

use Attribute;
use StoredProcedures\DbType;

/**
 * An OUT parameter of the procedure, declared on the class as it has no value to give:
 *
 *  #[StoredProcedure('sp_insert_country')]
 *  #[Output('p_id', DbType::INTEGER)]
 *  final readonly class InsertCountry implements Command
 *
 * The OUT parameters come after the parameters of the constructor, in their order. With MySQL and SQL Server, the
 * parameters are given by position: declare the procedure with its OUT parameters last, or match the parameters by name
 * (DB_MATCH_PARAMETERS_BY_NAME). PostgreSQL always matches them by name.
 *
 * Their values are read from the result of the command: $result->getOutputValue('p_id').
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class Output
{

    /**
     * @param non-empty-string $name The name of the parameter in the procedure, prefix included.
     * @param positive-int $size The maximum size of the value.
     */
    public function __construct(
        public string $name,
        public DbType $type = DbType::STRING,
        public int $size = 4000
    ) {}
}
