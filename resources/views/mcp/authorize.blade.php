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

    <style>
        :root {
            --mcp-background: oklch(1 0 0);
            --mcp-foreground: oklch(0.145 0 0);
            --mcp-muted: oklch(0.97 0 0);
            --mcp-muted-foreground: oklch(0.556 0 0);
            --mcp-border: oklch(0.922 0 0);
            --mcp-primary: oklch(0.205 0 0);
            --mcp-primary-foreground: oklch(0.985 0 0);
            --mcp-accent: oklch(0.97 0 0);
            --mcp-ring: oklch(0.708 0 0);
        }

        html.dark {
            --mcp-background: oklch(0.145 0 0);
            --mcp-foreground: oklch(0.985 0 0);
            --mcp-muted: oklch(0.269 0 0);
            --mcp-muted-foreground: oklch(0.708 0 0);
            --mcp-border: oklch(0.269 0 0);
            --mcp-primary: oklch(0.985 0 0);
            --mcp-primary-foreground: oklch(0.205 0 0);
            --mcp-accent: oklch(0.269 0 0);
            --mcp-ring: oklch(0.439 0 0);
        }

        html {
            background-color: var(--mcp-background);
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background-color: var(--mcp-background);
            color: var(--mcp-foreground);
            font-family: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji', 'Segoe UI Symbol', 'Noto Color Emoji';
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }

        p, h3, ul, form {
            margin: 0;
        }

        ul {
            padding: 0;
            list-style: none;
        }

        .mcp-page {
            display: flex;
            min-height: 100vh;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        .mcp-container {
            width: 100%;
            max-width: 28rem;
        }

        .mcp-card {
            border: 1px solid var(--mcp-border);
            border-radius: 0.5rem;
            background-color: var(--mcp-background);
            color: var(--mcp-foreground);
            box-shadow: 0 1px 2px 0 rgb(0 0 0 / 0.05);
        }

        .mcp-card-header {
            display: flex;
            flex-direction: column;
            gap: 0.375rem;
            padding: 1.5rem;
        }

        .mcp-card-content {
            display: flex;
            flex-direction: column;
            gap: 1rem;
            padding: 0 1.5rem 1.5rem;
        }

        .mcp-card-footer {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0 1.5rem 1.5rem;
        }

        .mcp-logo {
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem;
        }

        .mcp-logo img, .mcp-logo-icon {
            width: 3rem;
            height: 3rem;
        }

        .mcp-logo img {
            border-radius: 0.25rem;
            object-fit: contain;
        }

        .mcp-logo-icon {
            color: var(--mcp-primary);
        }

        .mcp-title {
            font-size: 1.5rem;
            font-weight: 600;
            letter-spacing: -0.025em;
            line-height: 1;
            text-align: center;
        }

        .mcp-text {
            font-size: 0.875rem;
            line-height: 1.25rem;
            text-align: center;
            color: var(--mcp-muted-foreground);
        }

        .mcp-text-small {
            font-size: 0.75rem;
            line-height: 1rem;
            text-align: center;
            color: var(--mcp-muted-foreground);
            word-break: break-all;
        }

        .mcp-link {
            font-size: 0.875rem;
            line-height: 1.25rem;
            text-align: center;
            color: var(--mcp-primary);
            text-decoration: underline;
        }

        .mcp-user {
            border: 1px solid var(--mcp-border);
            border-radius: 0.5rem;
            padding: 1rem;
            background-color: color-mix(in oklab, var(--mcp-muted) 50%, transparent);
        }

        .mcp-user .mcp-text {
            margin-bottom: 0.5rem;
            text-align: start;
        }

        .mcp-user-email {
            font-weight: 500;
        }

        .mcp-permissions {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .mcp-permissions-title {
            font-size: 0.875rem;
            font-weight: 500;
            line-height: 1.25rem;
        }

        .mcp-permissions ul {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .mcp-permission {
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
        }

        .mcp-permission-dot {
            margin-top: 0.125rem;
            border-radius: 9999px;
            padding: 0.25rem;
            background-color: color-mix(in oklab, var(--mcp-primary) 10%, transparent);
        }

        .mcp-permission-dot::after {
            display: block;
            width: 0.375rem;
            height: 0.375rem;
            border-radius: 9999px;
            background-color: var(--mcp-primary);
            content: '';
        }

        .mcp-permission .mcp-text {
            text-align: start;
        }

        .mcp-form {
            flex: 1 1 0%;
        }

        .mcp-button {
            display: inline-flex;
            width: 100%;
            height: 2.5rem;
            align-items: center;
            justify-content: center;
            border: 1px solid var(--mcp-border);
            border-radius: 0.375rem;
            padding: 0.5rem 1rem;
            background-color: var(--mcp-background);
            color: inherit;
            font: inherit;
            font-size: 0.875rem;
            font-weight: 500;
            line-height: 1.25rem;
            white-space: nowrap;
            cursor: pointer;
            transition: background-color 150ms, color 150ms;
        }

        .mcp-button:hover {
            background-color: var(--mcp-accent);
        }

        .mcp-button:focus-visible {
            outline: 2px solid var(--mcp-ring);
            outline-offset: 2px;
        }

        .mcp-button:disabled {
            pointer-events: none;
            opacity: 0.5;
        }

        .mcp-button-primary {
            border-color: transparent;
            background-color: var(--mcp-primary);
            color: var(--mcp-primary-foreground);
        }

        .mcp-button-primary:hover {
            background-color: color-mix(in oklab, var(--mcp-primary) 90%, transparent);
        }

        .mcp-button svg {
            width: 1rem;
            height: 1rem;
        }

        .mcp-cancel-icon {
            margin-right: 0.5rem;
        }

        .mcp-spinner {
            margin-right: 0.75rem;
            margin-left: -0.25rem;
            animation: mcp-spin 1s linear infinite;
        }

        .mcp-hidden {
            display: none;
        }

        @keyframes mcp-spin {
            to {
                transform: rotate(360deg);
            }
        }
    </style>

    <title>{{ __('Authorize Application') }} - {{ config('app.name', 'MCP Server') }}</title>

    <link rel="icon" type="image/png" href="/favicon-96x96.png" sizes="96x96" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <link rel="shortcut icon" href="/favicon.ico" />
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png" />
    <meta name="apple-mobile-web-app-title" content="{{ __('Authorize MCP') }}" />
    <link rel="manifest" href="/site.webmanifest" />

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

</head>
<body>
<div class="mcp-page">
    <div class="mcp-container">
        <!-- Card Container -->
        <div class="mcp-card">
            <!-- Header -->
            <div class="mcp-card-header">
                <div class="mcp-logo">
                    @if ($client->logo_uri ?? null)
                    <img src="{{ $client->logo_uri }}" alt="{{ $client->name }}">
                    @else
                    <!-- Shield Icon -->
                    <svg class="mcp-logo-icon" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.618 5.984A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.031 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                    </svg>
                    @endif
                </div>

                <h3 class="mcp-title">
                    {{ __('Authorize :name', ['name' => $client->name]) }}
                </h3>

                <p class="mcp-text">
                    {{ __('This application will be able to:') }}<br/>{{ __('Use available MCP functionality.') }}
                </p>

                @php($redirectUri = request()->query('redirect_uri', $client->redirect_uris[0] ?? null))
                @if ($redirectUri)
                <p class="mcp-text-small">
                    {{ __('You will be redirected to :uri', ['uri' => $redirectUri]) }}
                </p>
                @endif

                @if ($client->client_uri ?? null)
                <a href="{{ $client->client_uri }}" target="_blank" rel="noopener noreferrer" class="mcp-link">
                    {{ $client->client_uri }}
                </a>
                @endif
            </div>

            <!-- Content -->
            <div class="mcp-card-content">
                <!-- User Info -->
                <div class="mcp-user">
                    <p class="mcp-text">{{ __('Logged in as:') }}</p>
                    <p class="mcp-user-email">{{ $user->email }}</p>
                </div>

                <!-- Scopes / Permissions -->
                @if(count($scopes) > 0)
                    <div class="mcp-permissions">
                        <p class="mcp-permissions-title">{{ __('Permissions:') }}</p>

                        <ul>
                            @foreach($scopes as $scope)
                                <li class="mcp-permission">
                                    <div class="mcp-permission-dot"></div>
                                    <span class="mcp-text">
                                        {{ $scope->description }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <!-- Footer With Buttons -->
            <div class="mcp-card-footer">
                <!-- Deny Form -->
                <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="mcp-form">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="state" value="">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" class="mcp-button">
                        <svg class="mcp-cancel-icon" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                        {{ __('Cancel') }}
                    </button>
                </form>

                <!-- Approve Form -->
                <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="mcp-form" id="authorizeForm">
                    @csrf
                    <input type="hidden" name="state" value="">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" class="mcp-button mcp-button-primary" id="authorizeButton">
                        <span id="authorizeText">{{ __('Authorize') }}</span>

                        <svg id="loadingSpinner" class="mcp-spinner mcp-hidden" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle opacity="0.25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path opacity="0.75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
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
            loadingSpinner.classList.remove('mcp-hidden');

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
