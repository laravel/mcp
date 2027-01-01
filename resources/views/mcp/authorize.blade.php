<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    {{-- Inline script to detect system dark mode preference and apply it immediately --}}
    <script>
        (function() {
            const appearance = '{{ $appearance ?? "system" }}';

            if (appearance === 'system') {
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                if (prefersDark) {
                    document.documentElement.classList.add('dark');
                }
            }
        })();
    </script>

    <title>{{ __('Authorize Application') }} - {{ config('app.name', 'MCP Server') }}</title>

    <link rel="icon" type="image/png" href="/favicon-96x96.png" sizes="96x96" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <link rel="shortcut icon" href="/favicon.ico" />
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png" />
    <meta name="apple-mobile-web-app-title" content="{{ __('Authorize MCP') }}" />
    <link rel="manifest" href="/site.webmanifest" />

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

    @vite(['resources/css/app.css'])

    <style>
        @layer theme, base, components, utilities;

        @layer theme {
            :where(:root) {
                --color-background: oklch(1 0 0);
                --color-foreground: oklch(0.145 0 0);
                --color-card: oklch(1 0 0);
                --color-card-foreground: oklch(0.145 0 0);
                --color-primary: oklch(0.205 0 0);
                --color-primary-foreground: oklch(0.985 0 0);
                --color-muted: oklch(0.97 0 0);
                --color-muted-foreground: oklch(0.556 0 0);
                --color-accent: oklch(0.97 0 0);
                --color-accent-foreground: oklch(0.205 0 0);
                --color-border: oklch(0.922 0 0);
                --color-input: oklch(0.922 0 0);
                --color-ring: oklch(0.87 0 0);
            }

            :where(.dark) {
                --color-background: oklch(0.145 0 0);
                --color-foreground: oklch(0.985 0 0);
                --color-card: oklch(0.145 0 0);
                --color-card-foreground: oklch(0.985 0 0);
                --color-primary: oklch(0.985 0 0);
                --color-primary-foreground: oklch(0.205 0 0);
                --color-muted: oklch(0.269 0 0);
                --color-muted-foreground: oklch(0.708 0 0);
                --color-accent: oklch(0.269 0 0);
                --color-accent-foreground: oklch(0.985 0 0);
                --color-border: oklch(0.269 0 0);
                --color-input: oklch(0.269 0 0);
                --color-ring: oklch(0.439 0 0);
            }
        }

        @layer base {
            html {
                background-color: var(--color-background);
            }

            *,
            ::after,
            ::before {
                border-color: var(--color-border);
            }
        }

        @layer components {
            .bg-background { background-color: var(--color-background); }
            .bg-card { background-color: var(--color-card); }
            .bg-muted\/50 { background-color: color-mix(in oklab, var(--color-muted) 50%, transparent); }
            .bg-primary { background-color: var(--color-primary); }
            .bg-primary\/10 { background-color: color-mix(in oklab, var(--color-primary) 10%, transparent); }
            .text-foreground { color: var(--color-foreground); }
            .text-card-foreground { color: var(--color-card-foreground); }
            .text-muted-foreground { color: var(--color-muted-foreground); }
            .text-primary { color: var(--color-primary); }
            .text-primary-foreground { color: var(--color-primary-foreground); }
            .border-input { border-color: var(--color-input); }
            .ring-offset-background { --tw-ring-offset-color: var(--color-background); }
            .focus-visible\:ring-ring:focus-visible { --tw-ring-color: var(--color-ring); }

            @media (hover: hover) {
                .hover\:bg-accent:hover { background-color: var(--color-accent); }
                .hover\:text-accent-foreground:hover { color: var(--color-accent-foreground); }
                .hover\:bg-primary\/90:hover { background-color: color-mix(in oklab, var(--color-primary) 90%, transparent); }
            }
        }
    </style>
</head>
<body class="font-sans antialiased bg-background text-foreground">
<div class="min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-md">
        <!-- Card Container -->
        <div class="rounded-lg border bg-card text-card-foreground shadow-sm">
            <!-- Header -->
            <div class="flex flex-col space-y-1.5 p-6">
                <div class="flex items-center justify-center mb-4">
                    @if ($client->logo_uri ?? null)
                    <img src="{{ $client->logo_uri }}" alt="{{ $client->name }}" class="h-12 w-12 rounded object-contain">
                    @else
                    <!-- Shield Icon -->
                    <svg class="h-12 w-12 text-primary" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.618 5.984A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.031 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                    </svg>
                    @endif
                </div>

                <h3 class="text-2xl font-semibold leading-none tracking-tight text-center">
                    {{ __('Authorize :name', ['name' => $client->name]) }}
                </h3>

                <p class="text-sm text-muted-foreground text-center">
                    {{ __('This application will be able to:') }}<br/>{{ __('Use available MCP functionality.') }}
                </p>

                @php
                    $clientId = (string) request()->query('client_id');
                    $metadataHost = str_starts_with($clientId, 'https://') ? parse_url($clientId, PHP_URL_HOST) : null;
                    $redirectUri = request()->query('redirect_uri')
                        ?: (($metadataHost ? app(\Laravel\Passport\ClientRepository::class)->find($clientId) : $client)->redirect_uris[0] ?? null);
                @endphp
                @if ($redirectUri)
                <p class="text-xs text-muted-foreground text-center break-all">
                    {{ __('You will be redirected to :uri', ['uri' => $redirectUri]) }}
                </p>
                @endif

                @if ($metadataHost)
                <p class="text-xs text-muted-foreground text-center break-all">
                    {{ __('Client details provided by :host', ['host' => $metadataHost]) }}
                </p>
                @endif

                @if ($redirectUri && (! in_array(parse_url($redirectUri, PHP_URL_SCHEME), ['http', 'https'], true) || in_array(strtolower((string) parse_url($redirectUri, PHP_URL_HOST)), ['localhost', '127.0.0.1', '[::1]'], true)))
                <p class="text-xs text-center text-amber-600 dark:text-amber-400">
                    {{ __('This application runs on your device. Only continue if you started this request.') }}
                </p>
                @endif

                @if ($client->client_uri ?? null)
                <a href="{{ $client->client_uri }}" target="_blank" rel="noopener noreferrer" class="text-sm text-primary underline text-center">
                    {{ $client->client_uri }}
                </a>
                @endif
            </div>

            <!-- Content -->
            <div class="p-6 pt-0 space-y-4">
                <!-- User Info -->
                <div class="rounded-lg border p-4 bg-muted/50">
                    <p class="text-sm text-muted-foreground mb-2">{{ __('Logged in as:') }}</p>
                    <p class="font-medium">{{ $user->email }}</p>
                </div>

                <!-- Scopes / Permissions -->
                @if(count($scopes) > 0)
                    <div class="space-y-2">
                        <p class="text-sm font-medium">{{ __('Permissions:') }}</p>

                        <ul class="space-y-2">
                            @foreach($scopes as $scope)
                                <li class="flex items-start gap-2">
                                    <div class="rounded-full bg-primary/10 p-1 mt-0.5">
                                        <div class="h-1.5 w-1.5 rounded-full bg-primary"></div>
                                    </div>
                                    <span class="text-sm text-muted-foreground">
                                        {{ $scope->description }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <!-- Footer With Buttons -->
            <div class="flex items-center p-6 pt-0 gap-3">
                <!-- Deny Form -->
                <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="state" value="">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" class="inline-flex items-center justify-center whitespace-nowrap rounded-md text-sm font-medium ring-offset-background transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 border border-input bg-background hover:bg-accent hover:text-accent-foreground h-10 px-4 py-2 w-full">
                        <svg class="mr-2 h-4 w-4" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                        {{ __('Cancel') }}
                    </button>
                </form>

                <!-- Approve Form -->
                <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1" id="authorizeForm">
                    @csrf
                    <input type="hidden" name="state" value="">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" class="inline-flex items-center justify-center whitespace-nowrap rounded-md text-sm font-medium ring-offset-background transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 bg-primary text-primary-foreground hover:bg-primary/90 h-10 px-4 py-2 w-full" id="authorizeButton">
                        <span id="authorizeText">{{ __('Authorize') }}</span>

                        <svg id="loadingSpinner" class="animate-spin -ml-1 mr-3 h-4 w-4 text-white hidden" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('authorizeForm');
        const button = document.getElementById('authorizeButton');
        const authorizeText = document.getElementById('authorizeText');
        const loadingSpinner = document.getElementById('loadingSpinner');

        form.addEventListener('submit', function(e) {
            // Show loading state...
            button.disabled = true;
            authorizeText.textContent = @json(__('Authorizing...'));
            loadingSpinner.classList.remove('hidden');

            // After form submission, watch for redirect and close window...
            setTimeout(function() {
                const checkRedirect = setInterval(function() {
                    // If URL changed or we have OAuth params, redirect happened...
                    if (!window.location.href.includes('/oauth/authorize') ||
                        window.location.search.includes('code=') ||
                        window.location.search.includes('error=')) {
                        clearInterval(checkRedirect);
                        window.close();
                    }
                }, 100);

                // Fallback: Close after five seconds...
                setTimeout(function() {
                    clearInterval(checkRedirect);
                    window.close();
                }, 5000);
            }, 200);
        });

        // Handle cancel button...
        const cancelForm = document.querySelector('form[method="POST"]:has(input[name="_method"][value="DELETE"])');
        if (cancelForm) {
            cancelForm.addEventListener('submit', function(e) {
                setTimeout(function() {
                    window.close();
                }, 200);
            });
        }
    });
</script>
</body>
</html>
