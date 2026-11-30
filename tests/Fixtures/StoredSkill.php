<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use InvalidArgumentException;
use Laravel\Mcp\Server\Skill;

class StoredSkill extends Skill
{
    /**
     * @param  array<string, string>  $contents
     */
    public function __construct(protected array $contents)
    {
        //
    }

    public function files(): array
    {
        return array_keys($this->contents);
    }

    public function read(string $file): string
    {
        return $this->contents[$file] ?? throw new InvalidArgumentException("The skill file [{$file}] is not readable.");
    }
}
