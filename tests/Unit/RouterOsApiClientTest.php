<?php

namespace Tests\Unit;

use App\Models\NetworkRouter;
use App\Services\Network\RouterOs\RouterOsApiClient;
use App\Services\Network\RouterOs\RouterOsConnectionException;
use App\Services\Network\RouterOs\RouterOsException;
use PHPUnit\Framework\TestCase;

/**
 * Protokol API RouterOS diuji lewat socket lokal: balasan router ditulis
 * lebih dulu ke sisi server, lalu kata-kata yang dikirim client diperiksa.
 */
class RouterOsApiClientTest extends TestCase
{
    public function test_length_encoding_round_trips(): void
    {
        foreach ([0, 1, 0x7F, 0x80, 0x3FFF, 0x4000, 0x1FFFFF, 0x200000, 0xFFFFFFF, 0x10000000] as $length) {
            $encoded = RouterOsApiClient::encodeLength($length);
            $this->assertSame($length, RouterOsApiClient::decodeLength($encoded), "panjang {$length}");
        }

        $this->assertSame(1, strlen(RouterOsApiClient::encodeLength(0x7F)));
        $this->assertSame(2, strlen(RouterOsApiClient::encodeLength(0x80)));
        $this->assertSame(3, strlen(RouterOsApiClient::encodeLength(0x4000)));
        $this->assertSame(4, strlen(RouterOsApiClient::encodeLength(0x200000)));
        $this->assertSame(5, strlen(RouterOsApiClient::encodeLength(0x10000000)));
    }

    public function test_login_query_and_trap_over_socket(): void
    {
        $client = $this->clientWithResponses([
            ['!done'],                                           // login
            ['!re', '=.id=*1', '=name=budi', '=profile=10M'],    // print
            ['!done'],
            ['!trap', '=message=no such item'],                   // set gagal
            ['!done'],
        ]);
        $router = $this->router();

        $rows = $client->run($router, '/ppp/secret/print', ['.proplist' => '.id,name,profile'], ['name' => 'budi']);
        $this->assertSame([['.id' => '*1', 'name' => 'budi', 'profile' => '10M']], $rows);

        try {
            $client->run($router, '/ppp/secret/set', ['.id' => '*1', 'disabled' => true]);
            $this->fail('trap harus menjadi exception');
        } catch (RouterOsException $e) {
            $this->assertNotInstanceOf(RouterOsConnectionException::class, $e);
            $this->assertSame('no such item', $e->getMessage());
        }

        $sent = $client->sentSentences();
        $this->assertSame(['/login', '=name=billing', '=password=rahasia'], $sent[0]);
        $this->assertSame(['/ppp/secret/print', '=.proplist=.id,name,profile', '?name=budi'], $sent[1]);
        $this->assertSame(['/ppp/secret/set', '=.id=*1', '=disabled=yes'], $sent[2]);
    }

    public function test_rejected_login_is_non_retryable_and_hides_password(): void
    {
        $client = $this->clientWithResponses([
            ['!trap', '=message=invalid user name or password (6)'],
            ['!done'],
        ]);

        try {
            $client->run($this->router(), '/system/identity/print');
            $this->fail('login ditolak harus exception');
        } catch (RouterOsConnectionException $e) {
            $this->assertFalse($e->retryable);
            $this->assertStringNotContainsString('rahasia', $e->getMessage());
        }
    }

    public function test_unreachable_router_is_retryable_connection_error(): void
    {
        $router = $this->router();
        $router->host = '127.0.0.1';
        $router->port = 1; // tidak ada layanan
        $router->timeout = 1;

        try {
            (new RouterOsApiClient)->run($router, '/system/identity/print');
            $this->fail('harus gagal koneksi');
        } catch (RouterOsConnectionException $e) {
            $this->assertTrue($e->retryable);
            $this->assertStringNotContainsString('rahasia', $e->getMessage());
        }
    }

    private function router(): NetworkRouter
    {
        $router = new NetworkRouter;

        // Hindari cast encrypted (butuh APP_KEY / container) di unit test.
        (function () {
            $this->casts = array_diff_key($this->casts, ['password' => true]);
        })->call($router);

        return $router->forceFill([
            'id' => 1, 'name' => 'Uji', 'host' => '127.0.0.1', 'port' => 8728,
            'username' => 'billing', 'password' => 'rahasia', 'timeout' => 2,
        ]);
    }

    /** @param list<list<string>> $responses */
    private function clientWithResponses(array $responses): object
    {
        return new class($responses) extends RouterOsApiClient
        {
            /** @var resource|null */
            private $server = null;

            public function __construct(private array $responses)
            {
                parent::__construct(false);
            }

            protected function open(NetworkRouter $router)
            {
                $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
                $address = stream_socket_get_name($listener, false);
                $client = stream_socket_client('tcp://'.$address, $errno, $errstr, 2);
                $this->server = stream_socket_accept($listener, 2);
                fclose($listener);

                $data = '';
                foreach ($this->responses as $sentence) {
                    foreach ($sentence as $word) {
                        $data .= self::encodeLength(strlen($word)).$word;
                    }
                    $data .= "\0";
                }
                fwrite($this->server, $data);
                stream_set_timeout($client, 2);

                return $client;
            }

            /** @return list<list<string>> */
            public function sentSentences(): array
            {
                stream_set_blocking($this->server, false);
                $raw = stream_get_contents($this->server);
                $sentences = [];
                $words = [];
                $offset = 0;

                while ($offset < strlen($raw)) {
                    $length = ord($raw[$offset]); // kata uji < 128 byte
                    $offset++;
                    if ($length === 0) {
                        $sentences[] = $words;
                        $words = [];

                        continue;
                    }
                    $words[] = substr($raw, $offset, $length);
                    $offset += $length;
                }

                return $sentences;
            }
        };
    }
}
