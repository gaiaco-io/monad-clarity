# Monad Clarity 1.14.0 Release Notes

**Status:** FROZEN — canonical specification for the 1.14.0 release, prepared 2026-12-06. §5.3
records the release checklist.

This document is the source of truth for WHAT ships in 1.14.0. It does not restate 1.0.0 through
1.13.0; those remain frozen for what they specified.

> **Scope note.** On MySQL, `TEXT` holds 65,535 bytes, and `Blueprint::text()` could declare
> nothing larger. A migration that needed more had only raw SQL, outside Schema's dialect
> abstraction. The gap was found building `monad.gaiaco.io`: its changelog stores each release's
> section of `CHANGELOG.md`, and Clarity 1.0.0's section alone is 50,147 bytes.
>
> 1.14.0 adds one optional argument, `size`, and one enum, `Schema\TextSize`. A `text()` call
> without a size emits exactly what it did before. No existing signature, table, command or
> dependency changes.

## 1. What ships in 1.14.0

### 1.1 `Blueprint::text()` takes a size

```php
use Monad\Clarity\Services\Schema\TextSize;

Schema::createTable('releases', function (Blueprint $table) {
    $table->id();
    $table->text('notes', nullable: true, size: TextSize::Medium);
});
```

```php
public function text(string $name, bool $nullable = false, TextSize $size = TextSize::Default): Blueprint
```

The size reaches `Schema::alterTable()` as well, since an added column goes through the same
compiler.

### 1.2 `Schema\TextSize`

| Case | MySQL | PostgreSQL | SQLite |
|---|---|---|---|
| `TextSize::Default` | `TEXT`, up to 65,535 bytes | `TEXT` | `TEXT` |
| `TextSize::Medium` | `MEDIUMTEXT`, up to 16 MB | `TEXT` | `TEXT` |
| `TextSize::Long` | `LONGTEXT`, up to 4 GB | `TEXT` | `TEXT` |

## 2. Decisions this release records

### 2.1 A named size, not a byte length

The alternative was `text($name, length: 16_777_215)`, mirroring `binary(?int $length)`, with
MySQL picking the smallest type that holds it. It was declined: PostgreSQL and SQLite have one
`TEXT` type, holding values up to about 1 GB, so a length would suggest a limit those two
dialects don't apply. A named size says what it does: it chooses MySQL's column type, and
nothing else. Marshal chose this shape.

### 2.2 Only MySQL's output changes

PostgreSQL and SQLite compile every size to `TEXT`. Each has a single `TEXT` type, with no
64 KB tier to step past, and it holds values up to about 1 GB. That is below `LONGTEXT`'s 4 GB,
but no larger type exists on either dialect to choose instead.

### 2.3 The default changes nothing

`$size` is a new last parameter that defaults to `TextSize::Default`, which compiles to `TEXT`
as `text()` always has. An existing migration, re-run on a fresh database, creates the same
column it created under 1.13.0. A test pins this on all three dialects.

### 2.4 No way to change a column's type

Schema can add and drop a column but not change its type, and 1.14.0 does not add that. SQLite
cannot change a column's type in place at all, so a portable change-column would mean rebuilding
the table (copy, drop, rename) or refusing on SQLite. Neither was needed for the gap at hand. A
`TEXT` column that already exists is widened by dropping it and adding it again at the new size,
then refilling it. `monad.gaiaco.io` does exactly that for its changelog notes, which it can
refill from the packages' CHANGELOGs.

## 3. Explicitly NOT in 1.14.0

- **A change-column method** (§2.4).
- **Sizes for other types.** `TINYTEXT` saves nothing worth an API, and `binary()` already emits
  `LONGBLOB` on MySQL when no length is given.
- **A byte length on `text()`** (§2.1).

## 4. Compatibility

Semver **minor**. One optional parameter and one enum are added.

- **Signatures:** `Blueprint::text()` gains a last parameter with a default, so every existing
  call compiles and behaves as before. `Schema\TextSize` is new.
- **DDL:** unchanged for every `text()` call without a size, on every dialect.
- **Internal:** a sized column is recorded with the internal column types `mediumText` and
  `longText`, which `Schema`'s private compiler maps per dialect. `ReleasePolicy.md` exempts
  both.
- **Untouched:** no new table, `mitosis` command or Composer dependency; no entry-point or
  `Console::run()` change. `CrossRepoContracts.md` is untouched. `RepoMap.md` gains
  `TextSize.php`, so the skeleton's mirror needs the same line (§5.3, item 8).

## 5. Verification

### 5.1 What the live run established

Clarity's CI has no MySQL server, so the suite checks the compiled DDL strings. Before the tag,
the release branch was run against a real MySQL server: 8.4.13, started empty, with the default
`sql_mode` (`STRICT_TRANS_TABLES` among it). The script went through `DB::configure()` and
`Schema`, not raw SQL.

| Step | Result |
|---|---|
| `createTable` with `text('plain')` and `text('notes', size: TextSize::Medium)` | Columns `text` and `mediumtext` |
| `alterTable` adding `text('archive', size: TextSize::Long)` | Column `longtext` |
| Insert and read back 75,000 bytes in `notes` and `archive` | Both exact |
| Insert the same 75,000 bytes into `plain` | Refused: `1406 Data too long for column 'plain'` |

The last row is the limit 1.14.0 exists to lift. On the same server with `sql_mode` set to `''`,
MySQL accepted the same insert and stored 65,535 bytes: the value was cut off without an error.

PostgreSQL was not run: its output is checked as compiled DDL only. SQLite is run by the suite.

### 5.2 Tests

- **New tests, 4**, all in `SchemaTest`:
  - a `text()` without a size compiles to `TEXT` on MySQL, PostgreSQL and SQLite;
  - each size compiles per dialect;
  - the size reaches `alterTable()`'s `ADD COLUMN`;
  - a SQLite round trip stores more than 65,535 bytes through `createTable` and `alterTable`.
- **No existing test was modified.** The suite is 1490 tests.

### 5.3 The release checklist

`ReleasePolicy.md`'s Packagist publication checklist, complete. The release commit ticked what
was done in this repository before the tag, and item 7 once `monad-www` #30 merged. Items 4, 6,
8 and 9 were ticked by this post-tag record.

- [x] 1. `CHANGELOG.md` has its `[1.14.0]` section.
- [x] 2. `composer.json` reviewed. The PHP floor and dependencies are unchanged, and the branch
  alias is now `1.14.x-dev`.
- [x] 3. Full PHPUnit suite green: 1490 tests.
- [x] 4. `mitosis health` against a fresh `create-project` resolving 1.14.0 from Packagist.
  `composer show` reported `v1.14.0` at `1095841`, and `Schema/TextSize.php` was present in the
  installed dist, with `resources/` and `CLAUDE.md` absent. After `migrate` on MySQL 8.4.13,
  every check passed and the exit code was 0.
- [x] 5. `.gitattributes` `export-ignore` list current. The one new file,
  `src/Services/Schema/TextSize.php`, belongs in the dist.
- [x] 6. Tag pushed, and Packagist confirmed. Annotated tag `v1.14.0` is on `1095841`, the merge
  of #46. Packagist lists `v1.14.0` at that commit, and the GitHub Release is Latest. Its
  `release` webhook reached `monad.gaiaco.io`, whose changelog shows 1.14.0 as a minor release.
- [x] 7. Website documentation. `/docs/services/schema` lists every Blueprint column type, so
  `monad-www` #30 adds `size` to its `text()` line and a "Text size" section. Merged before the
  tag.
- [x] 8. Skeleton mirrors. `RepoMap.md` drifted, because it gained `TextSize.php`. It was synced
  in `monad-skeleton` #28 and is now byte-identical to the `v1.14.0` copy.
  `CrossRepoContracts.md` was byte-identical throughout.
- [x] 9. README Status line: this repository's is `1.14.0`, and the skeleton's "resolves to"
  line says `1.14.0` (`monad-skeleton` #28). 1.13.0's line was never bumped there, so #28
  covers both releases.
