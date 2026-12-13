# Release Notes

## [Unreleased](https://github.com/laravel/mcp/compare/v1.4.0...main)

## [v1.4.0](https://github.com/laravel/mcp/compare/v1.3.0...v1.4.0) - 2026-12-10

### What's Changed

* Check client extensions by id by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/mcp/pull/423
* Add Skill::make() to define skills from contents by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/427
* Validate the method and name headers of legacy requests when present by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/433
* Add embedded resource responses by [@gowtham-padala](https://github.com/gowtham-padala) in https://github.com/laravel/mcp/pull/401
* Validate the Mcp-Name header of task requests against the task id by [@sabira-khan](https://github.com/sabira-khan) in https://github.com/laravel/mcp/pull/425
* Time stdio responses from the request, not the server's last output by [@bram-pkg](https://github.com/bram-pkg) in https://github.com/laravel/mcp/pull/426

### New Contributors

* [@gowtham-padala](https://github.com/gowtham-padala) made their first contribution in https://github.com/laravel/mcp/pull/401
* [@sabira-khan](https://github.com/sabira-khan) made their first contribution in https://github.com/laravel/mcp/pull/425
* [@bram-pkg](https://github.com/bram-pkg) made their first contribution in https://github.com/laravel/mcp/pull/426

**Full Changelog**: https://github.com/laravel/mcp/compare/v1.3.0...v1.4.0

## [v1.3.0](https://github.com/laravel/mcp/compare/v1.2.1...v1.3.0) - 2026-11-23

### What's Changed

* Allow resolving the resource metadata URL of the OAuth challenge by [@talaridisTh](https://github.com/talaridisTh) in https://github.com/laravel/mcp/pull/382
* feat(oauth): make the authorize view translatable by [@fkrzski](https://github.com/fkrzski) in https://github.com/laravel/mcp/pull/411
* Fix stdio server ending by itself on Windows after a long idle period by [@GTCrais](https://github.com/GTCrais) in https://github.com/laravel/mcp/pull/408
* Fix OAuth challenge test on Laravel 12 by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/412
* Keep the method call meta when the test client adds a progress token by [@michaeldyrynda](https://github.com/michaeldyrynda) in https://github.com/laravel/mcp/pull/413
* Run client OAuth conformance scenarios and fix the gaps they expose by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/404
* Expose client capabilities to handlers and tests by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/414
* Add PHP 8.6 to the test matrix by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/418
* Add support for the MCP Skills extension by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/410

### New Contributors

* [@talaridisTh](https://github.com/talaridisTh) made their first contribution in https://github.com/laravel/mcp/pull/382
* [@fkrzski](https://github.com/fkrzski) made their first contribution in https://github.com/laravel/mcp/pull/411
* [@GTCrais](https://github.com/GTCrais) made their first contribution in https://github.com/laravel/mcp/pull/408
* [@michaeldyrynda](https://github.com/michaeldyrynda) made their first contribution in https://github.com/laravel/mcp/pull/413

**Full Changelog**: https://github.com/laravel/mcp/compare/v1.2.1...v1.3.0

## [v1.2.1](https://github.com/laravel/mcp/compare/v1.2.0...v1.2.1) - 2026-11-17

### What's Changed

* Add conformance fixtures and pin the conformance suite version by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/396
* Fix quick server and client conformance failures by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/397
* Resolve Tool classes in the Container in tests by [@EgoMaw](https://github.com/EgoMaw) in https://github.com/laravel/mcp/pull/399
* Answer legacy requests without the modern result fields by [@123mousab](https://github.com/123mousab) in https://github.com/laravel/mcp/pull/398
* Add progress notifications for streaming tools by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/403
* Use Guzzle request options for OAuth requests on Guzzle 8 by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/mcp/pull/405
* Validate Mcp-Param headers against tool call arguments by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/406

### New Contributors

* [@EgoMaw](https://github.com/EgoMaw) made their first contribution in https://github.com/laravel/mcp/pull/399
* [@123mousab](https://github.com/123mousab) made their first contribution in https://github.com/laravel/mcp/pull/398

**Full Changelog**: https://github.com/laravel/mcp/compare/v1.2.0...v1.2.1

## [v1.2.0](https://github.com/laravel/mcp/compare/v1.1.2...v1.2.0) - 2026-11-10

### What's Changed

* Bump stefanzweifel/git-auto-commit-action from 7.2.0 to 7.2.1 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/mcp/pull/383
* Add more JSON assertions for structured content by [@JurianArie](https://github.com/JurianArie) in https://github.com/laravel/mcp/pull/384
* Keep invalid UTF-8 header values out of the header mismatch message by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/mcp/pull/391
* Stop following redirects in the MCP HTTP client transport by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/392
* Dependency floor bump by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/393
* Return JSON-RPC errors instead of 500s for malformed requests and params by [@JurianArie](https://github.com/JurianArie) in https://github.com/laravel/mcp/pull/395
* Validate the Origin header on MCP web routes by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/394

### New Contributors

* [@JurianArie](https://github.com/JurianArie) made their first contribution in https://github.com/laravel/mcp/pull/384

**Full Changelog**: https://github.com/laravel/mcp/compare/v1.1.2...v1.2.0

## [v1.1.2](https://github.com/laravel/mcp/compare/v1.1.1...v1.1.2) - 2026-10-26

### What's Changed

* Limit OAuth requests to HTTP and HTTPS and cap response size by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/380
* Show the redirect URI on the OAuth authorize page by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/377
* Prevent the OAuth authorize page from being framed by default by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/376
* Allow MCP Apps without a ui.domain by [@nbullorini](https://github.com/nbullorini) in https://github.com/laravel/mcp/pull/381
* Check resolved addresses of OAuth discovery hosts by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/378

### New Contributors

* [@nbullorini](https://github.com/nbullorini) made their first contribution in https://github.com/laravel/mcp/pull/381

**Full Changelog**: https://github.com/laravel/mcp/compare/v1.1.1...v1.1.2

## [v1.1.1](https://github.com/laravel/mcp/compare/v1.1.0...v1.1.1) - 2026-10-21

### What's Changed

* Limit redirect URIs in dynamic client registration by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/373

**Full Changelog**: https://github.com/laravel/mcp/compare/v1.1.0...v1.1.1

## [v1.1.0](https://github.com/laravel/mcp/compare/v1.0.2...v1.1.0) - 2026-10-20

### What's Changed

* Remove security policy in favor of the org-wide default by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/369
* Bump shivammathur/setup-php from 2.37.2 to 2.40.0 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/mcp/pull/370
* Fix initialization compatibility with MCP 2025-03-26 clients by [@MohannadElemary](https://github.com/MohannadElemary) in https://github.com/laravel/mcp/pull/372
* Verify the resource advertises caller supplied OAuth metadata by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/371

### New Contributors

* [@MohannadElemary](https://github.com/MohannadElemary) made their first contribution in https://github.com/laravel/mcp/pull/372

**Full Changelog**: https://github.com/laravel/mcp/compare/v1.0.2...v1.1.0

## [v1.0.2](https://github.com/laravel/mcp/compare/v1.0.1...v1.0.2) - 2026-10-11

### What's Changed

* Migration from Mockery to Double by [@jasonmccreary](https://github.com/jasonmccreary) in https://github.com/laravel/mcp/pull/350
* Allow oauthRoutes() to skip dynamic client registration by [@ngunyimacharia](https://github.com/ngunyimacharia) in https://github.com/laravel/mcp/pull/352
* Bump to Double v1 by [@jasonmccreary](https://github.com/jasonmccreary) in https://github.com/laravel/mcp/pull/353
* Fix handling of trailing slash in discovery urls by [@jimbojsb](https://github.com/jimbojsb) in https://github.com/laravel/mcp/pull/354
* Stop sending structured content twice in execute_tools results by [@smotim](https://github.com/smotim) in https://github.com/laravel/mcp/pull/358
* Check isError before reading tool results in MCP app examples by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/mcp/pull/362
* Add config-driven MCP clients with GitHub, Linear and Playwright presets by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/357
* Include the tool title in annotations.title by [@Bjornftw](https://github.com/Bjornftw) in https://github.com/laravel/mcp/pull/364
* Reject requests with a null id by [@ggrigon](https://github.com/ggrigon) in https://github.com/laravel/mcp/pull/365
* Advertise token endpoint auth methods in OAuth metadata by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/366
* Reject legacy requests with an unsupported protocol version header by [@ggrigon](https://github.com/ggrigon) in https://github.com/laravel/mcp/pull/367

### New Contributors

* [@jasonmccreary](https://github.com/jasonmccreary) made their first contribution in https://github.com/laravel/mcp/pull/350
* [@ngunyimacharia](https://github.com/ngunyimacharia) made their first contribution in https://github.com/laravel/mcp/pull/352
* [@jimbojsb](https://github.com/jimbojsb) made their first contribution in https://github.com/laravel/mcp/pull/354
* [@smotim](https://github.com/smotim) made their first contribution in https://github.com/laravel/mcp/pull/358
* [@Bjornftw](https://github.com/Bjornftw) made their first contribution in https://github.com/laravel/mcp/pull/364
* [@ggrigon](https://github.com/ggrigon) made their first contribution in https://github.com/laravel/mcp/pull/365

**Full Changelog**: https://github.com/laravel/mcp/compare/v1.0.1...v1.0.2

## [v1.0.1](https://github.com/laravel/mcp/compare/v1.0.0...v1.0.1) - 2026-09-24

### What's Changed

* Validate loopback redirect URIs by parsed host by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/349

**Full Changelog**: https://github.com/laravel/mcp/compare/v1.0.0...v1.0.1

## [v1.0.0](https://github.com/laravel/mcp/compare/v0.9.5...v1.0.0) - 2026-09-14

### What's Changed

* Expose OAuth challenges on authenticated MCP routes by [@Gujiassh](https://github.com/Gujiassh) in https://github.com/laravel/mcp/pull/322
* Add the MCP conformance suite for local runs by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/327
* Update SKILL.blade.php by [@MartinCamen](https://github.com/MartinCamen) in https://github.com/laravel/mcp/pull/332
* `assertNotRegistered` method on `TestResponse` by [@gdebrauwer](https://github.com/gdebrauwer) in https://github.com/laravel/mcp/pull/334
* Asserting registered tools and prompts and resources by [@gdebrauwer](https://github.com/gdebrauwer) in https://github.com/laravel/mcp/pull/333
* Validate params shape on JSON-RPC notifications by [@shoemoney](https://github.com/shoemoney) in https://github.com/laravel/mcp/pull/331
* Honor server caching hints on the client by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/326
* Support nested request input with Laravel-style dot notation by [@ethanbray](https://github.com/ethanbray) in https://github.com/laravel/mcp/pull/336
* Updated HasStructuredContent so structured content always gets returned correctly. by [@Smoseby](https://github.com/Smoseby) in https://github.com/laravel/mcp/pull/339
* Revert "Updated HasStructuredContent so structured content always gets returned correctly." by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/340
* Port OAuth client logo and uri to 1.0 by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/342
* Serve legacy initialize clients alongside the modern protocol by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/341
* Sync 0.x changes and update phpunit.xml.dist by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/346

### New Contributors

* [@MartinCamen](https://github.com/MartinCamen) made their first contribution in https://github.com/laravel/mcp/pull/332
* [@shoemoney](https://github.com/shoemoney) made their first contribution in https://github.com/laravel/mcp/pull/331
* [@ethanbray](https://github.com/ethanbray) made their first contribution in https://github.com/laravel/mcp/pull/336
* [@Smoseby](https://github.com/Smoseby) made their first contribution in https://github.com/laravel/mcp/pull/339

**Full Changelog**: https://github.com/laravel/mcp/compare/v1.0.0-beta.1...v1.0.0

## [v0.9.5](https://github.com/laravel/mcp/compare/v0.9.4...v0.9.5) - 2026-09-09

### What's Changed

* Add oauth client logo and uri by [@benbjurstrom](https://github.com/benbjurstrom) in https://github.com/laravel/mcp/pull/337

### New Contributors

* [@benbjurstrom](https://github.com/benbjurstrom) made their first contribution in https://github.com/laravel/mcp/pull/337

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.9.4...v0.9.5

## [v0.9.4](https://github.com/laravel/mcp/compare/v0.9.3...v0.9.4) - 2026-08-13

### What's Changed

* \[0.x\] Update .gitattributes by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/mcp/pull/309
* Add searchable tool catalogs by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/317

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.9.3...v0.9.4

## [v0.9.3](https://github.com/laravel/mcp/compare/v0.9.1...v0.9.3) - 2026-08-10

### What's Changed

* Pin MCP Inspector to v1-latest by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/307
* Prompt for route parameter values in mcp:inspector by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/mcp/pull/294

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.9.2...v0.9.3

## [v0.9.2](https://github.com/laravel/mcp/compare/v0.9.1...v0.9.2) - 2026-08-06

### What's Changed

* Bump actions/checkout from 7.0.0 to 7.0.1 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/mcp/pull/274
* Fix mcp:inspector passing mcp:start {handle} as one argument instead of two by [@johankrijt](https://github.com/johankrijt) in https://github.com/laravel/mcp/pull/281

### New Contributors

* [@johankrijt](https://github.com/johankrijt) made their first contribution in https://github.com/laravel/mcp/pull/281

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.9.1...v0.9.2

## [v0.9.1](https://github.com/laravel/mcp/compare/v0.9.0...v0.9.1) - 2026-07-21

* Reject malformed JSON-RPC parameters by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/273

## [v0.9.0](https://github.com/laravel/mcp/compare/v0.8.2...v0.9.0) - 2026-07-16

### What's Changed

* Use negotiated MCP protocol version for HTTP client requests by [@andrew-downey](https://github.com/andrew-downey) in https://github.com/laravel/mcp/pull/257
* Improve test error when unexpected errors are found in response by [@axlon](https://github.com/axlon) in https://github.com/laravel/mcp/pull/259
* Fix schema return type in tool stub by [@axlon](https://github.com/axlon) in https://github.com/laravel/mcp/pull/261
* Bump stefanzweifel/git-auto-commit-action from 7.1.0 to 7.2.0 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/mcp/pull/263
* Bump stefanzweifel/git-auto-commit-action from 7.1.0 to 7.2.0 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/mcp/pull/264
* Fix nested OAuth resource path with preceding route parameters by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/mcp/pull/262
* Add `#[SensitiveParameter]` to parameters carrying secrets by [@axlon](https://github.com/axlon) in https://github.com/laravel/mcp/pull/265
* Fix CursorPaginator returning trailing items for a negative cursor offset by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/mcp/pull/267
* Update phpdoc for assertStructuredContent by [@chrisvanlier2005](https://github.com/chrisvanlier2005) in https://github.com/laravel/mcp/pull/268
* Fix DCR scope persistence for Passport clients by [@Gujiassh](https://github.com/Gujiassh) in https://github.com/laravel/mcp/pull/270
* Serialize structured content before asserting by [@chrisvanlier2005](https://github.com/chrisvanlier2005) in https://github.com/laravel/mcp/pull/269

### New Contributors

* [@andrew-downey](https://github.com/andrew-downey) made their first contribution in https://github.com/laravel/mcp/pull/257
* [@axlon](https://github.com/axlon) made their first contribution in https://github.com/laravel/mcp/pull/259
* [@dfinchenko](https://github.com/dfinchenko) made their first contribution in https://github.com/laravel/mcp/pull/267
* [@chrisvanlier2005](https://github.com/chrisvanlier2005) made their first contribution in https://github.com/laravel/mcp/pull/268

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.8.2...v0.9.0

### Upgrading To v0.9.0 From v0.8.0

<a name="custom-client-transports"></a>

#### Custom Client Transports

**Likelihood Of Impact: low**

The `Laravel\Mcp\Client\Contracts\Transport` contract now requires a `setProtocolVersion` method. The client calls this method after the `initialize` handshake so the transport can send the negotiated protocol version on subsequent requests.

If your application implements this contract, add the method to your transport:

```php
public function setProtocolVersion(string $version): void
{
    $this->protocolVersion = $version;
}













```
Transports that do not send per-request headers may implement the method as a no-op, as the first-party `StdioTransport` does.

<a name="client-protocol-version-negotiation"></a>

#### Client Protocol Version Negotiation

**Likelihood Of Impact: Medium**

The MCP client now validates the negotiated protocol version against the new `ProtocolVersion::clientSupported()` method rather than `ProtocolVersion::supported()`. The client supports `2025-11-25` and `2025-06-18`.

Connecting to a server that negotiates `2025-03-26` or `2024-11-05` previously succeeded and will now throw a `Laravel\Mcp\Exceptions\ClientException`.
The `ProtocolVersion::supported()` method is unchanged and still reports every version the *server* accepts.

## [v0.8.2](https://github.com/laravel/mcp/compare/v0.8.1...v0.8.2) - 2026-06-25

### What's Changed

* Bump shivammathur/setup-php from 2.37.1 to 2.37.2 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/mcp/pull/252
* feat: compute default AppResource ui.domain from current URL for Claude compatibility by [@cirolosapio](https://github.com/cirolosapio) in https://github.com/laravel/mcp/pull/231
* Bump actions/checkout from 6.0.3 to 7.0.0 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/mcp/pull/255
* Allow OAuth client registration without a client name by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/mcp/pull/254

### New Contributors

* [@cirolosapio](https://github.com/cirolosapio) made their first contribution in https://github.com/laravel/mcp/pull/231
* [@lazerg](https://github.com/lazerg) made their first contribution in https://github.com/laravel/mcp/pull/254

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.8.1...v0.8.2

## [v0.8.1](https://github.com/laravel/mcp/compare/v0.8.0...v0.8.1) - 2026-06-11

### What's Changed

* Add resources support to the MCP client by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/243
* feat: automatically convert model not found exceptions to proper error messages by [@calebdw](https://github.com/calebdw) in https://github.com/laravel/mcp/pull/244
* Add withHeaders() to the MCP web client by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/250
* Bump actions/checkout from 6.0.2 to 6.0.3 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/mcp/pull/251
* Centralize exception handling in method handlers with debug-aware errors by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/249

### New Contributors

* [@calebdw](https://github.com/calebdw) made their first contribution in https://github.com/laravel/mcp/pull/244

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.8.0...v0.8.1

## [v0.8.0](https://github.com/laravel/mcp/compare/v0.7.2...v0.8.0) - 2026-06-08

### What's Changed

* Add MCP client tool listing and calling by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/226
* Add MCP client Streamable HTTP transport by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/227
* Add named MCP clients with tool list caching by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/228
* Extract caching into RegisteredClient by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/230
* GitHub Actions hardening by [@nunomaduro](https://github.com/nunomaduro) in https://github.com/laravel/mcp/pull/234
* Remove MCP client tool-list caching layer by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/235
* Add Dependabot cooldown of 5 days by [@nunomaduro](https://github.com/nunomaduro) in https://github.com/laravel/mcp/pull/237
* Enable Dependabot auto-merge by [@nunomaduro](https://github.com/nunomaduro) in https://github.com/laravel/mcp/pull/238
* Make MCP client tools cacheable via recipe serialization by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/239
* Add OAuth layer for MCP web client by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/233
* Fix Mcp alias: correct facade class name by [@adelf](https://github.com/adelf) in https://github.com/laravel/mcp/pull/241
* Add prompts support to the MCP client by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/242

### New Contributors

* [@adelf](https://github.com/adelf) made their first contribution in https://github.com/laravel/mcp/pull/241

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.7.2...v0.8.0

## [v0.7.2](https://github.com/laravel/mcp/compare/v0.7.1...v0.7.2) - 2026-05-22

### What's Changed

* return $this from ->dump() by [@Gummibeer](https://github.com/Gummibeer) in https://github.com/laravel/mcp/pull/223
* Resolve URI template variables when testing resources by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/225
* Add MCP client foundation with stdio transport and ping by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/216

### New Contributors

* [@Gummibeer](https://github.com/Gummibeer) made their first contribution in https://github.com/laravel/mcp/pull/223

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.7.1...v0.7.2

## [v0.7.1](https://github.com/laravel/mcp/compare/v0.7.0...v0.7.1) - 2026-05-19

* Return 201 from OAuth client registration per RFC 7591 by [@danniehansen](https://github.com/danniehansen) in https://github.com/laravel/mcp/pull/207
* Fix TypeError when JSON-RPC request id is not a string or int by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/208
* Add ResourceLink content type (MCP spec 2025-06-18) by [@rupeshstha](https://github.com/rupeshstha) in https://github.com/laravel/mcp/pull/200
* Extract JSON-RPC primitives to shared namespace for client reuse by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/211
* Pin GitHub Actions to commit SHAs and add Dependabot config by [@joetannenbaum](https://github.com/joetannenbaum) in https://github.com/laravel/mcp/pull/213
* Bump shivammathur/setup-php from 2.37.0 to 2.37.1 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/mcp/pull/214
* Extract protocol versions to shared enum for client reuse by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/215
* Add Icon and Implementation (MCP spec 2025-11-25) by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/219

## [v0.7.0](https://github.com/laravel/mcp/compare/v0.6.7...v0.7.0) - 2026-04-21

* docs(readme): point test badge to workflow file URL by [@Gujiassh](https://github.com/Gujiassh) in https://github.com/laravel/mcp/pull/201
* Add MCP UI App support by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/196

## [v0.6.7](https://github.com/laravel/mcp/compare/v0.6.6...v0.6.7) - 2026-04-15

### What's Changed

* Fix route:cache memory exhaustion caused by circular reference by [@radumetes](https://github.com/radumetes) in https://github.com/laravel/mcp/pull/197

### New Contributors

* [@radumetes](https://github.com/radumetes) made their first contribution in https://github.com/laravel/mcp/pull/197

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.6.6...v0.6.7

## [v0.6.6](https://github.com/laravel/mcp/compare/v0.6.5...v0.6.6) - 2026-04-14

* fix: preserve unicode characters in JSON-RPC responses by [@indigoram89](https://github.com/indigoram89) in https://github.com/laravel/mcp/pull/191
* Add MCP UI App support with interactive HTML resources by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/182
* Revert "Add MCP UI App support with interactive HTML resources" by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/195
* Preserve existing OAuth discovery routes by [@Gujiassh](https://github.com/Gujiassh) in https://github.com/laravel/mcp/pull/192

## [v0.6.5](https://github.com/laravel/mcp/compare/v0.6.4...v0.6.5) - 2026-03-30

### What's Changed

* fix: support custom URI schemes in OAuth client registration by [@alexis-riot](https://github.com/alexis-riot) in https://github.com/laravel/mcp/pull/181
* fix: return tool errors for auth failures by [@Gujiassh](https://github.com/Gujiassh) in https://github.com/laravel/mcp/pull/186
* fix: authorization_servers and issuer should be the root URL, not the resource path by [@pktharindu](https://github.com/pktharindu) in https://github.com/laravel/mcp/pull/185

### New Contributors

* [@alexis-riot](https://github.com/alexis-riot) made their first contribution in https://github.com/laravel/mcp/pull/181
* [@pktharindu](https://github.com/pktharindu) made their first contribution in https://github.com/laravel/mcp/pull/185

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.6.4...v0.6.5

## [v0.6.4](https://github.com/laravel/mcp/compare/v0.6.3...v0.6.4) - 2026-03-19

* Remove redundant "When to Apply" section from skill body by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/175
* Validate OAuth registration client names by [@Gujiassh](https://github.com/Gujiassh) in https://github.com/laravel/mcp/pull/177
* Add nested OAuth resource metadata regression coverage by [@Gujiassh](https://github.com/Gujiassh) in https://github.com/laravel/mcp/pull/178

## [v0.6.3](https://github.com/laravel/mcp/compare/v0.6.2...v0.6.3) - 2026-03-12

* Add `assertStructuredContent($closure)` support by [@gdebrauwer](https://github.com/gdebrauwer) in https://github.com/laravel/mcp/pull/172

## [v0.6.2](https://github.com/laravel/mcp/compare/v0.6.1...v0.6.2) - 2026-03-10

* Makes imports consistent by [@nunomaduro](https://github.com/nunomaduro) in https://github.com/laravel/mcp/pull/171

## [v0.6.1](https://github.com/laravel/mcp/compare/v0.6.0...v0.6.1) - 2026-03-10

* Add missing [@throws](https://github.com/throws) annotation to toJsonRpcResponse method by [@mohammadRezaei1380](https://github.com/mohammadRezaei1380) in https://github.com/laravel/mcp/pull/166
* Update boost skill description and remove core guideline by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/170

## [v0.6.0](https://github.com/laravel/mcp/compare/v0.5.9...v0.6.0) - 2026-02-24

* Allow localhost redirect with dynamic ports by [@dylanbr](https://github.com/dylanbr) in https://github.com/laravel/mcp/pull/156
* Add Image and Audio content types with Storage integration by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/155
* Remove incorrect Response::structured docblock throw by [@nathanheffley](https://github.com/nathanheffley) in https://github.com/laravel/mcp/pull/160
* Add Boost Guidelines & Skills by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/153
* Add facade documenter workflow and sync Mcp facade docblocks by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/161
* Add Allow header to 405 responses for unsupported HTTP methods by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/162
* Fix CI failures in facade documenter and static analysis by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/163
* Add example of registering MCP Tool in a Server by [@mohammadRezaei1380](https://github.com/mohammadRezaei1380) in https://github.com/laravel/mcp/pull/164

## [v0.5.9](https://github.com/laravel/mcp/compare/v0.5.8...v0.5.9) - 2026-02-17

* Update stubs to use attribute syntax by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/157

## [v0.5.8](https://github.com/laravel/mcp/compare/v0.5.7...v0.5.8) - 2026-02-16

* Add attribute alternatives for primitive and server configuration by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/154

## [v0.5.7](https://github.com/laravel/mcp/compare/v0.5.6...v0.5.7) - 2026-02-13

* Add configurable JSON response formatting by [@LAlex14](https://github.com/LAlex14) in https://github.com/laravel/mcp/pull/150
* Change JSON response formatting to compact by default by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/151
* Add `SessionInitialized` event by [@jessarcher](https://github.com/jessarcher) in https://github.com/laravel/mcp/pull/152

## [v0.5.6](https://github.com/laravel/mcp/compare/v0.5.5...v0.5.6) - 2026-02-09

* Update command description formatting to match all other Laravel Commands by [@matthewjohns0n](https://github.com/matthewjohns0n) in https://github.com/laravel/mcp/pull/146
* Add host and port options to MCP Inspector command by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/147
* Fix streaming generator handling under Octane by [@csfh](https://github.com/csfh) in https://github.com/laravel/mcp/pull/148

## [v0.5.5](https://github.com/laravel/mcp/compare/v0.5.4...v0.5.5) - 2026-02-05

* Rename stub files with `mcp-` prefix and update references by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/145

## [v0.5.4](https://github.com/laravel/mcp/compare/v0.5.3...v0.5.4) - 2026-02-04

* Drop Php 8.1 Support by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/141
* Add `assertStructuredContent` method by [@gdebrauwer](https://github.com/gdebrauwer) in https://github.com/laravel/mcp/pull/140
* Supports Laravel 13 by [@crynobone](https://github.com/crynobone) in https://github.com/laravel/mcp/pull/144

## [v0.5.3](https://github.com/laravel/mcp/compare/v0.5.2...v0.5.3) - 2026-01-26

* Fix JSON-RPC notification param serialization by [@csfh](https://github.com/csfh) in https://github.com/laravel/mcp/pull/136

## [v0.5.2](https://github.com/laravel/mcp/compare/v0.5.1...v0.5.2) - 2025-12-19

* Implement MCP scope registration in service provider by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/131

## [v0.5.1](https://github.com/laravel/mcp/compare/v0.5.0...v0.5.1) - 2025-12-17

### What's Changed

* fix: correct header name to MCP-Session-Id by [@batosai](https://github.com/batosai) in https://github.com/laravel/mcp/pull/132

### New Contributors

* [@batosai](https://github.com/batosai) made their first contribution in https://github.com/laravel/mcp/pull/132

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.5.0...v0.5.1

## [v0.5.0](https://github.com/laravel/mcp/compare/v0.4.2...v0.5.0) - 2025-12-15

* Add Completion Support by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/127

## [v0.4.2](https://github.com/laravel/mcp/compare/v0.4.1...v0.4.2) - 2025-12-07

### What's Changed

* Bump Laravel version by [@florianraith](https://github.com/florianraith) in https://github.com/laravel/mcp/pull/128

### New Contributors

* [@florianraith](https://github.com/florianraith) made their first contribution in https://github.com/laravel/mcp/pull/128

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.4.1...v0.4.2

## [v0.4.1](https://github.com/laravel/mcp/compare/v0.4.0...v0.4.1) - 2025-12-04

### What's Changed

* Add `2025-11-25` to supported `protocolVersion` by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/125

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.4.0...v0.4.1

## [v0.4.0](https://github.com/laravel/mcp/compare/v0.3.4...v0.4.0) - 2025-12-01

### What's Changed

* Add Annotation Support on Resources by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/111
* Add structuredContent & outputSchema Support by [@macbookandrew](https://github.com/macbookandrew) in https://github.com/laravel/mcp/pull/83
* Standardise `Role` case names by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/116
* Test Improvements by [@crynobone](https://github.com/crynobone) in https://github.com/laravel/mcp/pull/115
* PHP 8.5 Compatibility by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/114
* Fix casing for keys in OAuthRegisterController response by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/117
* Update JsonSchema usage by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/120
* Add Support For Resource Templates by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/113
* Remove unused `resource-template` stub and update `JsonSchema` import by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/122

### New Contributors

* [@macbookandrew](https://github.com/macbookandrew) made their first contribution in https://github.com/laravel/mcp/pull/83
* [@crynobone](https://github.com/crynobone) made their first contribution in https://github.com/laravel/mcp/pull/115

### Breaking Change

#### 1. Case Name Updates (https://github.com/laravel/mcp/pull/116)

Applications referencing the previous case names will need manual updates.

**Required changes**

* `Role::ASSISTANT` should be updated to `Role::Assistant`
* `Role::USER` should be updated to `Role::User`

Make sure your codebase reflects these changes before upgrading to avoid build or runtime errors.

#### 2. JsonSchema Contract Change (https://github.com/laravel/mcp/pull/120)

Tool implementations that explicitly type hint `Illuminate\JsonSchema\JsonSchema` in their `schema()` or `outputSchema()` methods must update to use the contract interface `Illuminate\Contracts\JsonSchema\JsonSchema`.

##### Migration Guide

**Before**

```php
use Illuminate\JsonSchema\JsonSchema;

public function schema(JsonSchema $schema): array
{
    //
}








































```
**After**

```php
use Illuminate\Contracts\JsonSchema\JsonSchema;

public function schema(JsonSchema $schema): array
{
    //
}








































```
This affects only custom tool classes that override the schema methods. The update is minimal, requiring only the import change to the contract interface.

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.3.4...v0.4.0

## [v0.3.4](https://github.com/laravel/mcp/compare/v0.3.3...v0.3.4) - 2025-11-18

* Add _meta support  by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/106
* Remove non-spec fields from resource content responses by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/110

## [v0.3.3](https://github.com/laravel/mcp/compare/v0.3.2...v0.3.3) - 2025-11-11

* Add MCP service provider to testbench config by [@zacksmash](https://github.com/zacksmash) in https://github.com/laravel/mcp/pull/100
* Fix client_name rename in oauth registrar by [@mikebouwmans](https://github.com/mikebouwmans) in https://github.com/laravel/mcp/pull/104
* fix: allow multi-segment issuer paths by [@isaac-bowen](https://github.com/isaac-bowen) in https://github.com/laravel/mcp/pull/105

## [v0.3.2](https://github.com/laravel/mcp/compare/v0.3.1...v0.3.2) - 2025-10-29

### What's Changed

* Ensure the property field exists in tool input schemas by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/mcp/pull/97

### New Contributors

* [@pushpak1300](https://github.com/pushpak1300) made their first contribution in https://github.com/laravel/mcp/pull/97

**Full Changelog**: https://github.com/laravel/mcp/compare/v0.3.1...v0.3.2

## [v0.3.1](https://github.com/laravel/mcp/compare/v0.3.0...v0.3.1) - 2025-10-24

* refactor: move to first class callable by [@ashleyhindle](https://github.com/ashleyhindle) in https://github.com/laravel/mcp/pull/94
* Cast `client_id` to string in JSON response by [@mostafa-rz](https://github.com/mostafa-rz) in https://github.com/laravel/mcp/pull/93
* Feature: adds security to the OAuth registration endpoint by [@jsandfordhughescoop](https://github.com/jsandfordhughescoop) in https://github.com/laravel/mcp/pull/87

## [v0.3.0](https://github.com/laravel/mcp/compare/v0.2.1...v0.3.0) - 2025-10-07

* Add assertDontSee() to TestResponse and extend test coverage by [@mattwells-coex](https://github.com/mattwells-coex) in https://github.com/laravel/mcp/pull/74
* Fix tool annotation type error when using custom Attributes by [@Daanra](https://github.com/Daanra) in https://github.com/laravel/mcp/pull/75
* Add Macroable and Conditionable traits to some core classes by [@mattwells-coex](https://github.com/mattwells-coex) in https://github.com/laravel/mcp/pull/76

## [v0.2.1](https://github.com/laravel/mcp/compare/v0.2.0...v0.2.1) - 2025-09-24

* feat: default the MCP inspector to 'stdio' when inspecting a local server by [@ashleyhindle](https://github.com/ashleyhindle) in https://github.com/laravel/mcp/pull/52
* Fix error message formatting in InspectorCommand by [@aymanebouljam](https://github.com/aymanebouljam) in https://github.com/laravel/mcp/pull/53
* InspectorCommand error message improvement by [@szabi-bc](https://github.com/szabi-bc) in https://github.com/laravel/mcp/pull/55
* Uses nowdoc for LLMs by [@nunomaduro](https://github.com/nunomaduro) in https://github.com/laravel/mcp/pull/56
* Remove `.junie` Detritus by [@yitzwillroth](https://github.com/yitzwillroth) in https://github.com/laravel/mcp/pull/59
* Enhance documentation consistency and Tool class annotations by [@aymanebouljam](https://github.com/aymanebouljam) in https://github.com/laravel/mcp/pull/57
* add basic sessionid support by [@ashleyhindle](https://github.com/ashleyhindle) in https://github.com/laravel/mcp/pull/58
* Fixes `artisan optimize` command by [@nunomaduro](https://github.com/nunomaduro) in https://github.com/laravel/mcp/pull/66
* \[0.x\] Adds support for custom request classes by [@nunomaduro](https://github.com/nunomaduro) in https://github.com/laravel/mcp/pull/63

## [v0.2.0](https://github.com/laravel/mcp/compare/v0.1.0...v0.2.0) - 2025-09-18

- First official "beta" release of Laravel MCP package.

## v0.1.0 (202x-xx-xx)

Initial pre-release.
