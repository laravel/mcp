<?php

declare(strict_types=1);

namespace Laravel\Mcp\Client\Schema;

class ClientCapabilities
{
    public function __construct(
        public readonly bool $elicitation = false,
        public readonly bool $elicitationForm = false,
        public readonly bool $elicitationUrl = false,
    ) {
        //
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $modes = array_filter([
            'form' => $this->elicitationForm ? (object) [] : null,
            'url' => $this->elicitationUrl ? (object) [] : null,
        ]);

        return $this->elicitation || $modes !== [] ? ['elicitation' => (object) $modes] : [];
    }
}
