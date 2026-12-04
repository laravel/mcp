<?php

declare(strict_types=1);

namespace Laravel\Mcp\Client\Methods\Prompts;

use Laravel\Mcp\Client\Contracts\Method;
use Laravel\Mcp\Client\Protocol;
use Laravel\Mcp\Client\Schema\PromptResult;

/**
 * @implements Method<PromptResult>
 */
class GetPrompt implements Method
{
    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>|null  $inputResponses
     */
    public function __construct(
        protected string $name,
        protected array $arguments = [],
        protected ?string $requestState = null,
        protected ?array $inputResponses = null,
    ) {
        //
    }

    public function method(): string
    {
        return 'prompts/get';
    }

    /**
     * @return array<string, mixed>
     */
    public function params(): array
    {
        return [
            'name' => $this->name,
            'arguments' => (object) $this->arguments,
            ...($this->requestState === null ? [] : ['requestState' => $this->requestState]),
            ...($this->inputResponses === null ? [] : ['inputResponses' => (object) $this->inputResponses]),
        ];
    }

    public function handle(Protocol $protocol): PromptResult
    {
        return PromptResult::from($protocol->dispatch($this));
    }
}
