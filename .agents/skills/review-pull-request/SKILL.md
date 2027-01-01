---
name: review-pull-request
description: Straight read on this branch's PR — is the problem real, is the solution good.
disable-model-invocation: true
---

# Review this MCP PR

Work the steps in order. Each one ends where its bar says it ends.

## 1. Get the change

Find the current branch and its PR (`gh pr view`, `gh pr diff`). No PR yet → diff the branch against `main` and review that as if it were one.

Done when every changed file is accounted for — source, tests, docs, config — and you can state in one sentence what problem the author thinks they are solving.

## 2. Check it against the sources of truth

Fetch the pages the change actually touches:

- MCP protocol behaviour → https://modelcontextprotocol.io/specification/2026-07-28
- Package API, primitives, transports → https://laravel.com/framework/docs/mcp.md
- OAuth / auth flows → https://laravel.com/framework/docs/13.x/passport.md

A change that contradicts the spec is a finding on its own, however clean the code is. Quote the clause it breaks.

Done when every protocol-facing claim in the diff is either confirmed by a source or written up as a finding.

## 3. Judge the problem

Would a broad set of MCP server authors hit this, or is it niche or contrived? Rule on it plainly — a PR solving a problem nobody has is a rejection however good the code.

## 4. Judge the solution

Rule on each, with the evidence from the diff:

- **Approach** — is this the right layer for the fix? Does one guard in a shared path replace the guards this PR sprinkles across callers?
- **Weight** — over-engineered (an abstraction with one implementation, config for a value that never changes) or under-engineered (a symptom patched while sibling callers stay broken)?
- **Edges** — malformed params, missing keys, wrong types, empty arrays, notifications versus requests. Name the input that breaks it.
- **Tests** — does the suite fail if the logic is reverted? Point at the case that is missing.

For every improvement you name, write the concrete change: the code, or the exact edit. A finding without a fix is half a finding.

## 5. Judge the fit

New code should be unreadable as new. Open the closest existing sibling — the neighbouring method handler, primitive, transport, or test — and read the diff against it:

- **Naming** — do classes, methods, properties, and config keys read like the ones already there (`ListTools` / `CallTool`, `handle()`, `$description`, `mcp.*`)? A name that breaks the pattern is a finding even when it is the better name in isolation.
- **API shape** — does the public surface match the package's own idiom: static factories (`Response::text()`), chainable `with*()` methods, `schema(JsonSchema $schema)`, contracts in `Contracts/`, attributes in `Annotations/`?
- **Laravel idiom** — validation through `$request->validate()`, container resolution over `new`, `Str`/`Arr`/collections over hand-rolled loops, exceptions the framework already renders.
- **Package wiring** — anything user-facing registered in `McpServiceProvider`, publishable stubs and config updated, commands following the `mcp:from-*` naming.
- **Tests** — Pest, in the directory its siblings live in, using the package's own `MyServer::tool(...)->assert*()` helpers rather than a bespoke harness.
- **Docs** — `CLAUDE.md` and the README kept true to the new surface.

Point at the sibling file when you call a mismatch, so the author can see the pattern being broken.

## 6. Show it in use

Write the realistic snippet an author would put in their server — the tool, resource, or config the PR enables. Skip this only when the change has no user-facing surface, and say that it does not.

## Reporting

Open with the verdict in one sentence: ship, ship after changes, or reject, and why. Then the findings, worst first, each one location + what breaks + the fix.

Commit to a call on every point. Where the evidence genuinely runs out, name what you would need to see to decide.
