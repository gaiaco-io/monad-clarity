# Mailpit Local Inbox Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A new `monad/skeleton` project sends mail to a local Mailpit inbox out of the box, and refuses unencrypted SMTP to anything that isn't local.

**Architecture:** Defaults and docs only. `.env_example` points SMTP at Mailpit (`127.0.0.1:1025`, `none`). `config/mail.php` gains a guard that refuses `SMTP_ENCRYPTION=none` for a non-local host. The skeleton README and the `monad-www` mail page explain it. Clarity's `src/` is untouched.

**Tech Stack:** PHP ≥ 8.2, PHPUnit 11, `vlucas/phpdotenv` (already a skeleton dependency), Mailpit v1.34 for the live check.

**Spec:** `/Users/marshalyung/development/monad/Clarity/resources/docs/superpowers/specs/2026-12-08-mailpit-local-inbox-design.md` (`monad/clarity`, branch `worktree-mailpit-plan` until merged)

**Premise verified 2026-12-08, before any task.** The unmodified skeleton `config/mail.php`
(`SMTP_ENCRYPTION=none`) delivered a real text+HTML message through Clarity's `Smtp` to Mailpit
v1.34.1. `/api/v1/messages` returned `"total":1` with `messages[0].Subject` `"Mailpit check"`.
With nothing listening, `send()` raised at once:
`Monad\Clarity\Services\Mail\MailException: Could not connect to 127.0.0.1:2599: Connection refused`.
No Clarity change is needed.

## Global Constraints

- Run each repo's tasks from a session started in that repo. A session isolated in one repo's worktree refuses git commands aimed at another. Tasks 1–3 run in skeleton, Task 4 in www.
- Repos: `/Users/marshalyung/development/monad/skeleton` (`gaiaco-io/monad-skeleton`) and `/Users/marshalyung/development/monad/www` (`gaiaco-io/monad-www`). Nothing changes in Clarity's `src/`.
- Branch `mailpit-local-inbox` in each repo, in a worktree under `<repo>/.claude/worktrees/mailpit-local-inbox` (`.claude/` is gitignored in skeleton). Run `composer install` inside each worktree: a shared `vendor/` would autoload the main checkout.
- Never push to `main`; one PR per repo. Merge skeleton first: the www paragraph says new projects default to Mailpit.
- PHP floor `>=8.2`; `FILTER_FLAG_GLOBAL_RANGE` is 8.2+ and is allowed.
- Mailpit defaults: SMTP `1025`, web UI `8025`, no TLS, no auth.
- `config/mail.php` fallbacks stay `SMTP_PORT=587` and `SMTP_ENCRYPTION=starttls`. Only `.env_example` changes its values.
- `MAIL_FROM_ADDRESS` stays blank in `.env_example`.
- Existing applications are unaffected (they own their copy of `config/mail.php`). Each CHANGELOG entry says so.
- Error messages and docs are product surface: plain, specific, and naming the fix.

## Review Focus

1. **A development `.env` copied to a server, with `SMTP_HOST` changed to a real relay and `none` left in place**, fails when the config loads, with a message naming the host and the fix. Owned by Task 1's refuse table.
2. **An app in Docker reaching Mailpit** by service name (`mailpit`), `host.docker.internal` or a bridge IP (`172.18.0.3`) is accepted. Owned by Task 1's accept table.
3. **A host typed loosely** (`LOCALHOST`, `localhost.`, `[::1]`, `smtp.gmail.com.`) is classified as written, not by its spelling. Owned by Task 1's tables.
4. **Mailpit not running**: `send()` raises Clarity's mailer-scoped `MailException` naming `127.0.0.1:<port>` quickly, rather than hanging. The README tells the reader to start Mailpit first. Owned by Task 3, step 5.
5. **`MAIL_FROM_ADDRESS` left blank**: the README example fails in `Mail\Address` before reaching Mailpit, so the README's Mailpit steps tell the reader to set it. Owned by Task 2, step 4.

---

### Task 1: Guard unencrypted SMTP to non-local hosts (skeleton)

**Files:**
- Modify: `config/mail.php` (the `'smtp'` arm, currently lines 88–100)
- Test: `resources/tests/Config/MailConfigTest.php`

**Interfaces:**
- Produces: a `static function (string $host): bool` closure `$isLocalRelay` inside the `config/mail.php` IIFE. Captured by `$build` with `use`, and called only when the encryption resolves to `SmtpEncryption::None`. Throws `InvalidArgumentException`, the file's existing exception type.

- [ ] **Step 1: Add `'SMTP_PORT'` to `MailConfigTest::KEYS`, then write the failing tests**

```php
/** @return iterable<string, array{string}> */
public static function localHosts(): iterable
{
    foreach (['127.0.0.1', '127.0.0.53', 'LOCALHOST', 'localhost.', '[::1]', 'mailpit',
              'host.docker.internal', 'app.localhost', 'printer.local',
              '172.18.0.3', '192.168.1.10', 'fd00::5'] as $host) {
        yield $host => [$host];
    }
}

/** @return iterable<string, array{string}> */
public static function publicHosts(): iterable
{
    foreach (['smtp.example.com', 'smtp.gmail.com.', 'mailpit.example.com',
              '8.8.8.8', '2606:4700:4700::1111'] as $host) {
        yield $host => [$host];
    }
}

#[DataProvider('localHosts')]
public function testUnencryptedSmtpIsAcceptedForALocalRelay(string $host): void
{
    $_ENV['MAIL_MAILERS'] = 'smtp';
    $_ENV['SMTP_HOST'] = $host;
    $_ENV['SMTP_ENCRYPTION'] = 'none';

    self::assertInstanceOf(Smtp::class, self::load());
}

#[DataProvider('publicHosts')]
public function testUnencryptedSmtpIsRefusedForAnythingElse(string $host): void
{
    $_ENV['MAIL_MAILERS'] = 'smtp';
    $_ENV['SMTP_HOST'] = $host;
    $_ENV['SMTP_ENCRYPTION'] = 'none';

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage(sprintf('SMTP_HOST is "%s"', $host));

    self::load();
}

public function testEncryptedSmtpToAPublicHostIsUntouchedByTheGuard(): void
{
    $_ENV['MAIL_MAILERS'] = 'smtp';
    $_ENV['SMTP_HOST'] = 'smtp.example.com';
    $_ENV['SMTP_ENCRYPTION'] = 'starttls';

    self::assertInstanceOf(Smtp::class, self::load());
}
```

Import `PHPUnit\Framework\Attributes\DataProvider`. Leave the existing `testSmtpEncryptionIsNamedRatherThanInferred` unchanged: it uses the default host `127.0.0.1` and must still pass.

- [ ] **Step 2: Run the tests and confirm that only the refuse cases fail**

Run: `vendor/bin/phpunit --filter MailConfigTest`
Expected: the 5 `testUnencryptedSmtpIsRefusedForAnythingElse` cases FAIL with "Failed asserting that exception of type InvalidArgumentException is thrown". Everything else passes.

- [ ] **Step 3: Implement the guard in `config/mail.php`**

Resolve the encryption into a variable before `new Smtp(...)`. If it is `SmtpEncryption::None` and `!$isLocalRelay($host)`, throw. The classification is the algorithm the spec fixes:

```php
$isLocalRelay = static function (string $host): bool {
    $host = rtrim(strtolower(trim($host, '[] ')), '.');

    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
        // Loopback, RFC 1918, link-local and IPv6 unique-local are all non-global.
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false;
    }

    // A dotless name (`localhost`, a Compose service) or a suffix that can never be public.
    return !str_contains($host, '.') || preg_match('/\.(localhost|internal|local)$/', $host) === 1;
};
```

Use this exact message, built with `sprintf` and the raw `SMTP_HOST` value:

```
SMTP_ENCRYPTION is "none", which sends mail unencrypted, so it is only accepted for a relay on
this machine or a private network, such as Mailpit on 127.0.0.1. SMTP_HOST is "%s". For a real
mail server, set SMTP_ENCRYPTION to starttls (port 587) or implicit (port 465).
```

(Join the three lines into one string. The line breaks above are only for reading.)

Put a two-line comment above the check saying why: a development `.env` copied to a server must fail loudly rather than send in the clear.

- [ ] **Step 4: Run the tests and confirm they pass**

Run: `vendor/bin/phpunit --filter MailConfigTest`
Expected: all pass.

Run: `vendor/bin/phpunit && composer lint`
Expected: full suite green, lint clean.

- [ ] **Step 5: Commit**

```bash
git add config/mail.php resources/tests/Config/MailConfigTest.php
git commit -m "Refuse unencrypted SMTP to a host that is not local"
```

---

### Task 2: Point the template at Mailpit and document it (skeleton)

**Files:**
- Modify: `.env_example:81-87`
- Modify: `README.md:25`, `README.md:152-200` (the "Sending mail" section)
- Modify: `config/mail.php:33-35` (docblock)
- Modify: `CHANGELOG.md` (`## [Unreleased]`)
- Test: `resources/tests/Config/MailConfigTest.php`

**Interfaces:**
- Consumes: Task 1's guard. The template must pass it.

- [ ] **Step 1: Write the failing test**

```php
public function testTheEnvTemplatePointsAtMailpitAndPassesTheGuard(): void
{
    $template = Dotenv::parse((string) file_get_contents(__DIR__ . '/../../../.env_example'));

    self::assertSame('127.0.0.1', $template['SMTP_HOST']);
    self::assertSame('1025', $template['SMTP_PORT']);
    self::assertSame('none', $template['SMTP_ENCRYPTION']);
    self::assertSame('', $template['SMTP_USERNAME']);

    foreach (['MAIL_MAILERS', 'SMTP_HOST', 'SMTP_PORT', 'SMTP_ENCRYPTION'] as $key) {
        $_ENV[$key] = $template[$key];
    }

    self::assertInstanceOf(Smtp::class, self::load());
}
```

Import `Dotenv\Dotenv`.

- [ ] **Step 2: Run it and confirm it fails**

Run: `vendor/bin/phpunit --filter testTheEnvTemplatePointsAtMailpitAndPassesTheGuard`
Expected: FAIL. `'1025'` does not match `'587'`.

- [ ] **Step 3: Update `.env_example` lines 81–87**

Set `SMTP_PORT=1025` and `SMTP_ENCRYPTION=none`. Leave `SMTP_HOST=127.0.0.1` and blank credentials. Replace the two-line comment with this one:

```
# SMTP. These defaults deliver to Mailpit (https://mailpit.axllent.org), a local inbox for
# development: start it, send mail, and read it at http://localhost:8025. See README.md.
# Encryption is starttls (587), implicit (465) or none. config/mail.php accepts none only for
# a host on this machine or a private network, so set starttls or implicit for a real server.
```

Run: `vendor/bin/phpunit --filter MailConfigTest`
Expected: all pass.

- [ ] **Step 4: Add "Testing mail locally" to the README**

Add it as a `###` subsection at the end of "Sending mail", just before `## Taking payments`. It must contain, in this order:
- one sentence on what it gives you: every message the app sends, caught locally, with nothing to sign up for;
- the start commands:
  ```bash
  brew install mailpit && brew services start mailpit                       # macOS
  docker run -d --name mailpit -p 1025:1025 -p 8025:8025 axllent/mailpit     # anywhere with Docker
  ```
  plus a link to https://mailpit.axllent.org/docs/install/ for other platforms;
- **set `MAIL_FROM_ADDRESS` in `.env`** (any address will do; Mailpit accepts anything), because a blank sender is refused before anything is sent;
- open http://localhost:8025;
- if Mailpit isn't running, `send()` fails with `Could not connect to 127.0.0.1:1025: Connection refused` (verified wording);
- **before deploying**: name a real provider in `MAIL_MAILERS`, or set `SMTP_HOST` and `SMTP_ENCRYPTION=starttls`. `config/mail.php` refuses `none` for a non-local host.

Also update README line 25's comment to: `# then edit .env: DB_*, MAIL_FROM_ADDRESS, and CHECKOUT_GATEWAY if you need it`. Mail works locally without touching `MAIL_MAILERS`.

Update README line 196–197 and `config/mail.php` lines 33–35, which say SMTP "wants outbound 587 or 465". Make them say it wants outbound 587 or 465 **to a real relay**, so the claim stays true now that the default is a local relay on 1025.

- [ ] **Step 5: Add the CHANGELOG entries under `## [Unreleased]`**

- `### Changed`: new projects send mail to Mailpit (`SMTP_PORT=1025`, `SMTP_ENCRYPTION=none`), so mail can be tested locally with nothing to sign up for. Existing applications are unaffected, because they own their `.env` and `config/mail.php`.
- `### Security`: `config/mail.php` refuses `SMTP_ENCRYPTION=none` unless `SMTP_HOST` is local. Say what counts as local: loopback or private IPs, dotless names, `.localhost`/`.internal`/`.local`. Say why: a development `.env` copied to a server would otherwise send in the clear.

- [ ] **Step 6: Run the full suite and commit**

Run: `vendor/bin/phpunit && composer lint`
Expected: green and clean.

```bash
git add .env_example README.md config/mail.php CHANGELOG.md resources/tests/Config/MailConfigTest.php
git commit -m "Default new projects to a local Mailpit inbox"
```

---

### Task 3: Live check against a real Mailpit, then open the skeleton PR

No product code. This task is evidence. If any step fails, fix it in the task that owns the behaviour and re-run this one.

**Files:**
- Create (scratch, never committed): `$CLAUDE_JOB_DIR/tmp/mailpit-send.php` (or any directory outside both repos)

- [ ] **Step 1: Start Mailpit on spare ports**

This avoids colliding with a Mailpit the user already runs on 1025/8025:

Run (in the background): `mailpit --smtp 127.0.0.1:2525 --listen 127.0.0.1:8925`
Expected: `curl -s http://127.0.0.1:8925/api/v1/messages` returns JSON with `"total":0`.

- [ ] **Step 2: Write the scratch sender**

The script takes the worktree path as `$argv[1]`. It should:
- require `vendor/autoload.php`;
- load every key from `Dotenv::parse(.env_example)` into `$_ENV`;
- override only `SMTP_PORT=2525`;
- `require config/mail.php`;
- send `new Message(from: new Address('dev@example.test'), to: [new Address('you@example.test')], subject: 'Mailpit check', text: 'Sent through config/mail.php')`.

- [ ] **Step 3: Send through the template**

Run: `php <scratch>/mailpit-send.php <skeleton worktree>`
Expected: exits 0.

Run: `curl -s http://127.0.0.1:8925/api/v1/messages`
Expected: `"total":1`, and `messages[0].Subject` is `"Mailpit check"`.

- [ ] **Step 4: Prove the guard live**

Run the sender again with `SMTP_HOST=smtp.example.com` added to the overrides.
Expected: `InvalidArgumentException` whose message contains `SMTP_HOST is "smtp.example.com"`. Mailpit's total stays `1`.

- [ ] **Step 5: Prove the "Mailpit not running" message**

Stop Mailpit. Send again with the step 2 overrides.
Expected: an immediate `MailException: Could not connect to 127.0.0.1:2525: Connection refused`. That wording was verified on 2026-12-08; if it differs, correct the README in Task 2 step 4.

- [ ] **Step 6: Push and open the PR**

```bash
git push -u origin mailpit-local-inbox
gh pr create --repo gaiaco-io/monad-skeleton --base main --title "Default new projects to a local Mailpit inbox" --body "<summary, the live-check results from steps 3–5, and the spec path in monad/clarity>"
```

---

### Task 4: Mailpit paragraph on the website's mail page (monad-www)

**Files:**
- Modify: `resources/docs/content/services/mail.php` (after the `SmtpEncryption` code block, currently ending line 325)
- Modify: `CHANGELOG.md` (`## [Unreleased]`)

- [ ] **Step 1: Add the paragraph**

After the `</code></pre>` that closes the `SmtpEncryption` block, add a `<p>`. Then add a `<pre><code class="language-php">` block, matching the page's existing markup, that shows:

```php
new Smtp(host: '127.0.0.1', port: 1025, encryption: SmtpEncryption::None);
```

The `<p>` says:
- for development, run Mailpit, a local inbox that catches everything sent to it, then read the messages at `http://localhost:8025`;
- new projects from `monad/skeleton` deliver there by default;
- `None` is for this and nothing else.

Link `https://mailpit.axllent.org`.

- [ ] **Step 2: Add the CHANGELOG entry**

Under `## [Unreleased]` → `### Changed` (create the heading if it is missing): the Mail page now explains testing locally with Mailpit.

- [ ] **Step 3: Verify the page still renders**

Run: `php -l resources/docs/content/services/mail.php && vendor/bin/phpunit`
Expected: no syntax errors. The suite is green, including `Routes/WebRoutesTest.php`, which renders the docs pages.

- [ ] **Step 4: Commit, push and open the PR**

```bash
git add resources/docs/content/services/mail.php CHANGELOG.md
git commit -m "Explain testing mail locally with Mailpit"
git push -u origin mailpit-local-inbox
gh pr create --repo gaiaco-io/monad-www --base main --title "Explain testing mail locally with Mailpit" --body "<summary; merge after the monad-skeleton PR>"
```
