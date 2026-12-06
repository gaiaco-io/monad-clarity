# Monad Clarity 1.13.0 Release Notes

**Status:** FROZEN — canonical specification for the 1.13.0 release, tagged 2026-11-30. §5.3
records the release checklist.

This document is the source of truth for WHAT ships in 1.13.0. It does not restate 1.0.0 through
1.12.2; those remain frozen for what they specified.

> **Scope note.** Link checkers, uptime monitors and `curl -I` send `HEAD`. Clarity had no way to
> answer one: a `HEAD` request matched the path, failed `Route::dispatch()`'s exact method check,
> and got `405 Method Not Allowed`, so every page looked broken to them. And that 405 named no
> methods, although RFC 9110 requires it to. 1.13.0 fixes both:
> - **Every GET route answers `HEAD`,** and every response to a `HEAD` goes out without a body.
> - **A 405 carries an `Allow` header.**
>
> GET requests are unchanged. One public method is added, `Response::withoutBody()`. No existing
> signature, table, command or dependency changes.

## 1. What ships in 1.13.0

### 1.1 `HEAD` on every GET route

```php
Route::get('/orders', [OrderController::class, 'index'])->middleware(Authentication::class);

// HEAD /orders → the same route, middleware and controller as GET /orders.
// Same status, same headers, no body.
```

A `HEAD` request is routed exactly as a GET to the same path would be: through the same route
table, in the same order, through the same middleware. So authentication, RBAC and rate limiting
apply as they do to the GET, and the status and headers are the GET's (RFC 9110 §9.3.2). The
body is then removed.

**Every** response to a `HEAD` goes out without a body, including a 404, a 405, and whatever
`Route::fallback()` returns.

### 1.2 `Response::withoutBody()`

```php
public function withoutBody(): Response
```

The same status and every header, with no content. A `stream()` callback is dropped unrun. It
is what `Route::dispatch()` returns for a `HEAD`, and is public so that application code
emitting a `Response` outside `dispatch()` can do the same.

### 1.3 `Allow` on every 405

```
PUT /orders   (with GET and POST routes on /orders)

HTTP/1.1 405 Method Not Allowed
Allow: GET, HEAD, POST
```

The methods of every route whose path matched, each once, in registration order, with `HEAD`
after `GET` (RFC 9110 §15.5.6). The body is still `Method Not Allowed`.

## 2. Decisions this release records

### 2.1 `HEAD` is answered by the GET route, not registered separately

There is no `Route::head()`. Before 1.13.0 no route could be registered for `HEAD`, so a `HEAD`
route could only ever have duplicated a GET route's work, and nothing existing can conflict with
the implicit match. Should an explicit `HEAD` registration ever be added, it must be checked
before the GET fallback; today there is nothing to check.

### 2.2 The method stays `HEAD`

`$request->method()` returns `'HEAD'` inside the GET route's middleware and controller. Rewriting
it to `GET` would make the request lie about itself, and a controller that wants to skip work
for a `HEAD` could not. The built-in middleware is already correct for it: `Csrf` does not
validate `HEAD`, and `Jsonify` does not parse a `HEAD` body.

### 2.3 Clarity removes the body itself

On the `php -S` server with PHP 8.6.0, PHP itself discarded the echoed body of a `HEAD` response
(§5.1). nginx, Apache and PHP-FPM were not tested here. Clarity removes the body in
`Route::dispatch()` whatever the server does, for three reasons:
- **A `stream()` callback is never run**, so a `HEAD` does not pay for a stream's work.
- **`toPsr7()` carries no body for a `HEAD`**, so a PSR-7 runtime that doesn't strip bodies
  itself sends none.
- **`content()` tells the truth** about what a `HEAD` sends.

### 2.4 A stream callback's own headers are not sent for `HEAD`

Headers that a `stream()` callback sets with `header()` are not sent for `HEAD`, because the
callback does not run. The alternative was to run it and discard its output. It was declined:
- **RFC 9110 §9.3.2 allows the omission.** A server SHOULD send the GET's headers, but MAY omit
  "header fields for which a value is determined only while generating the content", which is
  exactly what a header set inside the callback is.
- **An endless callback would never answer.** A server-sent-events or long-poll callback loops
  until the client leaves, so a `curl -I` would hang until it timed out.
- **A `HEAD` would do all of a GET's work.** Streaming a large export only to discard it is what
  skipping the callback avoids.
- **It would not work everywhere.** `header()` inside a callback means nothing on the `toPsr7()`
  path, which has never run stream callbacks.

Headers set with `withHeader()` on a `stream()` response are sent for both, and that is the
documented way for a stream to carry headers to a `HEAD`. Nothing regresses: before 1.13.0 a
`HEAD` got a 405.

### 2.5 No `Content-Length` is invented

`withoutBody()` keeps a `Content-Length` already set, as `download()` sets it, because it still
states what the GET would send. It adds none to a response that has none. RFC 9110 lets a `HEAD`
response omit it, and a server that compresses the GET would make an invented one false.

### 2.6 `Allow` lists only what is routed

`Allow` names the methods registered for the path, plus `HEAD` wherever `GET` is. It does not add
`OPTIONS`, because Clarity answers `OPTIONS` only where an application registers it (or `CORS`
answers a preflight on a route that exists).

## 3. Explicitly NOT in 1.13.0

- **`Route::head()`** (§2.1).
- **Automatic `OPTIONS` responses.** Answering `OPTIONS` for every path with its `Allow` set is
  a separate feature, with its own interaction with `CORS`.
- **`Mediator`'s error pages.** An uncaught exception during a `HEAD` is rendered by `Mediator`
  outside `Route::dispatch()`, so `withoutBody()` is not applied there.

## 4. Compatibility

Semver **minor**. GET requests behave exactly as before. Three kinds of change are visible.

- **A `HEAD` to a GET route now runs it.** It used to stop at a 405 without running anything.
  A GET handler with side effects, such as counting views or consuming a single-use link, now runs
  them for link checkers too. Crawlers already send GET, so such a handler was already unsafe.
- **A `HEAD` that reaches the fallback or a 404 now has no body** in `content()` and `toPsr7()`.
- **A 405 gains an `Allow` header.** Its status and body are unchanged.

Otherwise:

- **Signatures:** `Response::withoutBody()` is added. No existing signature changes.
  `Route::dispatch()`'s body moved into a private `respond()`, which `ReleasePolicy.md` exempts.
- **Untouched:** no new table, `mitosis` command, Composer dependency or file; no entry-point or
  `Console::run()` change. The skeleton's `public/index.php` needs no edit. `CrossRepoContracts.md`
  and `RepoMap.md` are untouched, so neither skeleton mirror drifts.

## 5. Verification

### 5.1 What the live run established

Run on 2026-11-30 with PHP 8.6.0's built-in server, `php -S`, serving a front controller that
called `Route::dispatch(Request::capture())->send()` against this release's code.

| Request | Result |
|---|---|
| `curl -I /hello` (a GET route) | 200, with the GET's `Content-Type` and custom header, and no body |
| `curl -i /hello` | 200 with the same headers and the body, unchanged |
| `curl -I /orders` (a POST-only path) | 405, `Allow: POST`, no body |
| `curl -i -X PUT /hello` | 405, `Allow: GET, HEAD`, body `Method Not Allowed` |
| `curl -I /stream` (a `stream()` route) | 200; the callback did not run. A following `GET` ran it. |

Separately, a bare PHP script echoing a body returned 0 body bytes to `curl -X HEAD` on the same
server: PHP discards a `HEAD` body there without Clarity's help (§2.3).

### 5.2 Tests

- **New tests, 14.** `RouteTest` gained 9:
  - `HEAD` returns the GET's status and headers with no body;
  - it runs the GET route's middleware;
  - the controller sees `'HEAD'`;
  - it reaches a GET route registered after another method's route on the same path;
  - a POST-only path still returns 405, with `Allow: POST`;
  - a 404 and the fallback lose their bodies;
  - `Allow` lists the methods in order, and each once.

  `ResponseTest` gained 5: `withoutBody()` keeps the status and headers, `send()` emits nothing, a
  stream callback never runs, a `download()`'s `Content-Length` survives, and the PSR-7 body is
  empty.
- **No existing test was modified.** The suite is 1486 tests.

### 5.3 The release checklist

`ReleasePolicy.md`'s Packagist publication checklist, complete. The release commit ticked what
was done before the tag, and item 7 once `monad-www` #22 merged. Items 4, 6, 8 and 9 were ticked
by this post-tag record, written on 2026-12-06, after 1.14.0 had shipped.

- [x] 1. `CHANGELOG.md` has its `[1.13.0]` section.
- [x] 2. `composer.json` reviewed. The PHP floor and dependencies are unchanged, and the branch
  alias is now `1.13.x-dev`.
- [x] 3. Full PHPUnit suite green: 1486 tests.
- [x] 4. `mitosis health` against a fresh `create-project` resolving 1.13.0 from Packagist. Run
  on 2026-12-06, when `^1.0` already resolved to 1.14.0, so Clarity was pinned with
  `composer update monad/clarity --with monad/clarity:1.13.0`, leaving the constraint at
  `^1.0`. `composer show` reported `v1.13.0` at `1aa7ee0`; the installed dist had
  `Response::withoutBody()` and no 1.14.0 `TextSize.php`. After `migrate` on MySQL 8.4.13, every
  check passed and the exit code was 0.
- [x] 5. `.gitattributes` `export-ignore` list current. No file was added outside `resources/`.
- [x] 6. Tag pushed, and Packagist confirmed. Annotated tag `v1.13.0` is on `1aa7ee0`, the merge
  of #44. Packagist lists `v1.13.0` at that commit, and the GitHub Release was published on
  2026-11-30. (It was Latest until 1.14.0.)
- [x] 7. Website documentation. `monad-www` #22 documents `HEAD` and `Allow` on the Routing page
  and `withoutBody()` on the Response page, and was merged before the tag.
- [x] 8. Skeleton mirrors. Neither `CrossRepoContracts.md` nor `RepoMap.md` changed. Both of
  this release's copies are byte-identical to the skeleton's at `9cc6318`, its `main` before any
  later sync, so no sync was needed.
- [x] 9. README Status line: this repository's was `1.13.0`. The skeleton's "resolves to" line
  was never bumped to `1.13.0`. It went from `1.12.2` straight to `1.14.0` in `monad-skeleton`
  #28, whose CHANGELOG entry covers both releases.
