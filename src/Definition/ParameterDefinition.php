<?php declare(strict_types=1);

namespace Piccolo\Database\Definition;

use ReflectionProperty;
use StoredProcedures\{DbType, ParameterMode, SqlParameter};

/**
 * An IN or INOUT parameter of a procedure, read from a promoted parameter of the constructor of its class.
 *
 * @internal Created by the DefinitionReader.
 */
final readonly class ParameterDefinition
{

    public function __construct(
        public string $name,
        public ReflectionProperty $property,
        public ?DbType $type,
        public ParameterMode $mode,
        public int $size
    ) {}

    public function parameter(object $call): SqlParameter
    {
        $value = $this->property->getValue($call);

        return new SqlParameter($this->name, $value, $this->type ?? DbType::fromValue($value), $this->mode, $this->size);
    }
}
