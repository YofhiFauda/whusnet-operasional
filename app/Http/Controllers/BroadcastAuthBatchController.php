<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Otorisasi banyak channel Echo dalam satu request.
 *
 * Kenapa ada: layout mendengarkan 4 jenis channel badge (registrasi,
 * customers-list, invoices, isolation-cases) untuk TIAP Region yang boleh
 * dilihat user + lonceng notifikasi. pusher-js meminta auth per channel, jadi
 * owner dengan 8 Region menembak 33× `POST /broadcasting/auth` tiap load halaman
 * — 33 request PHP penuh (session, auth, middleware) cuma untuk tanda tangan
 * HMAC (audit Lighthouse List Pelanggan 2026-11-24). Klien
 * (resources/js/broadcast-auth-batch.js) menampung permintaan auth dalam satu
 * tick lalu mengirimnya ke sini sekaligus.
 *
 * ATURAN: endpoint ini TIDAK boleh punya logika izin sendiri. Tiap channel
 * diteruskan ke `Broadcast::auth()` — jalur yang sama dengan
 * `/broadcasting/auth` — sehingga callback `routes/channels.php` tetap jadi
 * satu-satunya sumber "siapa boleh dengar channel apa". Channel yang ditolak
 * cuma membuat entri itu 403; channel lain tetap diotorisasi.
 */
class BroadcastAuthBatchController extends Controller
{
    /**
     * Batas atas channel per request — jauh di atas kebutuhan nyata
     * (±5 jenis channel × jumlah Region), cuma penjaga input ekstrem.
     */
    public const MAX_CHANNELS = 200;

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'socket_id' => ['required', 'string', 'max:100'],
            'channel_names' => ['required', 'array', 'min:1', 'max:'.self::MAX_CHANNELS],
            'channel_names.*' => ['required', 'string', 'max:200', 'distinct'],
        ]);

        $channels = [];

        foreach ($validated['channel_names'] as $channelName) {
            $channels[$channelName] = $this->authorizeChannel($request, $validated['socket_id'], $channelName);
        }

        return response()->json(['channels' => $channels]);
    }

    /**
     * @return array{status: int, auth?: string, channel_data?: string, shared_secret?: string}
     */
    private function authorizeChannel(Request $request, string $socketId, string $channelName): array
    {
        // Salinan request dengan input milik SATU channel. clone, bukan
        // duplicate(): user resolver (dibaca broadcaster lewat $request->user())
        // ikut. setJson() wajib — Laravel men-cache body JSON di properti
        // $json yang ikut ter-clone, jadi tanpa ini broadcaster tetap membaca
        // body batch asli (channel_names) dan channel_name-nya kosong.
        $single = clone $request;
        $single->setJson(new InputBag([
            'socket_id' => $socketId,
            'channel_name' => $channelName,
        ]));
        $single->request = new InputBag([
            'socket_id' => $socketId,
            'channel_name' => $channelName,
        ]);

        try {
            $response = Broadcast::auth($single);
        } catch (AccessDeniedHttpException) {
            return ['status' => 403];
        }

        if (! is_array($response) || ! isset($response['auth'])) {
            return ['status' => 403];
        }

        return ['status' => 200] + array_intersect_key($response, array_flip(['auth', 'channel_data', 'shared_secret']));
    }
}
