# Monad Clarity 1.18.0 Release Notes

**Status:** FROZEN — canonical specification for the 1.18.0 release, prepared 2026-12-10. §5.2
records the release checklist.

This document is the source of truth for WHAT ships in 1.18.0. It does not restate 1.0.0 through
1.17.0; those remain frozen for what they specified.

> **Scope note.** Skeleton 1.3.0 found that projects created from earlier skeletons signed CSRF
> tokens with an empty HMAC key, and added `App\Services\AppSecret` to refuse a blank
> `APP_SECRET`. That fix lived in a skeleton file, so it reached no project created before it.
> 1.17.0 wrote down the rule this breaks: anything an existing application must receive ships in
> Clarity. 1.18.0 applies that rule to the empty key.

## 1. What ships in 1.18.0

### 1.1 `Utils\HMAC` refuses an empty key

- **`HMAC::sign()` throws `InvalidArgumentException`** when `$key` is `''`.
- **`HMAC::verify()` returns `false`** when `$key` is `''`, even for a signature made with the
  empty key. An unsupported algorithm still throws, as before, and is checked first.

Nothing else in `src/` computes an HMAC, so every caller inherits this:

| Caller | Issuing under `''` | Checking under `''` |
|---|---|---|
| `Middlewares\Csrf` (session-less token) | `tokenFor()` throws | the request gets 403 |
| `Middlewares\Authentication` (email-verification and password-reset tokens) | `issue…Token()` throws | `verify…Token()` returns `null` |
| `Utils\SignedURL` | `sign()` throws | `verify()` returns `false` |
| `CheckoutAdapters\Speaks{Paddle,Stripe}` | — | unchanged: an empty webhook secret was already refused with a `CheckoutException` before reaching `HMAC` |

### 1.2 What it closes

Anyone can compute an HMAC under the empty key. Measured on 1.17.0 with `hmacSecret: ''`, each
token forged with `hash_hmac('sha256', …, '')`:

- **A session-less CSRF token was accepted (200).** The forgery needs nothing.
- **A password-reset token resolved to the user id written into it.** The forgery needs the target's
  user id, which is not secret, though a UUID is hard to guess.

On 1.18.0 the same tokens get 403 and `null`.

## 2. Decisions this release records

### 2.1 The check lives in `HMAC`, not in the middlewares' constructors

A constructor check in `Csrf`, `Authentication` and every `SignedURL` caller would fail an
application at boot whether or not it ever signs. In `HMAC` the check fires only where a signature
is made or checked, covers `SignedURL` and any application code that calls `HMAC` directly, and is
one method rather than three. The refused key is exactly `''`, the value skeleton 1.3.0's
`AppSecret` refuses. No minimum length is imposed: a short secret is weak, but it is not one that
anyone can compute without knowing it, and a length rule would be a new policy rather than a fix.

### 2.2 `sign()` throws; `verify()` fails closed

`sign()` has no safe value to return, so it throws, and an application issuing tokens under a blank
secret fails loudly where it issues them.

Throwing from `verify()` too was built first and rejected. Skeleton 1.3.0's `AppSecretTest` asserts
that `new BaseCsrf(hmacSecret: '')` answers a token with **403**. A throwing `verify()` turned that
into a 500, so the test would have errored in a fresh `create-project` and in every project created
from skeleton 1.3.0 on. Returning `false` closes the hole as completely, since a forged token is
rejected either way, and it gives the answer every caller already handles for a bad signature.

### 2.3 A minor, under the security exception

`ReleasePolicy.md` lets a security fix break compatibility immediately, under a `Security`
CHANGELOG entry with the trade-off explained. That exception is what lets this ship in 1.x at all:
an application that signs under a blank secret worked on 1.17.0 and fails on 1.18.0.

It is a minor rather than a patch because it changes what existing code does on a
`composer update`, which a patch must not. Skeleton 1.3.0 shipped the same behaviour change as a
minor. Nothing is added to the public API.

### 2.4 Nothing is deprecated first

`ReleaseNotes_1.17.0.md` §2.2 announced its SMTP refusal two releases ahead instead of using the
security exception, because that guards a misconfiguration and the case was rare where it would
land. This is the other side of that line. A blank secret is not a configuration that works less
safely; it is a forgeable token, and every release that keeps accepting it keeps the forgery open.

### 2.5 The Checkout contract suite's helpers change, not its assertions

`PaddleContractTestCase` and `StripeContractTestCase` forged their empty-key callback with
`HMAC::sign($payload, '')`, which now refuses. They forge with `hash_hmac()` instead.
`ReleaseNotes_1.15.0.md` §2.7 forbids editing the shared suite to fit one adapter. This edit fits
none: it changes how the test builds its input, and the assertion that both adapters throw
`CheckoutException` for that callback is untouched.

## 3. Explicitly NOT in 1.18.0

- **A minimum secret length** (§2.1).
- **Any change to the Checkout adapters.** They already refused an empty webhook secret.
- **A skeleton change.** The skeleton's `AppSecret` still refuses a blank `APP_SECRET` at the first
  middleware construction, with a message that names the variable. It is the friendlier failure
  for projects that have it, and nothing in it conflicts with this release.

## 4. Compatibility

An application whose secrets are set upgrades with no edit. No signature, table or command changes.

Two things break on purpose:

- **An application that signs under a blank secret** fails where it signs. The skeleton's
  `public/index.php` calls `Csrf::tokenFor()` on every request, so such an application fails every
  web request until the secret is set. It fails at the first signature, not at boot, so an
  application that never signs is unaffected. Projects created before skeleton 1.3.0 can be in this
  state although `.env` sets `APP_SECRET`, because they read it with `getenv()`, which sees nothing
  set only in `.env`; skeleton 1.3.0's CHANGELOG describes the fix to copy.
- **A test that forges with `HMAC::sign($data, '')`** errors. It forges with `hash_hmac()` instead.

## 5. Verification

### 5.1 Tests

Nine tests were added: three in `HMACTest`, and two each in `CsrfTest`, `AuthenticationTest` and
`SignedURLTest`. Each middleware and `SignedURL` gets one test that a forged token is rejected and
one that nothing is issued under `''`. Against 1.17.0, the forged-token cases failed with the token
accepted. The suite is 1596 tests and 3605 assertions, green on PHP 8.2 to 8.5 in CI.

Three downstream suites were run on 1.17.0 with this `HMAC.php` swapped into `vendor/`. The
skeleton's stayed at 142 tests and 254 assertions, and a second application's was unchanged. A
third gained one error, in a test that forged its empty-key signature with `HMAC::sign()`; the code
under test already refused an empty secret before reaching `HMAC`.

### 5.2 The release checklist

`ReleasePolicy.md`'s Packagist publication checklist, complete. The release commit ticked what was
done in this repository before the tag. Items 4 and 6 to 10 were ticked by a post-tag record.

- [x] 1. `CHANGELOG.md` has its `[1.18.0]` section.
- [x] 2. `composer.json` reviewed. The PHP floor and dependencies are unchanged, the branch alias
  is now `1.18.x-dev`, and `composer validate --strict --no-check-lock` passes;
  `composer.lock` is gitignored here.
- [x] 3. Full PHPUnit suite green: 1596 tests.
- [x] 4. `mitosis health` against a fresh `create-project` resolving 1.18.0 from Packagist.
  `composer show` reported `v1.18.0` at `50df710`, with `resources/` and `CLAUDE.md` absent from
  the installed dist. On SQLite, `setup` created both tables, and after `migrate` every check
  passed and the exit code was 0. Served locally with the generated `APP_SECRET`, `GET /`
  answered 200 with a CSRF token in the page, so the path every request takes signs as before.
  MySQL was not used.
- [x] 5. `.gitattributes` `export-ignore` list current. No file was added outside `resources/`.
- [x] 6. Tag pushed, and Packagist confirmed. Annotated tag `v1.18.0` is on `50df710`, the merge
  of #70. Packagist lists `v1.18.0` at that commit, and the GitHub Release is Latest. Its
  `release` webhook reached `monad.gaiaco.io`, whose changelog lists 1.18.0.
- [x] 7. Website documentation. The HMAC page gained an "An empty key" section, with both example
  lines run against the installed 1.18.0 first, and the site moved to 1.18.0 (`monad-www` #63).
  The CSRF, Getting Started, Testing, Deployment and SignedURL pages were read and stay
  accurate. The site's own `GithubWebhookTest` forged with `HMAC::sign($body, '')` and now uses
  `hash_hmac()`, as §4 says such a test must.
- [x] 8. Skeleton mirrors. `CrossRepoContracts.md` and `RepoMap.md` are byte-identical between
  `v1.18.0` and the skeleton, so neither changed.
- [x] 9. README Status line: this repository's is `1.18.0`, and the skeleton's "resolves to" line
  says `1.18.0` (`monad-skeleton` #43, tagged `v1.4.2`, listed on Packagist at `17a84c3`).
- [x] 10. Skeleton 1.4.2's CHANGELOG entry ends with "Upgrading an existing app". It marks
  `AppSecret.php`'s corrected docblock optional, and recommends that a project created before
  skeleton 1.3.0 copy that release's `APP_SECRET` fix before updating, naming the four files and
  the `git diff` that shows them.
