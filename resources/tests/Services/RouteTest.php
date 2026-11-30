<?php

declare(strict_types=1);

namespace Monad\Clarity\Tests\Services;

use Monad\Clarity\Services\Request;
use Monad\Clarity\Services\Response;
use Monad\Clarity\Services\Route;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\TestCase;

final class RouteTest extends TestCase
{
    #[After]
    public function resetRoutes(): void
    {
        Route::reset();
    }

    private static function request(string $method, string $path): Request
    {
        return Request::fromArrays(server: ['REQUEST_METHOD' => $method, 'REQUEST_URI' => $path]);
    }

    public function testMatchesGetRouteAndReturnsControllerResponse(): void
    {
        Route::get('/hello', fn () => Response::text('world'));

        $response = Route::dispatch(self::request('GET', '/hello'));

        self::assertSame(200, $response->status());
        self::assertSame('world', $response->content());
    }

    public function testArrayReturnValueIsConvertedToJson(): void
    {
        Route::get('/users', fn () => ['id' => 1]);

        $response = Route::dispatch(self::request('GET', '/users'));

        self::assertSame('application/json', $response->header('Content-Type'));
        self::assertSame(['id' => 1], json_decode($response->content(), true));
    }

    public function testRouteActionReceivesRequestAsLastArgument(): void
    {
        Route::get('/whoami', fn (Request $request) => Response::text($request->path()));

        $response = Route::dispatch(self::request('GET', '/whoami'));

        self::assertSame('/whoami', $response->content());
    }

    public function testUntypedParameterMatchesAnySegment(): void
    {
        Route::get('/user/{id}', fn (string $id) => Response::text("user-$id"));

        $response = Route::dispatch(self::request('GET', '/user/abc'));

        self::assertSame('user-abc', $response->content());
    }

    public function testTypedIntParameterRejectsNonDigits(): void
    {
        Route::get('/user/{id:int}', fn (string $id) => Response::text("user-$id"));

        self::assertSame(404, Route::dispatch(self::request('GET', '/user/abc'))->status());
        self::assertSame('user-42', Route::dispatch(self::request('GET', '/user/42'))->content());
    }

    public function testOptionalParameterOmittedLeavesTrailingArgumentsInPosition(): void
    {
        Route::get(
            '/user/{id}/{role?}',
            fn (string $id, ?string $role, Request $request) => Response::json([
                'id' => $id,
                'role' => $role,
                'path' => $request->path(),
            ])
        );

        $response = Route::dispatch(self::request('GET', '/user/5'));
        $data = json_decode($response->content(), true);

        self::assertSame('5', $data['id']);
        self::assertNull($data['role']);
        self::assertSame('/user/5', $data['path']);
    }

    public function testOptionalParameterPresent(): void
    {
        Route::get(
            '/user/{id}/{role?}',
            fn (string $id, ?string $role) => Response::json(['id' => $id, 'role' => $role])
        );

        $data = json_decode(Route::dispatch(self::request('GET', '/user/5/admin'))->content(), true);

        self::assertSame('admin', $data['role']);
    }

    public function testWhereOverridesParameterConstraint(): void
    {
        Route::get('/code/{value}', fn (string $value) => Response::text($value))->where('value', '[a-z]{3}');

        self::assertSame(404, Route::dispatch(self::request('GET', '/code/12'))->status());
        self::assertSame('abc', Route::dispatch(self::request('GET', '/code/abc'))->content());
    }

    public function testGroupAppliesPrefixToNestedRoutes(): void
    {
        Route::group(['prefix' => 'admin'], function () {
            Route::get('/dashboard', fn () => Response::text('admin-dashboard'));
        });

        self::assertSame(200, Route::dispatch(self::request('GET', '/admin/dashboard'))->status());
        self::assertSame(404, Route::dispatch(self::request('GET', '/dashboard'))->status());
    }

    public function testNestedGroupsCombinePrefixesAndMiddleware(): void
    {
        RecordingMiddlewareStub::$log = [];

        Route::group(['prefix' => 'api', 'middleware' => RecordingMiddlewareStub::class], function () {
            Route::group(['prefix' => 'v1'], function () {
                Route::get('/ping', fn () => Response::text('pong'));
            });
        });

        $response = Route::dispatch(self::request('GET', '/api/v1/ping'));

        self::assertSame(200, $response->status());
        self::assertSame('pong', $response->content());
        self::assertSame(['recorded'], RecordingMiddlewareStub::$log);
    }

    public function testMiddlewarePipelineRunsInRegistrationOrderAndCanShortCircuit(): void
    {
        LoggingMiddlewareStub::$log = [];

        Route::get('/protected', fn () => Response::text('controller'))
            ->middleware([LoggingMiddlewareStub::class, ShortCircuitMiddlewareStub::class]);

        $response = Route::dispatch(self::request('GET', '/protected'));

        // ShortCircuitMiddlewareStub runs second (registration order) and never calls
        // $next, so the controller and any middleware after it never execute.
        self::assertSame(['outer-before'], LoggingMiddlewareStub::$log);
        self::assertSame('short-circuited', $response->content());
    }

    public function testMiddlewareCanModifyRequestSeenByController(): void
    {
        Route::get('/echo-json', fn (Request $request) => Response::json(['from' => $request->json('from')]))
            ->middleware(InjectJsonBagMiddlewareStub::class);

        $response = Route::dispatch(self::request('GET', '/echo-json'));

        self::assertSame(['from' => 'middleware'], json_decode($response->content(), true));
    }

    public function testDistinguishes404FromMethodNotAllowed(): void
    {
        Route::post('/orders', fn () => Response::text('created'));

        self::assertSame(405, Route::dispatch(self::request('GET', '/orders'))->status());
        self::assertSame(404, Route::dispatch(self::request('GET', '/no-such-route'))->status());
    }

    public function testMethodNotAllowedNamesTheMethodsThePathDoesAllow(): void
    {
        Route::get('/orders', fn () => Response::text('list'));
        Route::post('/orders', fn () => Response::text('created'));
        Route::delete('/orders/{id}', fn () => Response::text('deleted'));

        $response = Route::dispatch(self::request('PUT', '/orders'));

        self::assertSame(405, $response->status());
        self::assertSame('GET, HEAD, POST', $response->header('Allow'));
        self::assertSame('Method Not Allowed', $response->content());
    }

    public function testAllowNamesEachMethodOnceWhenSeveralRoutesShareIt(): void
    {
        Route::get('/orders/{id:int}', fn () => Response::text('by id'));
        Route::get('/orders/{reference}', fn () => Response::text('by reference'));

        $response = Route::dispatch(self::request('PATCH', '/orders/42'));

        self::assertSame('GET, HEAD', $response->header('Allow'));
    }

    public function testHeadIsAnsweredByTheGetRouteWithoutItsBody(): void
    {
        Route::get('/hello', fn () => Response::text('world')->withHeader('X-Greeting', 'yes'));

        $head = Route::dispatch(self::request('HEAD', '/hello'));
        $get = Route::dispatch(self::request('GET', '/hello'));

        self::assertSame(200, $head->status());
        self::assertSame($get->header('Content-Type'), $head->header('Content-Type'));
        self::assertSame('yes', $head->header('X-Greeting'));
        self::assertSame('', $head->content());
        self::assertSame('world', $get->content());
    }

    public function testHeadPassesOverAnEarlierRouteForAnotherMethodToReachTheGet(): void
    {
        Route::post('/orders', fn () => Response::text('created', 201));
        Route::get('/orders', fn () => Response::text('list'));

        $response = Route::dispatch(self::request('HEAD', '/orders'));

        self::assertSame(200, $response->status());
        self::assertNull($response->header('Allow'));
    }

    public function testHeadRunsTheGetRoutesMiddleware(): void
    {
        Route::get('/private', fn () => Response::text('secret'))
            ->middleware(fn (Request $request, callable $next) => Response::text('Unauthorized', 401));

        $response = Route::dispatch(self::request('HEAD', '/private'));

        self::assertSame(401, $response->status());
        self::assertSame('', $response->content());
    }

    public function testControllerAnsweringHeadSeesTheTrueMethod(): void
    {
        $seen = null;
        Route::get('/method', function (Request $request) use (&$seen) {
            $seen = $request->method();

            return Response::text('ok');
        });

        Route::dispatch(self::request('HEAD', '/method'));

        self::assertSame('HEAD', $seen);
    }

    public function testHeadIsNeverAnsweredByARouteForAnotherMethod(): void
    {
        Route::post('/orders', fn () => Response::text('created'));

        $response = Route::dispatch(self::request('HEAD', '/orders'));

        self::assertSame(405, $response->status());
        self::assertSame('POST', $response->header('Allow'));
        self::assertSame('', $response->content());
    }

    public function testHeadToAnUnmatchedPathIsANotFoundWithoutABody(): void
    {
        $response = Route::dispatch(self::request('HEAD', '/no-such-route'));

        self::assertSame(404, $response->status());
        self::assertSame('', $response->content());
    }

    public function testHeadToAnUnmatchedPathReachesTheFallbackWithoutItsBody(): void
    {
        Route::fallback(fn () => Response::htm('<h1>Lost</h1>', 404));

        $response = Route::dispatch(self::request('HEAD', '/anything'));

        self::assertSame(404, $response->status());
        self::assertSame('text/html; charset=utf-8', $response->header('Content-Type'));
        self::assertSame('', $response->content());
    }

    public function testFallbackHandlesUnmatchedRoutes(): void
    {
        Route::fallback(fn (Request $request) => Response::text('fallback:' . $request->path(), 404));

        $response = Route::dispatch(self::request('GET', '/anything'));

        self::assertSame(404, $response->status());
        self::assertSame('fallback:/anything', $response->content());
    }

    public function testFirstMatchingRouteWins(): void
    {
        Route::get('/x', fn () => Response::text('first'));
        Route::get('/x', fn () => Response::text('second'));

        self::assertSame('first', Route::dispatch(self::request('GET', '/x'))->content());
    }

    public function testControllerMustReturnResponseOrArray(): void
    {
        Route::get('/bad', fn () => 'a plain string is not allowed');

        $this->expectException(InvalidArgumentException::class);

        Route::dispatch(self::request('GET', '/bad'));
    }
}

final class LoggingMiddlewareStub
{
    /** @var list<string> */
    public static array $log = [];

    public function __invoke(Request $request, callable $next): Response
    {
        self::$log[] = 'outer-before';

        return $next($request);
    }
}

final class ShortCircuitMiddlewareStub
{
    public function __invoke(Request $request, callable $next): Response
    {
        return Response::text('short-circuited');
    }
}

final class RecordingMiddlewareStub
{
    /** @var list<string> */
    public static array $log = [];

    public function __invoke(Request $request, callable $next): Response
    {
        self::$log[] = 'recorded';

        return $next($request);
    }
}

final class InjectJsonBagMiddlewareStub
{
    public function __invoke(Request $request, callable $next): Response
    {
        return $next($request->withJsonBag(['from' => 'middleware']));
    }
}
