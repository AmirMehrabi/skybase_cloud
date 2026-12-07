<?php

namespace App\Services\RouterOs;

use App\Models\Router;
use App\Services\OutboundConnectionPolicy;
use RuntimeException;

class RouterOsClient
{
    /**
     * @template TReturn
     *
     * @param  callable(resource, self): TReturn  $callback
     * @return TReturn
     */
    public function execute(Router $router, callable $callback, ?int $timeoutSeconds = null): mixed
    {
        $connection = $this->connect($router, $timeoutSeconds);

        try {
            $this->login($connection, (string) $router->api_username, (string) $router->api_password);

            return $callback($connection, $this);
        } finally {
            fclose($connection);
        }
    }

    /**
     * @return resource
     */
    public function connect(Router $router, ?int $timeoutSeconds = null)
    {
        $requireTls = (bool) config('security.require_router_tls');
        $peerName = config('security.router_tls_peer_names.'.$router->id, $router->ip_address);
        $port = (int) ($router->api_port ?: ($requireTls ? 8729 : 8728));
        if ($requireTls && $port === 8728) {
            throw new RuntimeException('Plaintext RouterOS API is disabled. Configure API-SSL.');
        }
        $timeout = max(1, (int) ($timeoutSeconds ?? $router->timeout ?? 30));
        $ports = $requireTls ? [$port] : array_values(array_unique([$port, 8729]));
        foreach ($ports as $candidatePort) {
            $host = app(OutboundConnectionPolicy::class)->resolve($router->ip_address, $candidatePort, $router->tenant_id, configuredDestination: true);
            $address = str_contains($host, ':') ? '['.$host.']' : $host;
            $options = ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false, 'peer_name' => $peerName];
            if (config('security.router_tls_ca_file')) {
                $options['cafile'] = config('security.router_tls_ca_file');
            }
            $context = stream_context_create(['ssl' => $options]);
            $connection = $this->openConnection(($requireTls ? 'tls' : 'tcp').'://'.$address.':'.$candidatePort, $timeout, $context);
            if (is_resource($connection)) {
                stream_set_timeout($connection, $timeout);

                return $connection;
            }
        }

        throw new RuntimeException('Unable to establish a RouterOS connection.');
    }

    /**
     * @param  resource  $context
     * @return resource|false
     */
    protected function openConnection(string $address, int $timeout, mixed $context): mixed
    {
        return @stream_socket_client($address, $errno, $error, $timeout, STREAM_CLIENT_CONNECT, $context);
    }

    /**
     * @param  resource  $connection
     */
    public function login($connection, string $username, string $password): void
    {
        $this->writeSentence($connection, [
            '/login',
            '=name='.$username,
            '=password='.$password,
        ]);

        $this->readResponse($connection);
    }

    /**
     * @param  resource  $connection
     * @param  array<int, string>  $words
     */
    public function writeSentence($connection, array $words): void
    {
        foreach ($words as $word) {
            fwrite($connection, $this->encodeLength(strlen($word)).$word);
        }

        fwrite($connection, chr(0));
    }

    /**
     * @param  resource  $connection
     * @return array<int, array<string, string>>
     */
    public function readResponse($connection, bool $preserveEmptyRows = false): array
    {
        $rows = [];
        $current = [];
        $inRow = false;

        while (true) {
            $word = $this->readWord($connection);

            if ($word === '') {
                continue;
            }

            if ($word === '!done') {
                if ($current !== [] || ($preserveEmptyRows && $inRow)) {
                    $rows[] = $current;
                }

                return $rows;
            }

            if ($word === '!fatal') {
                throw new RuntimeException('RouterOS API returned a fatal error.');
            }

            if ($word === '!re') {
                if ($current !== [] || ($preserveEmptyRows && $inRow)) {
                    $rows[] = $current;
                }

                $current = [];
                $inRow = true;

                continue;
            }

            if ($word === '!trap') {
                $trap = $this->readTrap($connection);

                throw new RuntimeException($trap['message'] ?? 'RouterOS API returned an error.');
            }

            if (str_starts_with($word, '=')) {
                [$key, $value] = explode('=', substr($word, 1), 2) + [1 => ''];
                $current[$key] = $value;
            }
        }
    }

    /**
     * @param  resource  $connection
     * @return array<string, string>
     */
    private function readTrap($connection): array
    {
        $trap = [];

        while (($word = $this->readWord($connection)) !== '!done') {
            if (str_starts_with($word, '=')) {
                [$key, $value] = explode('=', substr($word, 1), 2) + [1 => ''];
                $trap[$key] = $value;
            }
        }

        return $trap;
    }

    /**
     * @param  resource  $connection
     */
    private function readWord($connection): string
    {
        $length = $this->decodeLength($connection);

        if ($length === 0) {
            return '';
        }

        $word = fread($connection, $length);

        if ($word === false || strlen($word) !== $length) {
            throw new RuntimeException('RouterOS API response was incomplete.');
        }

        return $word;
    }

    /**
     * @param  resource  $connection
     */
    private function decodeLength($connection): int
    {
        $byte = fread($connection, 1);

        if ($byte === false || $byte === '') {
            throw new RuntimeException('RouterOS API connection closed unexpectedly.');
        }

        $length = ord($byte);

        if (($length & 0x80) === 0x00) {
            return $length;
        }

        if (($length & 0xC0) === 0x80) {
            return (($length & ~0xC0) << 8) + ord((string) fread($connection, 1));
        }

        if (($length & 0xE0) === 0xC0) {
            return (($length & ~0xE0) << 16) + unpack('n', (string) fread($connection, 2))[1];
        }

        throw new RuntimeException('Unsupported RouterOS API word length.');
    }

    private function encodeLength(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        if ($length < 0x4000) {
            return chr(($length >> 8) | 0x80).chr($length & 0xFF);
        }

        if ($length < 0x200000) {
            return chr(($length >> 16) | 0xC0).chr(($length >> 8) & 0xFF).chr($length & 0xFF);
        }

        throw new RuntimeException('RouterOS API word is too long.');
    }
}
