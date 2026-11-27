<?php declare(strict_types=1);

namespace Piccolo\Database\Attribute;

use Attribute;
use StoredProcedures\{DbType, ParameterMode};

/**
 * A parameter of the procedure, on a promoted parameter of the constructor, when its name, its type or its mode cannot
 * be inferred:
 *
 *  public function __construct(
 *      #[Param('p_iso')] public string $iso,
 *      #[Param(type: DbType::DATE)] public DateTimeImmutable $since,
 *      #[Param(mode: ParameterMode::INOUT, size: 100)] public string $label = '',
 *  ) {}
 *
 * Without it, the name of the parameter is the name of the property with the prefix of the definitions (see
 * DefinitionReader), its type is inferred from the value, and its mode is IN. An OUT parameter has no value to give:
 * it is declared on the class with Output.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Param
{

    /**
     * @param non-empty-string|null $name The name of the parameter in the procedure, prefix included.
     * @param DbType|null $type The type, or null to infer it from the value.
     * @param ParameterMode $mode IN or INOUT.
     * @param positive-int $size The maximum size of an INOUT value.
     */
    public function __construct(
        public ?string $name = null,
        public ?DbType $type = null,
        public ParameterMode $mode = ParameterMode::IN,
        public int $size = 4000
    ) {}
}
