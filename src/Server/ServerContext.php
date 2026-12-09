<?php

declare(strict_types=1);

namespace Laravel\Mcp\Server;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Laravel\Mcp\Schema\Implementation;
use Laravel\Mcp\Server\Contracts\HasUriTemplate;
use Laravel\Mcp\Server\Skills\DirectorySkill;
use Laravel\Mcp\Server\Skills\SkillResource;
use Laravel\Mcp\Server\Tools\ToolSearch;
use Symfony\Component\HttpFoundation\HeaderBag;

class ServerContext
{
    /**
     * @var Collection<int, Skill>|null
     */
    private ?Collection $resolvedSkills = null;

    /**
     * @param  array<int, string>  $supportedProtocolVersions
     * @param  array<string, mixed>  $serverCapabilities
     * @param  array<int|string, Tool|string|array<int, Tool|string>>  $tools
     * @param  array<int, Resource|string>  $resources
     * @param  array<int, Prompt|string>  $prompts
     * @param  array<int, Skill|class-string<Skill>|string>  $skills
     * @param  (Closure(Subscription): iterable<mixed>)|null  $subscriptions
     */
    public function __construct(
        public array $supportedProtocolVersions,
        public array $serverCapabilities,
        public Implementation $implementation,
        public string $instructions,
        public int $maxPaginationLength,
        public int $defaultPaginationLength,
        protected array $tools,
        protected array $resources,
        protected array $prompts,
        public ?HeaderBag $headers = null,
        protected array $skills = [],
        protected ?Closure $subscriptions = null,
    ) {
        //
    }

    /**
     * @return Collection<int, Tool>
     */
    public function tools(): Collection
    {
        $configuredTools = collect($this->tools)->map(function (Tool|string|array $tool, int|string $key): Tool|ToolSearch|string {
            if ($key !== ToolSearch::class) {
                if (is_array($tool)) {
                    throw new InvalidArgumentException('Tool groups must use ToolSearch::class as their key.');
                }

                return $tool;
            }

            if (! is_array($tool)) {
                throw new InvalidArgumentException('The ToolSearch::class entry must contain an array of tools.');
            }

            return new ToolSearch($tool);
        });

        $hasToolSearch = $configuredTools->contains(fn (Tool|ToolSearch|string $tool): bool => $tool instanceof ToolSearch);

        /** @var Collection<int, Tool|string> $tools */
        $tools = $configuredTools->flatMap(fn (Tool|ToolSearch|string $tool): array => $tool instanceof ToolSearch
            ? $tool->tools()
            : [$tool]);

        $tools = $this->resolvePrimitives($tools);

        if ($hasToolSearch) {
            $duplicate = $tools->map(fn (Tool $tool): string => $tool->name())->duplicates()->first();

            if (is_string($duplicate)) {
                throw new InvalidArgumentException("Duplicate server tool name [{$duplicate}].");
            }
        }

        return $tools;
    }

    /**
     * @return Collection<int, Resource>
     */
    public function resources(): Collection
    {
        /** @var Collection<int,Resource> $resourceTemplates */
        $resourceTemplates = collect($this->resources)
            ->filter(fn (Resource|string $resource): bool => ! $this->isResourceTemplate($resource));

        return $this->resolvePrimitives($resourceTemplates);
    }

    /**
     * @return Collection<int, Skill>
     */
    public function skills(): Collection
    {
        return $this->resolvedSkills ??= $this->resolveSkills();
    }

    public function skillResource(string $uri): ?SkillResource
    {
        foreach ($this->skills() as $skill) {
            if (($resource = $skill->resourceFor($uri)) instanceof SkillResource) {
                return $resource;
            }
        }

        return null;
    }

    /**
     * @return Collection<int, Skill>
     */
    private function resolveSkills(): Collection
    {
        $skills = collect($this->skills)
            ->map(fn (Skill|string $skill): Skill => match (true) {
                $skill instanceof Skill => clone $skill,
                is_subclass_of($skill, Skill::class) => Container::getInstance()->make($skill),
                default => new DirectorySkill($skill),
            })
            ->filter(fn (Skill $skill): bool => $skill->eligibleForRegistration());

        $resolved = [];

        foreach ($skills as $skill) {
            try {
                $skill->files();
                $uri = $skill->uri();

                if (array_key_exists($uri, $resolved)) {
                    throw new InvalidArgumentException("The skill URI [{$uri}] is already registered.");
                }

                $resolved[$uri] = $skill;
            } catch (InvalidArgumentException $invalidArgumentException) {
                report($invalidArgumentException);
            }
        }

        return collect($resolved)->values();
    }

    /**
     * @return Collection<int, HasUriTemplate&Resource>
     */
    public function resourceTemplates(): Collection
    {
        /** @var Collection<int,HasUriTemplate&Resource> $resourceTemplates */
        $resourceTemplates = collect($this->resources)
            ->filter(fn (Resource|string $resource): bool => $this->isResourceTemplate($resource));

        return $this->resolvePrimitives($resourceTemplates);
    }

    /**
     * @return Collection<int, Prompt>
     */
    public function prompts(): Collection
    {
        /** @var Collection<int,Prompt> $prompts */
        $prompts = collect($this->prompts);

        return $this->resolvePrimitives($prompts);
    }

    public function perPage(?int $requestedPerPage = null): int
    {
        return min($requestedPerPage ?? $this->defaultPaginationLength, $this->maxPaginationLength);
    }

    public function hasCapability(string $capability): bool
    {
        if (! str_contains($capability, '.')) {
            return array_key_exists($capability, $this->serverCapabilities);
        }

        return data_get($this->serverCapabilities, $capability) === true;
    }

    public function streamsSubscriptions(): bool
    {
        return $this->subscriptions instanceof Closure;
    }

    /**
     * The notifications the server delivers on an open subscriptions/listen stream.
     *
     * @return iterable<mixed>
     */
    public function notificationsFor(Subscription $subscription): iterable
    {
        if (! $this->subscriptions instanceof Closure) {
            return [];
        }

        return ($this->subscriptions)($subscription);
    }

    /**
     * @template T of Primitive
     *
     * @param  Collection<int, T|string>  $primitive
     * @return Collection<int, T>
     */
    private function resolvePrimitives(Collection $primitive): Collection
    {
        return $primitive->map(fn (Primitive|string $primitiveClass) => is_string($primitiveClass)
                ? Container::getInstance()->make($primitiveClass)
                : $primitiveClass)
            ->filter(fn (Primitive $primitive): bool => $primitive->eligibleForRegistration());
    }

    private function isResourceTemplate(Resource|string $resource): bool
    {
        return $resource instanceof HasUriTemplate || (is_string($resource) && is_subclass_of($resource, HasUriTemplate::class));
    }
}
