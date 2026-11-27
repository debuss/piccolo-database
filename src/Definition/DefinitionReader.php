<?php declare(strict_types=1);

namespace Piccolo\Database\Definition;

use Piccolo\Database\Attribute\{Output, Param, StoredProcedure};
use Piccolo\Database\Call;
use Piccolo\Database\Exception\InvalidDefinitionException;
use ReflectionClass;
use ReflectionParameter;
use ReflectionProperty;
use StoredProcedures\ParameterMode;

/**
 * Reads how to call a procedure from the attributes of its class, once per class: in a worker, the reflection is only
 * done on the first call.
 *
 * The parameters of the procedure are the promoted parameters of the constructor, in their order. Their name is the
 * name of the property with the prefix (e.g. `p_` gives `p_iso` for `$iso`), unless the Param attribute gives another
 * one.
 */
final class DefinitionReader
{

    /** @var array<class-string, ProcedureDefinition> */
    private array $definitions = [];

    /**
     * @param string $prefix The prefix of the names of the parameters inferred from the properties (DB_PARAMETER_PREFIX).
     */
    public function __construct(
        private readonly string $prefix = ''
    ) {}

    /**
     * @throws InvalidDefinitionException When the class is not declared correctly.
     */
    public function read(Call $call): ProcedureDefinition
    {
        return $this->definitions[$call::class] ??= $this->definition(new ReflectionClass($call));
    }

    /**
     * @param ReflectionClass<Call> $class
     */
    private function definition(ReflectionClass $class): ProcedureDefinition
    {
        $attribute = ($class->getAttributes(StoredProcedure::class)[0] ?? null)?->newInstance()
            ?? throw new InvalidDefinitionException(sprintf(
                '%s calls no stored procedure: add the #[%s] attribute to it',
                $class->getName(),
                StoredProcedure::class
            ));

        if (trim($attribute->name) === '') {
            throw new InvalidDefinitionException(sprintf('The stored procedure of %s has no name', $class->getName()));
        }

        $parameters = array_map(
            fn (ReflectionParameter $parameter) => $this->parameter($class, $parameter),
            $class->getConstructor()?->getParameters() ?? []
        );

        $outputs = array_map(
            static fn ($output) => $output->newInstance(),
            $class->getAttributes(Output::class)
        );

        $names = [...array_map(static fn (ParameterDefinition $p) => $p->name, $parameters), ...array_map(static fn (Output $o) => $o->name, $outputs)];
        $duplicates = array_diff_key($names, array_unique(array_map(strtolower(...), $names)));
        if ($duplicates !== []) {
            throw new InvalidDefinitionException(sprintf(
                'The stored procedure of %s has several parameters named "%s"',
                $class->getName(),
                implode('", "', array_unique($duplicates))
            ));
        }

        return new ProcedureDefinition($attribute->name, $attribute->timeout, $parameters, $outputs);
    }

    /**
     * @param ReflectionClass<Call> $class
     */
    private function parameter(ReflectionClass $class, ReflectionParameter $parameter): ParameterDefinition
    {
        if (!$parameter->isPromoted()) {
            throw new InvalidDefinitionException(sprintf(
                'The parameter $%s of %s::__construct() must be promoted (e.g. public string $%1$s), to be given to the stored procedure',
                $parameter->getName(),
                $class->getName()
            ));
        }

        $attribute = ($parameter->getAttributes(Param::class)[0] ?? null)?->newInstance() ?? new Param();

        if ($attribute->mode === ParameterMode::OUT) {
            throw new InvalidDefinitionException(sprintf(
                'The parameter $%s of %s::__construct() cannot be an OUT parameter, which has no value to give: declare it on the class with #[%s]',
                $parameter->getName(),
                $class->getName(),
                Output::class
            ));
        }

        return new ParameterDefinition(
            $attribute->name ?? $this->prefix . $parameter->getName(),
            new ReflectionProperty($class->getName(), $parameter->getName()),
            $attribute->type,
            $attribute->mode,
            $attribute->size
        );
    }
}
