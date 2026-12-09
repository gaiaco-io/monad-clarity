# Monad Clarity 1.17.0 Release Notes

**Status:** FROZEN — canonical specification for the 1.17.0 release, prepared 2026-12-10. §5.2
records the release checklist.

This document is the source of truth for WHAT ships in 1.17.0. It does not restate 1.0.0 through
1.16.3; those remain frozen for what they specified.

> **Scope note.** Skeleton 1.4.0 made unencrypted SMTP refuse a host that is not local. It did so
> in the skeleton's `config/mail.php`, and the skeleton is copied once at `create-project` and
> never updated, so the refusal reached no application created before it. Asked how a skeleton
> release reaches an existing application, the honest answer was "by hand, if you notice".
>
> 1.17.0 changes nothing in `src/`. It announces that Clarity 2.0.0 enforces that refusal in
> `MailAdapters\Smtp` itself, and it writes down the rule that stops a repeat: anything an
> existing application must receive ships in Clarity.

## 1. What ships in 1.17.0

### 1.1 A deprecation: unencrypted SMTP to a host that is not local

From 2.0.0, `new Smtp(...)` with `encryption: SmtpEncryption::None` throws
`InvalidArgumentException` unless `$host` is local. "Local" is defined exactly as skeleton 1.4.0's
`config/mail.php` defines it, judged on the host as written and never resolved:

- an IPv4 address outside the global range: loopback, private or link-local;
- an IPv6 address that is loopback, unique-local (`fc00::/7`) or link-local (`fe80::/10`), with
  an IPv4-mapped address judged as its IPv4 address;
- a dotless name starting with a letter, such as a Docker service called `mailpit`;
- a name under `.localhost`, `.internal`, `.local` or `.home.arpa`.

Nothing changes in 1.x. The announcement is the CHANGELOG's `Deprecated` entry and a note under
the `Smtp` signature in `API_Contracts.md`.

### 1.2 The rule, written down

- **`Architecture.md` §1:** what an existing application must receive lives in Clarity, and a
  skeleton file only passes values in.
- **`ReleasePolicy.md`:** a "Skeleton releases" section, and publication checklist item 10. Every
  skeleton CHANGELOG entry ends with "Upgrading an existing app", listing each file it changed as
  recommended or optional, with the `git diff` that shows it.
- **`CLAUDE.md`:** the rule as a hard rule.

The skeleton side (`monad-skeleton` #40) adds a README section on upgrading an existing app, and
gives the 1.4.0 entry its upgrade notes after the tag.

## 2. Decisions this release records

### 2.1 Existing applications are served by Clarity, not by a skeleton updater

Two ways fit a copy-once template. One keeps everything an existing application needs out of the
template, so a library update delivers it. The other ships a command that merges template changes
into the application's edited copy, as Symfony Flex's `recipes:update` and Rails' `app:update` do.

1.17.0 takes the first. An updater needs to know which skeleton release an application came from,
and no application records it: neither the skeleton's `composer.json` nor its
`post-create-project-cmd` writes it down. It would also add an outbound network dependency and a
command to maintain, which "light scaffolding" admits only once skeleton drift is a recurring
cost. It is not yet.

### 2.2 Announce now, refuse at 2.0.0

Three choices were weighed:

- **Refuse now**, under `ReleasePolicy.md`'s exception for security fixes.
- **Announce now, refuse at 2.0.0.**
- **Leave the check in the skeleton.**

Refusing now would break, on a `composer update`, any application that sends unencrypted SMTP to a
host that is not local. The exception exists for a vulnerability that cannot wait, and this is a
guard against a misconfiguration. The misconfiguration is also rare where the refusal would land:
skeleton releases before 1.4.0 defaulted to `587` and `starttls`, so applications created from
them never had `none` in their template. The case the guard exists for, a development `.env` with
`none` copied to a server, arises mostly in projects created from 1.4.0 on, and those already
carry the skeleton's check.

Leaving the check in the skeleton would contradict §2.1's rule on the release that writes it
down. So the refusal moves into Clarity at the next major, and 1.17.0 announces it.

### 2.3 No warning at runtime

`ReleasePolicy.md` asks for a triggered warning "where feasible". It is not feasible here.
`Mediator::handleError()` turns every error that `error_reporting()` allows into an
`ErrorException`, and `E_USER_DEPRECATED` is a bit of its own, so even a production `php.ini` that
masks `E_DEPRECATED` does not mask it. The skeleton never sets `error_reporting()`, so it is
whatever `php.ini` says. Run under the skeleton's `config/bootstrap.php` on a development
machine, where it was `E_ALL`, `trigger_error('…', E_USER_DEPRECATED)` threw. A warning would fail the request just as the refusal will, which is a breaking change in a
minor.

The quieter channel would be a log line, and `Smtp` has no logger. Adding a constructor argument
to carry one notice would be new public API for a message that disappears at 2.0.0. The
announcement is therefore written, not raised.

### 2.4 "Local" keeps the skeleton's definition

Two definitions of local, one in the skeleton and one in Clarity, would let a host pass one check
and fail the other. 2.0.0 adopts skeleton 1.4.0's definition unchanged, including its stated
limit: a dotless name that a DNS search domain completes to a public host is not caught, because
the host is judged as written.

### 2.5 The skeleton keeps its own check

A project created today resolves `monad/clarity ^1.0`, and that never reaches 2.0.0. The skeleton's
`config/mail.php` check therefore stays until the skeleton requires Clarity 2. Duplicating it
costs one closure. Removing it early would leave new projects unprotected until they upgrade.

## 3. Explicitly NOT in 1.17.0

- **Any change to `src/`.** `Smtp` behaves exactly as in 1.16.3.
- **A skeleton updater command** (§2.1).
- **A runtime deprecation warning** (§2.3).
- **The refusal itself.** It is 2.0.0's, and the specification above is what 2.0.0 is held to.

## 4. Compatibility

Every 1.16.x application upgrades with no edit. No signature, behaviour, table or command changes.
Code that constructs `Smtp` with `SmtpEncryption::None` and a host that is not local keeps working
throughout 1.x, and has until 2.0.0 to point at a local or private relay or to use `StartTls` or
`ImplicitTls`.

## 5. Verification

### 5.1 Tests

No test was added or modified, because nothing in `src/` changed. The suite is 1587 tests and 3595
assertions, green locally on the release branch, with the autoloader confirmed to resolve this
working copy's `src/`.

### 5.2 The release checklist

`ReleasePolicy.md`'s Packagist publication checklist, complete. The release commit ticked what was
done in this repository before the tag. Items 4 and 6 to 10 were ticked by a post-tag record.

- [x] 1. `CHANGELOG.md` has its `[1.17.0]` section.
- [x] 2. `composer.json` reviewed. The PHP floor and dependencies are unchanged, the branch alias
  is now `1.17.x-dev`, and `composer validate --strict` passes.
- [x] 3. Full PHPUnit suite green: 1587 tests.
- [x] 4. `mitosis health` against a fresh `create-project` resolving 1.17.0 from Packagist.
  `composer show` reported `v1.17.0` at `6f1575c`, with `resources/` and `CLAUDE.md` absent from
  the installed dist. On SQLite, `setup` created both tables, and after `migrate` every check
  passed and the exit code was 0. MySQL was not used.
- [x] 5. `.gitattributes` `export-ignore` list current. No file was added outside `resources/`.
- [x] 6. Tag pushed, and Packagist confirmed. Annotated tag `v1.17.0` is on `6f1575c`, the merge
  of #67. Packagist lists `v1.17.0` at that commit, and the GitHub Release is Latest. Its
  `release` webhook reached `monad.gaiaco.io`, whose changelog lists 1.17.0.
- [x] 7. Website documentation: no change. The docs describe only behaviour the site runs, and
  `monad-www`'s `VersionMentionsTest` refuses prose that names a version or a release to come.
  1.17.0 changes no behaviour, and the refusal it announces is 2.0.0's, so `/docs/services/mail`
  stays accurate as it is. The deprecation reaches the site through its changelog.
- [x] 8. Skeleton mirrors. `CrossRepoContracts.md` and `RepoMap.md` are byte-identical between
  `v1.17.0` and the skeleton, so neither changed.
- [x] 9. README Status line: this repository's is `1.17.0`, and the skeleton's "resolves to" line
  says `1.17.0` (`monad-skeleton` #41, tagged `v1.4.1`).
- [x] 10. Skeleton 1.4.1's CHANGELOG entry ends with "Upgrading an existing app": no file an app
  owns changed. It is the first entry written with the section at release time; 1.4.0's was added
  after its tag (`monad-skeleton` #40).
