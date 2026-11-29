<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Online player count from the Minecraft Server List Ping (the status a client shows in its server list),
 * asked of config('site.minecraft_status_address') and cached for a minute, failures included.
 */
class MinecraftStatusService
{
    private const CACHE_KEY = 'minecraft-status:online';

    private const TIMEOUT_SECONDS = 1.5;

    // Minecraft 1.21.1; a status request answers whatever version the client claims.
    private const PROTOCOL_VERSION = 767;

    /** Players online, or null when no address is set or the server does not answer. */
    public function onlineCount(): ?int
    {
        $address = config('site.minecraft_status_address');
        if (! is_string($address) || $address === '') {
            return null;
        }

        $cached = Cache::remember(self::CACHE_KEY, 60, fn () => ['online' => $this->ping($address)]);

        return $cached['online'];
    }

    private function ping(string $address): ?int
    {
        [$host, $port] = str_contains($address, ':') ? explode(':', $address, 2) : [$address, '25565'];
        $socket = @fsockopen($host, (int) $port, $errno, $error, self::TIMEOUT_SECONDS);
        if ($socket === false) {
            Log::info('Minecraft status: no answer', ['address' => $address, 'error' => $error]);

            return null;
        }

        try {
            stream_set_timeout($socket, (int) ceil(self::TIMEOUT_SECONDS));
            $handshake = "\x00".self::varInt(self::PROTOCOL_VERSION).self::varInt(strlen($host)).$host.pack('n', (int) $port).self::varInt(1);
            fwrite($socket, self::varInt(strlen($handshake)).$handshake."\x01\x00");

            self::readVarInt($socket);
            if (self::readVarInt($socket) !== 0) {
                return null;
            }
            $length = self::readVarInt($socket);
            $json = stream_get_contents($socket, $length);
            $status = is_string($json) ? json_decode($json, true) : null;

            return is_int($status['players']['online'] ?? null) ? $status['players']['online'] : null;
        } catch (\RuntimeException $exception) {
            Log::info('Minecraft status: bad answer', ['address' => $address, 'error' => $exception->getMessage()]);

            return null;
        } finally {
            fclose($socket);
        }
    }

    private static function varInt(int $value): string
    {
        $bytes = '';
        do {
            $byte = $value & 0x7F;
            $value >>= 7;
            $bytes .= chr($byte | ($value > 0 ? 0x80 : 0));
        } while ($value > 0);

        return $bytes;
    }

    /** @param resource $socket */
    private static function readVarInt($socket): int
    {
        $value = 0;
        for ($i = 0; $i < 5; $i++) {
            $byte = fread($socket, 1);
            if ($byte === false || $byte === '') {
                throw new \RuntimeException('connection closed');
            }
            $value |= (ord($byte) & 0x7F) << (7 * $i);
            if ((ord($byte) & 0x80) === 0) {
                return $value;
            }
        }
        throw new \RuntimeException('varint too long');
    }
}
