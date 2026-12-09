<?php

declare(strict_types=1);

namespace Monad\Clarity\Tests\Services\Mail;

use Monad\Clarity\Services\Mail\MailException;
use Monad\Clarity\Services\Mail\SocketTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `SocketTransport` against a real listening socket on loopback. Everything with a decision in it
 * is tested through `SmtpTest`'s scripted fake; this covers only how a host becomes an address,
 * which no fake can see.
 */
final class SocketTransportTest extends TestCase
{
    /** @var resource|null */
    private $server = null;

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            fclose($this->server);
        }
    }

    /** @return array<string, array{string, string}> */
    public static function hosts(): array
    {
        return [
            'IPv4 address' => ['127.0.0.1', 'tcp://127.0.0.1:0'],
            'bare IPv6 address' => ['::1', 'tcp://[::1]:0'],
            'bracketed IPv6 address' => ['[::1]', 'tcp://[::1]:0'],
        ];
    }

    /**
     * An IPv6 host reaches the server however it is written: `tcp://::1:1025` is not an address
     * PHP can parse, so a bare IPv6 literal has to be bracketed before it is connected to.
     */
    #[DataProvider('hosts')]
    public function testConnectsToTheHostAsWritten(string $host, string $listenOn): void
    {
        $port = $this->listen($listenOn);
        $transport = new SocketTransport();

        $transport->open($host, $port, 2, false);
        $accepted = stream_socket_accept($this->server(), 2);
        fwrite($accepted, "220 ready\r\n");

        self::assertSame('220 ready', $transport->readLine());

        $transport->close();
        fclose($accepted);
    }

    public function testARefusedConnectionNamesAnIPv6HostInBrackets(): void
    {
        $port = $this->listen('tcp://[::1]:0');
        fclose($this->server());
        $this->server = null;

        $this->expectException(MailException::class);
        $this->expectExceptionMessage(sprintf('Could not connect to [::1]:%d', $port));

        (new SocketTransport())->open('::1', $port, 2, false);
    }

    /** Listens on a free port, skipping when the address family is unavailable here. */
    private function listen(string $address): int
    {
        $server = @stream_socket_server($address, $errorCode, $errorMessage);

        if ($server === false) {
            self::markTestSkipped(sprintf('Cannot listen on %s here: %s', $address, $errorMessage));
        }

        $this->server = $server;
        $name = (string) stream_socket_get_name($server, false);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    /** @return resource */
    private function server()
    {
        self::assertNotNull($this->server);

        return $this->server;
    }
}
