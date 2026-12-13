# AGENTS.md
!!!Important Don't add any coment.
!!!Important Never add implementation or test-fixture code solely to make tests pass. Tests must exercise real behavior through existing public APIs; if behavior cannot be tested without a hook, redesign the test or implementation instead.



### Running Tests
```bash
composer test              # Run all tests (lint, unit, types)
composer test:unit         # Run unit tests with Pest (requires 91.2% coverage)
composer test:lint         # Run code style checks (Pint + Rector)
composer test:types        # Run static analysis with PHPStan
```

### Running Individual Tests
```bash
vendor/bin/pest                                    # Run all Pest tests
vendor/bin/pest tests/Unit/ServerTest.php         # Run specific test file
vendor/bin/pest --filter="test_name"              # Run specific test
vendor/bin/pest tests/Feature                     # Run feature tests only
vendor/bin/pest tests/Unit                        # Run unit tests only
```

### Code Formatting


### Development Server
```bash
composer serve             # Start Testbench development server
php vendor/bin/testbench serve
```

### Artisan Commands (via Testbench)
```bash
php vendor/bin/testbench mcp:start {server}                      # Start MCP server
php vendor/bin/testbench mcp:inspect {server}                    # Inspect MCP server
php vendor/bin/testbench mcp:from-server {name}                  # Generate server class
php vendor/bin/testbench mcp:from-tool {name}                    # Generate tool class
php vendor/bin/testbench mcp:from-resource {name}                # Generate resource class
php vendor/bin/testbench mcp:from-resource-template {name}       # Generate resource template class
php vendor/bin/testbench mcp:from-prompt {name}                  # Generate prompt class
```

## Architecture

### Core Components

#### Server (src/Server.php)
The abstract base class for MCP servers. Custom servers extend this class and define:
- `$name` and `$version` - Server metadata
- `$instructions` - Instructions for AI agents
- `$tools` - Array of Tool classes
- `$resources` - Array of Resource classes
- `$prompts` - Array of Prompt classes
- `$capabilities` - Server capability flags
- `$methods` - JSON-RPC method handlers

The Server handles:
- JSON-RPC message parsing and routing
- Per-request protocol metadata validation
- Method dispatch to Tool/Resource/Prompt handlers
- Transport layer abstraction (stdio/HTTP)

#### Primitives (Tools, Resources, Prompts)

**Tool** (src/Server/Tool.php)
- Represents executable actions that AI agents can call
- Must implement `handle(Request $request): Response` method
- Define input schema fromCallback `schema(JsonSchema $schema): array`
- Can use annotations: `IsReadOnly`, `IsDestructive`, `IsIdempotent`, `IsOpenWorld`

**Resource** (src/Server/Resource.php)
- Represents readable data sources (files, logs, database records)
- Must implement `handle()` method returning string content
- Define `$uri` and `$mimeType` properties
- URI defaults to `file://resources/{kebab-case-name}`

**Resource Template** (Interface-based pattern)
- Parameterized resources fromCallback simplified URI Templates via `UriTemplate` class
- Extend `Resource` class and implement `SupportsURITemplate` interface
- Define `uriTemplate()` method returning `UriTemplate` object
- Supports simple variable substitution only:
  - Simple placeholders: `{variable}` - Basic variable substitution
  - Multiple variables: `{var1}/{var2}` - Multiple placeholders in a path
  - Variables match a single path segment (cannot span multiple segments)
  - Alphanumeric variable names only
- Does NOT support advanced RFC 6570 operators: `{+var}`, `{#var}`, `{.var}`, `{/var}`, `{?var}`, `{&var}`, `{var*}`
- Must implement `handle(Request $request): Response` to receive extracted variables
- Variables are automatically extracted from URI matching
- Support MCP annotations: `#[Audience]`, `#[Priority]`, `#[LastModified]`
- Listed via `resources/templates/list` method
- Read via `resources/read` with URI matching and variable extraction

**Prompt** (src/Server/Prompt.php)
- Represents prompt templates or instructions for AI agents
- Must implement `handle(): Response` method
- Can define arguments fromCallback `arguments(): array`

#### Request/Response

**Request** (src/Request.php)
- Wraps JSON-RPC request parameters
- Provides validation via `validate(array $rules)`
- Access arguments via `get()`, `all()`, etc.

**Response** (src/Response.php)
- Static factory methods: `text()`, `blob()`, `error()`
- Chainable methods: `withNotification()`, `withMetadata()`

### Transport Layer

Located in `src/Server/Transport/`:
- **StdioTransport** - Standard input/output for CLI usage
- **HttpTransport** - HTTP-based transport for web endpoints
- **FakeTransporter** - For testing

All transports implement the `Transport` contract.

### JSON-RPC Protocol

Core protocol classes in `src/Server/Transport/`:
- `JsonRpcRequest` - Incoming requests with method and params
- `JsonRpcResponse` - Outgoing content with result or error
- `JsonRpcNotification` - One-way notifications

### Method Handlers

Located in `src/Server/Methods/`:
- `Discover` - Supported versions, capabilities, and identity
- `ListTools`, `CallTool` - Tool operations
- `ListResources`, `ReadResource`, `ListResourceTemplates` - Resource operations
- `ListPrompts`, `GetPrompt` - Prompt operations
- `CompletionComplete` - Completion operations
- `Listen` - Long-lived change notification stream

Each implements the `Method` contract with a `handle()` method.

### Service Provider Integration

The `McpServiceProvider` (src/Server/McpServiceProvider.php):
- Publishes routes to `routes/ai.php`
- Publishes views to `resources/views/mcp/`
- Publishes stubs for code generation
- Registers console commands
- Loads `routes/ai.php` automatically if it exists

### HTTP/OAuth Support

- OAuth registration endpoint at `src/Server/Http/Controllers/OAuthRegisterController.php`
- Middleware: `AddAuthorizationFramingHeaders`, `AddWwwAuthenticateHeader`, `ReorderJsonAccept`
- Configure allowed redirect domains in `config/mcp.php`

### Testing Utilities

Located in `src/Server/Testing/`:
- `TestResponse` - Fluent assertions for content
- `PendingTestResponse` - Build test requests
- Static method calls on Server classes proxy to test helpers

Example:
```php
MyServer::callTool('say-hi')
    ->with('name', 'John')
    ->assertSee('Hello, John!');
```

## Code Structure

```
src/
├── Server.php                    # Abstract server base class
├── Request.php, Response.php     # Request/response wrappers
├── Console/Commands/             # Artisan commands
├── Server/
│   ├── Tool.php                  # Abstract tool base
│   ├── Resource.php              # Abstract resource base
│   ├── Prompt.php                # Abstract prompt base
│   ├── Primitive.php             # Shared primitive logic
│   ├── Registrar.php             # Registers routes/servers
│   ├── ServerContext.php         # Server runtime context
│   ├── Methods/                  # JSON-RPC method handlers
│   ├── Transport/                # Transport implementations
│   ├── Content/                  # Content types (Text, Blob, Notification)
│   ├── Completions/              # Completion support (CompletionResult, CompletionHelper)
│   ├── Testing/                  # Testing utilities
│   └── Tools/Annotations/        # Tool annotation attributes
```

## Key Patterns

### Creating a Server
```php
class MyServer extends Server
{
    protected string $name = 'My MCP Server';
    protected string $version = '1.0.0';

    protected array $tools = [
        MyTool::class,
    ];

    protected array $resources = [
        MyResource::class,
    ];
}
```

### Creating a Tool
```php
class MyTool extends Tool
{
    protected string $description = 'Tool description';

    public function handle(Request $request): Response
    {
        $request->validate(['param' => 'required|string']);
        $value = $request->get('param');
        return Response::text("Result: $value");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'param' => $schema->string()->description('Parameter')->required(),
        ];
    }
}
```

### Creating a Resource
```php
class MyResource extends Resource
{
    protected string $uri = 'file://data/my-resource';
    protected string $mimeType = 'text/plain';

    public function description(): string
    {
        return 'Resource description';
    }

    public function handle(): string
    {
        return 'Resource content';
    }
}
```

### Creating a Resource Template

#[Priority(0.9)]
class UserFileResource extends Resource implements SupportsUriTemplate
{
    protected string $mimeType = 'text/plain';
    protected string $description = 'Access user files by ID';

    public function uriTemplate(): UriTemplate
    {
        return new UriTemplate('file://users/{userId}/files/{fileId}');
    }

    public function handle(Request $request): Response
    {
        // Variables automatically extracted from URI template pattern
        $userId = $request->get('userId');
        $fileId = $request->get('fileId');

        $user = User::findOrFail($userId);
        $file = $user->files()->where('id', $fileId)->firstOrFail();

        return Response::text($file->contents);
    }
}
```

**URI Template Examples:**
```php
// Simple variable
new UriTemplate('file://users/{userId}')
// Matches: file://users/123

// Multiple variables in path segments
new UriTemplate('file://users/{userId}/files/{fileId}')
// Matches: file://users/123/files/456

// Multiple variables in API-style paths
new UriTemplate('https://api.example.com/{version}/users/{userId}')
// Matches: https://api.example.com/v1/users/123

// Important: Variables cannot span multiple path segments
UriTemplate('file://files/{filename}')->match('file://files/document.txt')
// Returns: ['filename' => 'document.txt']

UriTemplate('file://files/{filename}')->match('file://files/folder/document.txt')
// Returns: null (variable cannot match 'folder/document.txt')
```

### Creating a Prompt
```php
class MyPrompt extends Prompt
{
    protected string $description = 'Prompt description';

    public function handle(): Response
    {
        return Response::text('Prompt instructions');
    }

    public function arguments(): array
    {
        return [
            Argument::from('arg1', 'Argument description')->required(),
        ];
    }
}
```

### Completions

Completions provide IDE-like autocompletion for Prompt arguments and Resource template variables. Primitives opt-in by implementing the `SupportsCompletion` interface.

**Core Concepts**:
- **Context-aware**: Access current argument values via Request object
- **100-item limit**: CompletionResult automatically enforces MCP specification limit
- **Optional metadata**: Include `total` and `hasMore` for informational purposes
- **Helper utilities**: Built-in filtering, ranking, and pagination helpers

**Example: Basic Completion for Prompt**

{
    protected string $description = 'Select a programming language';

    public function arguments(): array
    {
        return [
            Argument::from('language', 'Programming language')->required(),
        ];
    }

    public function complete(Request $request, string $argument, string $value): CompletionResponse
    {
        if ($argument !== 'language') {
            return CompletionResponse::empty();
        }

        $languages = ['php', 'python', 'javascript', 'typescript', 'go', 'rust'];
        $matches = CompletionHelper::filterByPrefix($languages, $value);

        return CompletionResponse::from($matches);
    }

    public function handle(Request $request): Response
    {
        return Response::text("Selected: {$request->get('language')}");
    }
}
```

**Example: Context-Aware Completion**

```php
class ProjectTaskPrompt extends Prompt implements SupportsCompletion
{
    protected string $description = 'Select project and task';

    public function arguments(): array
    {
        return [
            Argument::from('projectId', 'Project ID')->required(),
            Argument::from('taskId', 'Task ID')->required(),
        ];
    }

    public function complete(Request $request, string $argument, string $value): CompletionResult
    {
        return match ($argument) {
            'projectId' => CompletionResult::from(['project-1', 'project-2', 'project-3']),
            'taskId' => $this->completeTaskId($request, $value),
            default => CompletionResult::empty(),
        };
    }

    protected function completeTaskId(Request $request, string $value): CompletionResult
    {
        $projectId = $request->get('projectId');

        if (! $projectId) {
            return CompletionResult::empty();
        }

        $tasks = [
            'project-1' => ['task-1-1', 'task-1-2'],
            'project-2' => ['task-2-1', 'task-2-2'],
        ];

        $projectTasks = $tasks[$projectId] ?? [];

        return CompletionResult::from($projectTasks);
    }

    public function handle(Request $request): Response
    {
        return Response::text("Project: {$request->get('projectId')}, Task: {$request->get('taskId')}");
    }
}
```

**Example: Resource Template Completion**

{
    protected string $mimeType = 'text/plain';
    protected string $description = 'Access user files';

    public function uriTemplate(): UriTemplate
    {
        return new UriTemplate('file://users/{userId}/files/{fileId}');
    }

    public function complete(Request $request, string $argument, string $value): CompletionResult
    {
        return match ($argument) {
            'userId' => CompletionResult::from(['user-1', 'user-2', 'user-3']),
            'fileId' => $this->completeFileId($request, $value),
            default => CompletionResult::empty(),
        };
    }

    protected function completeFileId(Request $request, string $value): CompletionResult
    {
        $userId = $request->get('userId');

        if (! $userId) {
            return CompletionResult::empty();
        }

        $files = [
            'user-1' => ['file1.txt', 'file2.txt'],
            'user-2' => ['doc1.txt', 'doc2.txt'],
        ];

        $userFiles = $files[$userId] ?? [];

        return CompletionResult::from($userFiles);
    }

    public function handle(Request $request): Response
    {
        return Response::text("User: {$request->get('userId')}, File: {$request->get('fileId')}");
    }
}
```

**CompletionHelper Utilities**


CompletionHelper::filterBySubstring(['javascript', 'typescript'], 'script');

CompletionHelper::fuzzyMatch(['python', 'pytorch'], 'pyt', threshold: 0.6);

CompletionHelper::rankByRelevance(['py', 'python', 'copywriting'], 'py');

CompletionHelper::paginate($items, limit: 50, offset: 0);
```

**Testing Completions**

```php
MyServer::completion(LanguagePrompt::class, 'language', 'py')
    ->assertHasCompletions(['python'])
    ->assertCompletionCount(1);

MyServer::completion(
    ProjectTaskPrompt::class,
    'taskId',
    '',
    ['projectId' => 'project-1']
)
    ->assertHasCompletions(['task-1-1', 'task-1-2'])
    ->assertCompletionValues(['task-1-1', 'task-1-2'])
    ->assertCompletionCount(2);
```

**Key Points**:
- Completions are optional - only implement for arguments that benefit from autocomplete
- Context values from Request reflect what the user has already filled in
- CompletionResult enforces 100-item limit automatically via truncation
- Use CompletionHelper utilities for common filtering patterns
- Both Prompt and Resource support completions via the same interface

### Logging

The package supports MCP logging specification with per-session log level filtering. Servers can send structured log messages to clients fromCallback the `Response::log()` factory method.

**Log Levels** (RFC 5424 syslog severity):
- Emergency, Alert, Critical, Error, Warning, Notice, Info, Debug
- Default level: Info (filters out Debug logs by default)
- Clients can change the level via `logging/setLevel` JSON-RPC method

**Basic Usage**:

{
    public function handle(Request $request): Generator
    {
        yield Response::log(LogLevel::INFO, 'Connecting to database');

        try {
            $result = DB::query(...);

            yield Response::log(
                LogLevel::DEBUG,
                ['query' => $sql, 'rows' => $result->count()],
                'database'
            );

            yield Response::text("Found {$result->count()} records");
        } catch (\Exception $e) {
            yield Response::log(
                LogLevel::ERROR,
                ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()],
                'database'
            );

            yield Response::error('Database query failed');
        }
    }
}
```

**API Signature**:
```php
Response::log(LogLevel $level, mixed $data, ?string $logger = null): Response
```

- `$level`: One of the 8 RFC 5424 log levels
- `$data`: String message or array/object with structured data
- `$logger`: Optional logger name for categorization (e.g., 'database', 'auth', 'api')

**Log Filtering**:
- Logs are automatically filtered per-session based on the client's configured level
- Only logs with severity >= configured level are sent to the client
- Default level is Info before the client calls `logging/setLevel`
- Filtering happens transparently during response streaming

**MCP Protocol**:
- Logs are sent as `notifications/message` notifications
- Format: `{"level": "error", "data": {...}, "logger": "optional-name"}`
- Clients receive real-time log notifications during tool/resource execution
- Server declares `logging` capability in initialize response

**Testing**:

    MyServer::tool(MyTool::class)
        ->assertLogSent(LogLevel::INFO, 'Starting')
        ->assertLogSent(LogLevel::DEBUG, 'Processing')
        ->assertLogCount(2)
        ->assertLogNotSent(LogLevel::ERROR);
});
```

**Test Assertions**:
- `assertLogSent(LogLevel $level, ?string $contains = null)`: Assert a log was sent with optional content matching
- `assertLogNotSent(LogLevel $level)`: Assert a log level was not sent
- `assertLogCount(int $count)`: Assert the total number of log notifications


- There are no protocol sessions; every request is processed on its own
- Custom method handlers can be registered via `addMethod()`
