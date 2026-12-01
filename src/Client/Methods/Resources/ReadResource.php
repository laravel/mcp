<?php

declare(strict_types=1);

namespace Laravel\Mcp\Client\Methods\Resources;

use Laravel\Mcp\Client\Contracts\Method;
use Laravel\Mcp\Client\Protocol;
use Laravel\Mcp\Client\Schema\ResourceReadResult;

/**
 * @implements Method<ResourceReadResult>
 */
class ReadResource implements Method
{
    /**
     * @param  array<string, mixed>|null  $inputResponses
     */
    public function __construct(
        protected string $uri,
        protected ?string $requestState = null,
        protected ?array $inputResponses = null,
    ) {
        //
    }

    public function method(): string
    {
        return 'resources/read';
    }

    /**
     * @return array<string, mixed>
     */
    public function params(): array
    {
        return [
            'uri' => $this->uri,
            ...($this->requestState === null ? [] : ['requestState' => $this->requestState]),
            ...($this->inputResponses === null ? [] : ['inputResponses' => (object) $this->inputResponses]),
        ];
    }

    public function handle(Protocol $protocol): ResourceReadResult
    {
        return ResourceReadResult::from($protocol->dispatch($this));
    }
}
