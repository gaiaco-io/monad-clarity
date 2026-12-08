<?php

declare(strict_types=1);

namespace Monad\Clarity\Tests\Middlewares;

use Monad\Clarity\Middlewares\MetaTag;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;

if (!defined('APP')) {
    // MetaTag reads this ambient application config constant (pre-existing convention,
    // owned by the consuming skeleton app — not something Clarity itself defines).
    define('APP', ['name' => 'Test App', 'base_url' => 'https://example.test']);
}

/**
 * Smoke coverage for the Services\SeoService -> Middlewares\MetaTag relocation+rename:
 * confirms the namespace move didn't break behavior. Not a line-by-line re-verification
 * of pre-existing SeoService logic, which this phase did not rewrite.
 */
final class MetaTagTest extends TestCase
{
    private const ENV_KEYS = ['SEO_DEFAULT_DESCRIPTION', 'SEO_LOCALE'];

    /** @var array<string, array{getenv: string|false, env: mixed, server: mixed}> */
    private array $savedEnv = [];

    #[Before]
    public function clearSeoEnv(): void
    {
        foreach (self::ENV_KEYS as $key) {
            $this->savedEnv[$key] = ['getenv' => getenv($key), 'env' => $_ENV[$key] ?? null, 'server' => $_SERVER[$key] ?? null];
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }
    }

    #[After]
    public function resetMetaTag(): void
    {
        MetaTag::reset();

        foreach ($this->savedEnv as $key => $saved) {
            putenv($saved['getenv'] === false ? $key : $key . '=' . $saved['getenv']);
            unset($_ENV[$key], $_SERVER[$key]);

            if ($saved['env'] !== null) {
                $_ENV[$key] = $saved['env'];
            }

            if ($saved['server'] !== null) {
                $_SERVER[$key] = $saved['server'];
            }
        }
    }

    /**
     * Set a variable the way phpdotenv's createImmutable() loads a .env file (and so the way
     * monad/skeleton's config/bootstrap.php does): into $_ENV and $_SERVER, never putenv().
     */
    private static function setLikeDotenv(string $key, string $value): void
    {
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }

    public function testRenderIncludesTitleDescriptionAndCanonical(): void
    {
        MetaTag::set([
            'title' => 'Product Page',
            'description' => 'A great product.',
            'canonical' => 'https://example.test/products/1',
        ]);

        $html = MetaTag::render();

        self::assertStringContainsString('<title>Product Page | Test App</title>', $html);
        self::assertStringContainsString('name="description" content="A great product."', $html);
        self::assertStringContainsString('<link rel="canonical" href="https://example.test/products/1">', $html);
    }

    public function testRenderEscapesHtmlInTitle(): void
    {
        MetaTag::set(['title' => '<script>alert(1)</script>']);

        $html = MetaTag::render();

        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testOpenGraphAndTwitterTagsAreRendered(): void
    {
        MetaTag::set([
            'title' => 'Article Title',
            'image' => 'https://example.test/img.png',
            'twitter_site' => 'clarity',
        ]);

        $html = MetaTag::render();

        self::assertStringContainsString('property="og:title" content="Article Title"', $html);
        self::assertStringContainsString('property="og:image" content="https://example.test/img.png"', $html);
        self::assertStringContainsString('name="twitter:site" content="@clarity"', $html);
    }

    public function testNoIndexAddsRobotsDirective(): void
    {
        MetaTag::set([])->noIndex();

        self::assertStringContainsString('name="robots" content="follow, noindex"', MetaTag::render());
    }

    public function testJsonLdIsRenderedAsScriptTag(): void
    {
        MetaTag::set(['json_ld' => ['@type' => 'WebPage', '@context' => 'https://schema.org']]);

        $html = MetaTag::render();

        self::assertStringContainsString('<script type="application/ld+json">', $html);
        self::assertStringContainsString('"@type":"WebPage"', $html);
    }

    public function testResetClearsStateBetweenRenders(): void
    {
        MetaTag::set(['title' => 'First Page']);
        MetaTag::reset();

        self::assertStringContainsString('<title>Test App</title>', MetaTag::render());
    }

    public function testSeoDefaultsLoadedFromADotenvFileAreRendered(): void
    {
        self::setLikeDotenv('SEO_DEFAULT_DESCRIPTION', 'Described in .env.');
        self::setLikeDotenv('SEO_LOCALE', 'ms_MY');

        self::assertFalse(getenv('SEO_LOCALE'), 'precondition: a .env-loaded value is not visible to getenv()');

        $html = MetaTag::render();

        self::assertStringContainsString('name="description" content="Described in .env."', $html);
        self::assertStringContainsString('property="og:locale" content="ms_MY"', $html);
    }

    public function testSeoDefaultsFromTheEnvSuperglobalWinOverTheProcessEnvironment(): void
    {
        putenv('SEO_LOCALE=fr_FR');
        self::setLikeDotenv('SEO_LOCALE', 'ms_MY');

        self::assertStringContainsString('property="og:locale" content="ms_MY"', MetaTag::render());
    }

    public function testSeoDefaultsSetInTheProcessEnvironmentStillWork(): void
    {
        putenv('SEO_LOCALE=fr_FR');

        self::assertStringContainsString('property="og:locale" content="fr_FR"', MetaTag::render());
    }

    public function testAnEmptySeoDefaultFallsBack(): void
    {
        self::setLikeDotenv('SEO_LOCALE', '');

        self::assertStringContainsString('property="og:locale" content="en_US"', MetaTag::render());
    }
}
