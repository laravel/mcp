<?php

declare(strict_types=1);

namespace Laravel\Mcp\Server\Concerns;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

trait ValidatesClientMetadata
{
    /**
     * @return array<string, mixed>
     */
    protected function clientMetadataRules(): array
    {
        return [
            'client_name' => ['nullable', 'string', 'min:1', 'max:255'],
            'name' => ['nullable', 'string', 'min:1', 'max:255'],
            'redirect_uris' => ['required', 'array', 'min:1', 'max:10'],
            'redirect_uris.*' => ['bail', 'required', 'string', 'max:1024', function (string $attribute, $value, $fail): void {
                if (! $this->isValidRedirectUri($value)) {
                    $fail($attribute.' is not a valid URL.');

                    return;
                }

                if (! $this->isPermittedRedirectUri($value)) {
                    $fail($attribute.' is not a permitted redirect domain.');
                }
            }],
            'logo_uri' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'client_uri' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'token_endpoint_auth_method' => ['nullable', 'string'],
        ];
    }

    protected function isValidRedirectUri(string $value): bool
    {
        if (str_contains($value, '#')) {
            return false;
        }

        $scheme = parse_url($value, PHP_URL_SCHEME);

        if (! is_string($scheme)) {
            return false;
        }

        if (parse_url($value, PHP_URL_USER) !== null || parse_url($value, PHP_URL_PASS) !== null) {
            return false;
        }

        if (in_array($scheme, ['http', 'https'], true)) {
            return Str::isUrl($value, ['http', 'https']);
        }

        /** @var array<int, string> */
        $allowedSchemes = config('mcp.custom_schemes', []);
        $host = parse_url($value, PHP_URL_HOST);

        return in_array($scheme, $allowedSchemes, true) && is_string($host) && $host !== '';
    }

    protected function isPermittedRedirectUri(string $value): bool
    {
        if (! in_array(parse_url($value, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return true;
        }

        $allowsAll = in_array('*', config('mcp.redirect_domains', []), true);

        if ($allowsAll && parse_url($value, PHP_URL_SCHEME) === 'https') {
            return true;
        }

        if (($allowsAll || $this->hasLocalhostDomain()) && $this->isLocalhostUrl($value)) {
            return true;
        }

        return $this->matchesRedirectDomain($value);
    }

    protected function isLocalhostUrl(string $url): bool
    {
        $parts = parse_url($url);

        if ($parts === false || ($parts['scheme'] ?? null) !== 'http' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        return in_array($parts['host'] ?? null, ['localhost', '127.0.0.1', '[::1]'], true);
    }

    /**
     * Get the allowed redirect domains.
     *
     * @return array<int, string>
     */
    protected function allowedDomains(): array
    {
        /** @var array<int, string> */
        $allowedDomains = config('mcp.redirect_domains', []);

        return collect($allowedDomains)
            ->map(fn (string $domain): string => Str::contains($domain, '*') || Str::endsWith($domain, '/')
                ? $domain
                : "{$domain}/"
            )
            ->all();
    }

    protected function matchesRedirectDomain(string $value): bool
    {
        $redirect = parse_url($value);

        return collect($this->allowedDomains())->contains(function (string $domain) use ($value, $redirect): bool {
            if (! Str::contains($domain, '*')) {
                return Str::startsWith($value, $domain);
            }

            $pattern = parse_url($domain);

            if (! isset($pattern['host'], $redirect['host'])) {
                return false;
            }

            $path = $redirect['path'] ?? '';

            return Str::is($pattern['host'], $redirect['host'], ignoreCase: true)
                && Str::is($pattern['path'] ?? '*', $path)
                && Str::is($pattern['query'] ?? '*', $redirect['query'] ?? '')
                && preg_match('#(^|[/\\\\])\.\.?([/\\\\]|$)#', rawurldecode($path)) === 0
                && Arr::except($pattern, ['host', 'path', 'query']) === Arr::except($redirect, ['host', 'path', 'query']);
        });
    }

    protected function hasLocalhostDomain(): bool
    {
        /** @var array<int, string> */
        $domains = config('mcp.redirect_domains', []);

        return collect($domains)->contains(fn (string $domain): bool => in_array(
            rtrim(Str::after($domain, '://'), '/'),
            ['localhost', '127.0.0.1', '[::1]'],
            true,
        ));
    }
}
