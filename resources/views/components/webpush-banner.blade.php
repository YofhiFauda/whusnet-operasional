<script>
// Popup "aktifkan notifikasi" — tampil SEKALI (localStorage per-device, bukan
// per-user/server) di halaman pertama setelah login, lewat window.Dialog
// (global, components/dialog.blade.php) biar gak kejebak scroll/posisi kayak
// versi banner inline sebelumnya. Beda sama toggle di Profil: itu bisa
// aktif/nonaktif berkali-kali, ini cuma nawarin SEKALI. ADHOC-288.
(function () {
    // Kunci localStorage disertain user ID — device bisa dipakai gantian
    // antar akun (mis. superadmin logout, teknisi login di browser sama).
    // PushManager browser cuma satu per origin, jadi kalau kunci gak
    // di-scope per-user, user kedua yang login bakal kebaca "udah dismiss/
    // aktif" padahal itu keputusan/subscription punya user SEBELUMNYA.
    var dismissKey = 'webpush_banner_dismissed_{{ auth()->id() }}';

    // Isi popup dirakit tanpa newline: body Dialog pakai `whitespace-pre-line`,
    // jadi indentasi/baris baru di string HTML bakal ikut tampil sebagai jarak
    // kosong. Bagian "Langkah berikutnya" sengaja ada — prompt izin bawaan
    // browser muncul SETELAH klik "Aktifkan", dan kalau user kaget lalu klik
    // Block, izin terkunci permanen (cuma bisa dibuka lewat pengaturan situs).
    // Sengaja ringkas (keputusan user 2026-11-26): popup yang muncul tanpa
    // diminta cuma dibaca sekilas — makin panjang, makin cepat "Nanti Saja".
    function webpushPromptHtml() {
        return '<div class="flex flex-col items-center text-center">'
            + '<span class="flex h-14 w-14 items-center justify-center rounded-full bg-sky-500/10 text-sky-600 ring-8 ring-sky-500/5 dark:text-sky-400">'
            + '<svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>'
            + '</span>'
            + '<p class="mt-4 text-base font-semibold text-text-main">Jangan sampai ketinggalan tiket prioritas &amp; jadwal task.</p>'
            + '</div>'
            + '<div class="mt-4 flex items-start gap-2.5 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2.5 text-xs text-text-main">'
            + '<svg class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>'
            + '<span>Setelah klik <b>Aktifkan</b>, browser akan bertanya izin, lalu pilih <b>Izinkan / Allow</b>.</span>'
            + '</div>';
    }

    function maybeShowWebpushPrompt() {
        if (localStorage.getItem(dismissKey) === '1') {
            return;
        }

        if (!window.WebPush || !window.WebPush.isSupported() || !window.Dialog) {
            return;
        }

        if (Notification.permission === 'denied') {
            // Browser gak akan munculin prompt izin lagi kalau udah ditolak —
            // nawarin di sini percuma. Arahkan ke Profil, bukan dipaksa di sini.
            localStorage.setItem(dismissKey, '1');
            return;
        }

        window.WebPush.isEnabledForCurrentUser().then(function (enabled) {
            if (enabled) {
                // Udah subscribe (mis. lewat Profil) — gak perlu nawarin lagi.
                localStorage.setItem(dismissKey, '1');
                return;
            }

            window.Dialog.show({
                title: 'Aktifkan Notifikasi Perangkat',
                contentHtml: webpushPromptHtml(),
                // Tombol X di header Dialog manggil Dialog.close() langsung,
                // gak lewat onClick "Nanti Saja" — tanpa ini nutup lewat X gak
                // ninggalin tanda dan popup nongol lagi di tiap halaman. X =
                // "Nanti Saja" (keputusan user 2026-11-15); aktifkan ulang
                // tetap bisa dari Profil.
                onClose: function () {
                    localStorage.setItem(dismissKey, '1');
                },
                buttons: [
                    {
                        text: 'Nanti Saja',
                        type: 'secondary',
                        onClick: function () {
                            localStorage.setItem(dismissKey, '1');
                            window.Dialog.close();
                        },
                    },
                    {
                        text: 'Aktifkan Sekarang',
                        type: 'primary',
                        onClick: function (e, dialog) {
                            window.WebPush.subscribe()
                                .then(function () {
                                    localStorage.setItem(dismissKey, '1');
                                    window.Dialog.close();
                                    if (window.Toast) {
                                        window.Toast.success('Notifikasi Perangkat', 'Notifikasi perangkat berhasil diaktifkan.');
                                    }
                                })
                                .catch(function (err) {
                                    // Gagal pun ditandai "sudah ditawari": tanpa ini popup
                                    // muncul lagi di TIAP halaman dan user ketemu error yang
                                    // sama berulang-ulang. Coba ulang tetap bisa dari Profil.
                                    localStorage.setItem(dismissKey, '1');
                                    window.Dialog.close();
                                    if (window.Toast) {
                                        window.Toast.error('Notifikasi Perangkat', (err.message || 'Gagal mengaktifkan notifikasi.') + ' Anda bisa mencoba lagi dari halaman Profil.');
                                    }
                                });
                        },
                    },
                ],
            });
        }).catch(function () {});
    }

    // Tunggu sebentar biar app.js (window.WebPush/window.Dialog/window.Toast)
    // sempat selesai ter-register dulu sebelum dicek — pola sama kayak retry
    // window.Echo di notification-dropdown.blade.php.
    setTimeout(maybeShowWebpushPrompt, 800);
})();
</script>
