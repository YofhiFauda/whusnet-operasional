{{-- Modal Tambah Group Paket. Dipakai di master/paket/create & edit —
     pasangan `_category_modal`: group paket sekarang master `package_groups`
     per kategori, dan admin bisa nambah group baru tanpa keluar dari form
     paket yang sedang diisi.

     SENGAJA submit lewat fetch (JSON), alasannya sama dengan modal kategori:
     form paket di baliknya bisa sudah setengah diisi (ADHOC-20 lesson). --}}
<div id="package-group-modal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-[2px] flex items-center justify-center p-4 hidden">
    <div class="bg-white dark:bg-slate-900 rounded-xl shadow-2xl border border-slate-200/80 dark:border-slate-800 w-full max-w-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">Tambah Group Paket</h3>
            <button type="button" onclick="closePackageGroupModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="p-5 space-y-3">
            <div id="pg-error" class="hidden text-xs text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-950/80 border border-red-200 dark:border-red-800 rounded-md px-3 py-2"></div>

            <div>
                <p class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5">Kategori</p>
                <p id="pg-category-label" class="text-sm text-slate-800 dark:text-slate-200"></p>
            </div>

            <div>
                <label for="pg-name" class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5">Nama Group <span class="text-rose-500">*</span></label>
                <input type="text" id="pg-name" maxlength="150" placeholder="mis. Reguler Broadband Home Internet Only"
                       class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-md text-sm bg-white dark:bg-slate-800">
            </div>
        </div>

        <div class="px-5 py-4 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
            <button type="button" onclick="closePackageGroupModal()"
                    class="px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-md hover:bg-slate-50 dark:hover:bg-slate-700/50 cursor-pointer">
                Batal
            </button>
            <button type="button" id="pg-submit-btn" onclick="submitPackageGroupModal()"
                    class="px-4 py-2 text-xs font-semibold text-white bg-sky-600 dark:bg-sky-500 rounded-md hover:bg-sky-700 cursor-pointer">
                Simpan Group
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
    // URL POST dibaca dari tombol pembuka (data-store-url), bukan dirakit di
    // sini — aturan "target aksi dirender server-side" (ADHOC-20).
    let pgStoreUrl = null;
    let pgCategory = null;

    function openPackageGroupModal(storeUrl, category) {
        pgStoreUrl = storeUrl || null;
        pgCategory = category || null;
        document.getElementById('pg-category-label').textContent = pgCategory || '-';
        document.getElementById('package-group-modal').classList.remove('hidden');
        document.getElementById('pg-error').classList.add('hidden');
        document.getElementById('pg-name').value = '';
        document.getElementById('pg-name').focus();
    }

    function closePackageGroupModal() {
        document.getElementById('package-group-modal').classList.add('hidden');
    }

    function submitPackageGroupModal() {
        const name = document.getElementById('pg-name').value.trim();
        const errorBox = document.getElementById('pg-error');
        const submitBtn = document.getElementById('pg-submit-btn');
        errorBox.classList.add('hidden');

        const fail = (message) => {
            errorBox.textContent = message;
            errorBox.classList.remove('hidden');
        };

        if (!pgCategory) {
            return fail('Pilih kategori dulu sebelum menambah group.');
        }
        if (!name) {
            return fail('Nama group wajib diisi.');
        }
        if (!pgStoreUrl) {
            return fail('URL simpan group tidak tersedia. Muat ulang halaman.');
        }

        submitBtn.disabled = true;
        submitBtn.textContent = 'Menyimpan...';

        fetch(pgStoreUrl, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Content-Type': 'application/json',
                'Accept': 'application/json',
            },
            body: JSON.stringify({ category: pgCategory, name }),
        })
        .then(async (res) => {
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const errors = data.errors || {};
                const message = (errors.name && errors.name[0])
                    || (errors.category && errors.category[0])
                    || data.message
                    || 'Gagal menyimpan group.';
                throw new Error(message);
            }
            return data;
        })
        .then((group) => {
            // Komponen Alpine dropdown group di form paket yang menyisipkan
            // opsi baru & memilihnya (listener `package-group-created`).
            document.dispatchEvent(new CustomEvent('package-group-created', { detail: group }));
            closePackageGroupModal();
        })
        .catch((err) => fail(err.message))
        .finally(() => {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Simpan Group';
        });
    }
</script>
@endpush
