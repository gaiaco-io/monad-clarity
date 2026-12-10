<?php

declare(strict_types=1);

namespace Monad\Clarity\Utils;

use InvalidArgumentException;

/**
 * HMAC signing and verification, for session-less integrity checks (e.g. CSRF tokens
 * before a session exists, signed URL payloads).
 *
 * @package Monad\Clarity\Utils
 * @author Marshal Yung <marshal.yung@gaiaco.io>
 */
final class HMAC
{
    private const DEFAULT_ALGORITHM = 'sha256';

    private function __construct()
    {
    }

    /**
     * Sign data with a key, returning a hex-encoded digest.
     *
     * An empty key is refused: anyone can compute an HMAC under it, so a signature made with it
     * proves nothing, and there is no safe digest to return instead.
     */
    public static function sign(string $data, string $key, string $algorithm = self::DEFAULT_ALGORITHM): string
    {
        self::assertUsableKey($key);
        self::assertSupportedAlgorithm($algorithm);

        return hash_hmac($algorithm, $data, $key);
    }

    /**
     * Verify a signature against data and a key, in constant time.
     *
     * Under an empty key nothing verifies, not even a signature made with it: anyone could have
     * made that signature. This fails closed, returning false as for any other bad signature.
     */
    public static function verify(
        string $data,
        string $signature,
        string $key,
        string $algorithm = self::DEFAULT_ALGORITHM
    ): bool {
        self::assertSupportedAlgorithm($algorithm);

        if ($key === '') {
            return false;
        }

        return ConstantTime::equals(self::sign($data, $key, $algorithm), $signature);
    }

    private static function assertUsableKey(string $key): void
    {
        if ($key === '') {
            throw new InvalidArgumentException(
                'Refusing to sign with an empty key: anyone can compute that signature. '
                . 'Set the secret it comes from to a long random value.'
            );
        }
    }

    private static function assertSupportedAlgorithm(string $algorithm): void
    {
        if (!in_array($algorithm, hash_hmac_algos(), true)) {
            throw new InvalidArgumentException(sprintf('Unsupported HMAC algorithm "%s".', $algorithm));
        }
    }
}
