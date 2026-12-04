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
        $contents = $this->contents();

        if (count($contents) > self::MAX_FILES || array_sum(array_map(strlen(...), $contents)) > self::MAX_SIZE) {
            throw new InvalidArgumentException(sprintf('The skill [%s] must not contain more than %d files or %d MiB.', $this->name, self::MAX_FILES, self::MAX_SIZE / 1_048_576));
        }

        $files = array_map(strval(...), array_keys($contents));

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
