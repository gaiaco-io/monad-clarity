# Mailpit as the default local inbox — design

Approved by Marshal on 2026-12-08 (approach A). Work lands in `monad/skeleton` and `monad-www`;
nothing in Clarity's `src/` changes. Kept here because Clarity's `resources/` is export-ignored,
while the skeleton has no `.gitattributes` and would copy this file into every new project.

## Intent

A developer building on the skeleton should be able to test their app's email delivery without
signing up for a hosted mail-testing service. [Mailpit](https://mailpit.axllent.org) is a single
local binary that accepts SMTP on port 1025 and shows every message at `http://localhost:8025`.

## Goals

- A new project's `.env` sends to Mailpit with no SMTP edits: `send()` lands in the Mailpit inbox
  once Mailpit is running and `MAIL_FROM_ADDRESS` is set.
- One short, obvious way to install and start Mailpit, in the skeleton README.

## Non-goals

- Automated mail assertions in tests (a Mailpit API client — approach C). Deferred; nothing here
  blocks it.
- A Docker Compose file (approach B). Rejected: it introduces Docker to a skeleton with none.
- Any change to Clarity's code. `Smtp` with `SmtpEncryption::None` already speaks to Mailpit
  (`ReleaseNotes_1.6.0.md` §2.11).

## Anti-goal

A development default that, copied onto a server, quietly sends mail unencrypted to a real relay.

## Approaches considered

| | Approach | Verdict |
|---|---|---|
| **A** | Skeleton defaults point at Mailpit, README explains it, `config/mail.php` guards `none` | **Chosen** — smallest change that meets the goal, no new dependency, nothing imposed |
| B | A + a `compose.yaml` running Mailpit | Rejected — Docker becomes a skeleton opinion, and invites more services |
| C | A + a Clarity Mailpit API client for PHPUnit assertions, Mailpit in Clarity CI | Deferred — a Clarity minor with new public API; the goal is met by viewing mail |

## Design

All in `monad/skeleton` except item 6.

1. **`.env_example`** — `SMTP_PORT=1025`, `SMTP_ENCRYPTION=none`, credentials blank, comment
   naming Mailpit. `SMTP_HOST=127.0.0.1` is unchanged.
2. **`config/mail.php` fallbacks** stay `587` / `starttls`. Only the template is a development
   file; with the variables absent the code still falls back to the secure setting.
3. **`config/mail.php` guard** — `SMTP_ENCRYPTION=none` is refused unless `SMTP_HOST` is local:
   - an IP address that is not globally routable (`FILTER_FLAG_GLOBAL_RANGE`, PHP 8.2+): loopback,
     RFC 1918 private ranges, link-local, IPv6 unique-local;
   - `localhost`, or any hostname with no dot (a Docker Compose service name such as `mailpit`);
   - a hostname under a suffix that can never be public: `.localhost`, `.internal` (covers
     `host.docker.internal`), `.local`.

   Host matching ignores case, a trailing dot, and IPv6 brackets. The refusal is an
   `InvalidArgumentException` naming the host and the fix, raised when the config is loaded.
4. **`MailConfigTest`** — the accept/refuse table above, plus a test pinning `.env_example` to
   Mailpit and to the guard.
5. **README** — a "Testing mail locally" section: install, start, open the inbox, set
   `MAIL_FROM_ADDRESS`, and change the SMTP settings before deploying. Stale lines updated.
6. **`monad-www` `services/mail.php`** — a short paragraph on testing locally with Mailpit beside
   the existing `SmtpEncryption::None` line.
7. **`CHANGELOG.md`** in each repo, under Unreleased.

## Calls made after approval (Claude's; confirm while reading)

- **"Private network" is taken literally.** The approved prose said "own machine or private
  network" while its list named only loopback and single-word hosts; the prose wins, so
  `172.18.0.3` (a Docker bridge) and `host.docker.internal` are accepted. Public IPs and dotted
  public names are refused.
- **`MAIL_FROM_ADDRESS` stays blank** in `.env_example`. `Mail\Address` rejects an empty address,
  so the README tells the developer to set it; a filled-in placeholder sender would ride along to
  production. The cost: one line to edit before the first send.
- **IPv6 `::1` is accepted by the guard but not promoted.** Clarity's `SocketTransport` builds
  `tcp://::1:1025` without brackets, which does not connect. That is a pre-existing Clarity defect
  outside this scope; the README uses `127.0.0.1`.

## Left to the builder

README prose within the facts above; the live Mailpit check before calling the work done.
