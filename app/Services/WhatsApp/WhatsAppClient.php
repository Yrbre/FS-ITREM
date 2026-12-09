<?php

namespace App\Services\WhatsApp;

use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Adapter wwebjs-api (PRD F4.2). URL, API key & session dari `.env` lewat config `itrem.whatsapp`. */
class WhatsAppClient
{
    /** API key opsional: wwebjs-api tanpa API_KEY tidak memeriksa header. */
    public function configured(): bool
    {
        return filled(config('itrem.whatsapp.url')) && filled(config('itrem.whatsapp.session'));
    }

    /**
     * `GET /session/status/{session}`. Tidak pernah throw: server mati / belum dikonfigurasi = `connected: false`.
     *
     * @return array{connected: bool, state: ?string, message: string}
     */
    public function status(): array
    {
        if (! $this->configured()) {
            return ['connected' => false, 'state' => null, 'message' => 'WHATSAPP_API_URL / WHATSAPP_SESSION_ID belum diatur di .env.'];
        }

        $apiKey = config('itrem.whatsapp.api_key');
        try {
            $response = Http::withHeaders(filled($apiKey) ? ['x-api-key' => $apiKey] : [])
                ->connectTimeout(5)
                ->timeout(10)
                ->get(rtrim(config('itrem.whatsapp.url'), '/').'/session/status/'.rawurlencode(config('itrem.whatsapp.session')));
        } catch (ConnectionException $e) {
            // Tanpa URL: message disimpan di settings.value varchar(255), dibatasi 80 karakter.
            return ['connected' => false, 'state' => null, 'message' => Str::limit('API WhatsApp tidak bisa dihubungi: '.$this->connectionCause($e), 80)];
        }

        $state = $response->json('state');

        return [
            'connected' => $response->successful() && $state === 'CONNECTED',
            'state' => is_string($state) ? $state : null,
            'message' => Str::limit((string) ($response->json('message') ?? $response->json('error') ?? "HTTP {$response->status()}"), 80),
        ];
    }

    /**
     * @return string message id dari API, `''` bila API tidak memberinya
     *
     * @throws WhatsAppTimeoutException request terkirim tapi respons melewati `itrem.whatsapp.timeout` (pesan mungkin sudah masuk)
     * @throws RuntimeException belum dikonfigurasi, ID grup kosong / bukan `…@g.us`, server tidak bisa dihubungi, non-2xx, atau `success !== true`
     */
    public function sendToGroup(string $groupId, string $message): string
    {
        if (! $this->configured()) {
            throw new RuntimeException('WHATSAPP_API_URL / WHATSAPP_SESSION_ID belum diatur di .env.');
        }
        if (! str_ends_with($groupId, '@g.us')) {
            throw new RuntimeException('WHATSAPP_GROUP_ID belum diatur / format salah di .env.');
        }

        $url = rtrim(config('itrem.whatsapp.url'), '/');
        $apiKey = config('itrem.whatsapp.api_key');
        $timeout = (int) config('itrem.whatsapp.timeout');

        try {
            $response = Http::withHeaders(filled($apiKey) ? ['x-api-key' => $apiKey] : [])
                ->connectTimeout(5)
                ->timeout($timeout)
                ->post("{$url}/client/sendMessage/".rawurlencode(config('itrem.whatsapp.session')), [
                    'chatId' => $groupId, 'contentType' => 'string', 'content' => $message,
                ]);
        } catch (ConnectionException $e) {
            $ctx = $e->getPrevious() instanceof TransferException ? $e->getPrevious()->getHandlerContext() : [];
            // libcurl errno 28: "Operation timed out" = sudah lewat fase connect (koneksi baru maupun reuse); fase connect = "Connection/Resolving timed out".
            if (($ctx['errno'] ?? null) === 28 && str_starts_with((string) ($ctx['error'] ?? ''), 'Operation timed out')) {
                throw new WhatsAppTimeoutException("Timeout menunggu respons API WhatsApp ({$timeout} detik) — pesan mungkin sudah terkirim. Cek grup sebelum Kirim ulang.", 0, $e);
            }

            throw new RuntimeException("API WhatsApp tidak bisa dihubungi ({$url}): {$this->connectionCause($e)}", 0, $e);
        }

        if (! $response->successful() || $response->json('success') !== true) {
            throw new RuntimeException("API WhatsApp gagal (HTTP {$response->status()}): ".Str::limit((string) ($response->json('error') ?? $response->body()), 300));
        }

        return (string) ($response->json('message.id._serialized') ?? '');
    }

    /**
     * `GET /session/restart/{session}`, lalu `GET /session/start/{session}` sekali bila session tidak ada di server:
     * restart menjawab `session_not_found`, atau restart "sukses" tapi status langsung `session_not_found`
     * (wwebjs menghapus session saat `initialize()` gagal namun tetap membalas sukses; login di disk masih ada).
     * Gagal konek / timeout / non-2xx pada restart tidak memicu start: wwebjs mungkin masih memuat, start bersamaan bisa membuka 2 Chrome di profil yang sama.
     * Bisa makan sampai ±2 menit (restart 60 dtk + start 60 dtk).
     *
     * @return bool true bila session dibuat ulang lewat start
     *
     * @throws RuntimeException belum dikonfigurasi, server tidak bisa dihubungi, non-2xx, atau `success !== true`
     */
    public function restartSession(): bool
    {
        if (! $this->configured()) {
            throw new RuntimeException('WHATSAPP_API_URL / WHATSAPP_SESSION_ID belum diatur di .env.');
        }

        $url = rtrim(config('itrem.whatsapp.url'), '/');
        $apiKey = config('itrem.whatsapp.api_key');
        $call = function (string $action) use ($url, $apiKey) {
            try {
                return Http::withHeaders(filled($apiKey) ? ['x-api-key' => $apiKey] : [])
                    ->connectTimeout(5)
                    ->timeout(60)
                    ->get("{$url}/session/{$action}/".rawurlencode(config('itrem.whatsapp.session')));
            } catch (ConnectionException $e) {
                throw new RuntimeException("API WhatsApp tidak bisa dihubungi ({$url}): {$this->connectionCause($e)}", 0, $e);
            }
        };

        $ensure = function ($response) {
            if (! $response->successful() || $response->json('success') !== true) {
                throw new RuntimeException("API WhatsApp gagal (HTTP {$response->status()}): ".Str::limit((string) ($response->json('error') ?? $response->json('message') ?? $response->body()), 300));
            }
        };

        $response = $call('restart');
        $notFound = $response->successful() && $response->json('message') === 'session_not_found';
        if (! $notFound) {
            $ensure($response);
            $notFound = $this->status()['message'] === 'session_not_found';
        }

        if ($notFound) {
            $ensure($call('start'));
        }

        return $notFound;
    }

    /** Sebab singkat gagal konek dari errno libcurl (handler context Guzzle, atau awalan "cURL error N:" bila context tidak ada). */
    private function connectionCause(ConnectionException $e): string
    {
        $ctx = $e->getPrevious() instanceof TransferException ? $e->getPrevious()->getHandlerContext() : [];
        $raw = (string) ($ctx['error'] ?? $e->getMessage());
        $errno = $ctx['errno'] ?? (preg_match('/^cURL error (\d+):/', $raw, $m) ? (int) $m[1] : null);
        $error = trim(preg_replace(['/^cURL error \d+:\s*/', '/\s*\(see https?:\/\/\S+\).*$/s'], '', $raw));

        return match (true) {
            $errno === 6 => 'host tidak ditemukan',
            $errno === 7 => 'koneksi ditolak / server mati',
            $errno === 28 && ! str_starts_with($error, 'Operation timed out') => 'waktu koneksi habis',
            default => Str::limit($error, 120),
        };
    }
}
