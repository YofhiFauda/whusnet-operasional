/**
 * Authorizer channel pusher-js yang MENGGABUNG permintaan auth.
 *
 * Kenapa: pusher-js meminta auth satu request per private channel. Layout
 * berlangganan 4 jenis channel badge × tiap Region + lonceng notifikasi, jadi
 * owner dengan 8 Region menembak 33× POST /broadcasting/auth tiap load halaman
 * (audit Lighthouse List Pelanggan 2026-11-24). Semua subscribe itu terjadi
 * di tick yang sama begitu socket tersambung — authorizer ini menampungnya
 * lalu mengirim SATU POST ke /broadcasting/auth/batch
 * (BroadcastAuthBatchController), yang tetap mengotorisasi tiap channel lewat
 * routes/channels.php.
 *
 * Kontrak callback = kontrak `channelAuthorization.customHandler` pusher-js:
 * callback(null, {auth, channel_data?, shared_secret?}) kalau lolos,
 * callback(Error, null) kalau ditolak/gagal — pusher-js lalu memancarkan
 * `pusher:subscription_error`, sama seperti authorizer bawaannya.
 *
 * @param {{
 *   endpoint: string,
 *   headers?: Record<string, string>,
 *   fetchImpl?: typeof fetch,
 *   schedule?: (fn: () => void) => void,
 * }} options
 */
export function createBatchChannelAuthorizer({ endpoint, headers = {}, fetchImpl, schedule }) {
    const doFetch = fetchImpl || ((...args) => fetch(...args));
    // setTimeout 0, bukan microtask: pusher-js men-subscribe channel yang
    // tertunda di handler `connected` satu per satu (sinkron), dan listener
    // yang ditambahkan script halaman sesudahnya juga masih di task yang
    // sama — satu macrotask cukup untuk menampung semuanya.
    const later = schedule || ((fn) => setTimeout(fn, 0));
    let queue = [];
    let scheduled = false;

    function authError(message, status) {
        const error = new Error(message);
        error.status = status;
        return error;
    }

    async function sendBatch(socketId, items) {
        try {
            const response = await doFetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    ...headers,
                },
                body: JSON.stringify({
                    socket_id: socketId,
                    channel_names: items.map((item) => item.channelName),
                }),
            });

            if (!response.ok) {
                items.forEach((item) => item.callback(authError('Batch auth gagal (HTTP ' + response.status + ')', response.status), null));
                return;
            }

            const { channels = {} } = await response.json();
            items.forEach((item) => {
                const result = channels[item.channelName];
                if (result && result.status === 200 && result.auth) {
                    const data = { auth: result.auth };
                    if (result.channel_data !== undefined) data.channel_data = result.channel_data;
                    if (result.shared_secret !== undefined) data.shared_secret = result.shared_secret;
                    item.callback(null, data);
                } else {
                    const status = result ? result.status : 403;
                    item.callback(authError('Akses channel ' + item.channelName + ' ditolak', status), null);
                }
            });
        } catch (e) {
            items.forEach((item) => item.callback(authError('Batch auth gagal: ' + (e && e.message ? e.message : e), 0), null));
        }
    }

    function flush() {
        scheduled = false;
        const pending = queue;
        queue = [];

        // Satu socket_id per batch. Biasanya cuma satu; berbeda kalau socket
        // tersambung ulang di tengah antrean — kelompokkan supaya tanda tangan
        // tidak dibuat untuk socket yang salah.
        const bySocket = new Map();
        pending.forEach((item) => {
            if (!bySocket.has(item.socketId)) bySocket.set(item.socketId, []);
            bySocket.get(item.socketId).push(item);
        });
        bySocket.forEach((items, socketId) => sendBatch(socketId, items));
    }

    return function authorize({ socketId, channelName }, callback) {
        queue.push({ socketId, channelName, callback });
        if (!scheduled) {
            scheduled = true;
            later(flush);
        }
    };
}
