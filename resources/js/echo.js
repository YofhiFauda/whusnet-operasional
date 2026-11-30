import Echo from 'laravel-echo';
import { shouldUseCurrentReverbHost } from './reverb-host';
// window.pageEcho — listener per halaman yang lepas sendiri saat navigasi
// boost. Diimpor SEBELUM `echo:ready` didispatch supaya listener echo:ready
// di view sudah bisa memanggilnya.
import './page-echo';

import { createBatchChannelAuthorizer } from './broadcast-auth-batch';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

// URL batch auth datang dari route() di layout (bukan dirakit di sini).
// Halaman tanpa meta ini (login, welcome) tetap pakai authorizer bawaan
// pusher-js satu-request-per-channel lewat authEndpoint di bawah.
const batchAuthUrl = document.querySelector('meta[name="broadcast-auth-batch-url"]')?.getAttribute('content');
const batchAuthOptions = batchAuthUrl
    ? {
        channelAuthorization: {
            customHandler: createBatchChannelAuthorizer({
                endpoint: batchAuthUrl,
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            }),
        },
    }
    : {};

const isSecure = window.location.protocol === 'https:';
const currentHost = window.location.hostname;
const currentPort = window.location.port || (isSecure ? 443 : 80);

// Gunakan hostname aktif jika berjalan di Cloudflare Tunnel (yang URL-nya dinamis) atau localhost
const configuredHost = (import.meta.env.VITE_REVERB_HOST || '').replace(/^https?:\/\/|^https?\/\//, '');
const useDynamicHost = shouldUseCurrentReverbHost(configuredHost, currentHost);

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: useDynamicHost ? currentHost : configuredHost,
    wsPort: useDynamicHost ? currentPort : (import.meta.env.VITE_REVERB_PORT ?? 80),
    wssPort: useDynamicHost ? currentPort : (import.meta.env.VITE_REVERB_PORT ?? 443),
    forceTLS: useDynamicHost ? isSecure : ((import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https'),
    enabledTransports: ['ws', 'wss'],
    // Gunakan window.location.origin agar selalu menunjuk ke host yang SAMA
    // dengan halaman ini — tidak bergantung pada APP_URL di .env atau meta tag.
    // Ini mencegah cross-origin auth request yang bisa memblokir cookie.
    authEndpoint: window.location.origin + '/broadcasting/auth',
    auth: {
        headers: {
            'X-CSRF-TOKEN': csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
        },
    },
    withCredentials: true,
    ...batchAuthOptions,
});

// Sinyal untuk kode yang butuh window.Echo tapi bisa jalan lebih dulu
// (mis. Alpine init() di halaman dashboard) — dengarkan event ini alih-alih
// polling/menunggu dengan setTimeout.
window.dispatchEvent(new CustomEvent('echo:ready'));

// Handle modern browser Back-Forward Cache (bfcache) to prevent websocket errors and keep connection alive
window.addEventListener('pageshow', (event) => {
    if (event.persisted && window.Echo && window.Echo.connector && window.Echo.connector.pusher) {
        window.Echo.connector.pusher.connect();
    }
});

window.addEventListener('pagehide', () => {
    if (window.Echo && window.Echo.connector && window.Echo.connector.pusher) {
        window.Echo.connector.pusher.disconnect();
    }
});
