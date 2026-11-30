<?php

declare(strict_types=1);

namespace Laravel\Mcp\Server\Skills;

use InvalidArgumentException;
use Laravel\Mcp\Server\Skill;
use Stringable;
use Symfony\Component\Yaml\Yaml;

class InlineSkill extends Skill
{
    /**
     * @param  array<string, Stringable|string>  $files
     */
    public function __construct(
        public readonly string $name,
        public readonly Stringable|string $description,
        public readonly Stringable|string $instructions,
        public readonly array $files = [],
    ) {
        //
    }

    public function path(): string
    {
        return $this->name;
    }

    public function files(): array
    {
        $files = array_map(strval(...), array_keys($this->contents()));

        sort($files);

        return $files;
    }

    public function read(string $file): string
    {
        return $this->contents()[$file] ?? throw new InvalidArgumentException("The skill file [{$file}] is not readable.");
    }

    /**
     * @return array<string, string>
     */
    protected function contents(): array
    {
        $frontmatter = Yaml::dump(['name' => $this->name, 'description' => (string) $this->description]);

        return [
            ...array_map(strval(...), $this->files),
            'SKILL.md' => "---\n{$frontmatter}---\n\n{$this->instructions}\n",
        ];
    }
}
