<?php

declare(strict_types=1);

namespace Monad\Clarity\Services\Schema;

/**
 * How much a `Blueprint::text()` column must hold.
 *
 * Only MySQL limits `TEXT` to 65,535 bytes, and refuses or truncates a longer value depending on
 * `sql_mode`. PostgreSQL and SQLite have a single `TEXT` type that holds values up to about
 * 1 GB, so they compile every case to `TEXT`. A named size rather than a byte length, because
 * a length would suggest a limit that PostgreSQL and SQLite don't apply.
 *
 * @package Monad\Clarity\Services\Schema
 * @author Marshal Yung <marshal.yung@gaiaco.io>
 */
enum TextSize
{
    /** `TEXT` on every dialect: up to 65,535 bytes on MySQL. What `text()` has always emitted. */
    case Default;

    /** `MEDIUMTEXT` on MySQL, up to 16 MB; `TEXT` elsewhere. */
    case Medium;

    /** `LONGTEXT` on MySQL, up to 4 GB; `TEXT` elsewhere. */
    case Long;
}
