<?php declare(strict_types=1);

namespace Piccolo\Database\Definition;

use Piccolo\Database\Attribute\Output;
use Piccolo\Database\Call;
use StoredProcedures\{ParameterMode, SqlParameter};

/**
 * How to call a procedure: its name, its timeout, and its parameters in order (the ones of the constructor, then the
 * OUT ones).
 *
 * @internal Created by the DefinitionReader.
 */
final readonly class ProcedureDefinition
{

    /**
     * @param non-empty-string $name
     * @param positive-int|null $timeout
     * @param list<ParameterDefinition> $parameters
     * @param list<Output> $outputs
     */
    public function __construct(
        public string $name,
        public ?int $timeout,
        public array $parameters,
        public array $outputs
    ) {}

    /**
     * The parameters of the procedure for this call, by name, in order.
     *
     * @return array<string, SqlParameter>
     */
    public function parameters(Call $call): array
    {
        $parameters = [];

        foreach ($this->parameters as $parameter) {
            $parameters[$parameter->name] = $parameter->parameter($call);
        }

        foreach ($this->outputs as $output) {
            $parameters[$output->name] = new SqlParameter(
                $output->name,
                null,
                $output->type,
                ParameterMode::OUT,
                $output->size
            );
        }

        return $parameters;
    }
}
