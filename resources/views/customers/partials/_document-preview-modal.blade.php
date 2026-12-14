{{-- Modal pratinjau dokumen & foto lapangan (gambar & PDF) — satu modal untuk
     semua kartu di tab Dokumen & Berkas, Survey, dan Pemasangan, diisi
     openDocumentPreview(). Dipisah jadi partial karena tab Pemasangan juga
     dirender di customers.fieldwork (halaman teknisi) — tanpa modal di sana
     klik foto diam saja. SENGAJA tanpa gerbang izin upload: pratinjau = izin
     lihat, bukan izin upload. Fungsi JS tidak bergantung pada openModal()
     milik customers.show supaya bisa dipakai di halaman mana pun. --}}
<div id="document-preview-modal" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-3 sm:p-6 hidden" onclick="if (event.target === this) closeDocumentPreview()">
    <div class="bg-white dark:bg-slate-900 rounded-xl shadow-xl w-full max-w-4xl h-[85vh] flex flex-col overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3">
            <h3 id="document-preview-title" class="text-sm font-bold text-slate-900 dark:text-slate-100 truncate">Pratinjau Dokumen</h3>
            <div class="flex items-center gap-2 shrink-0">
                <a id="document-preview-open" href="#" target="_blank" rel="noopener" class="px-3 py-1.5 text-xs font-semibold text-sky-600 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg">Buka di tab baru ↗</a>
                <button type="button" onclick="closeDocumentPreview()" aria-label="Tutup" class="p-1.5 text-slate-500 dark:text-slate-400 hover:text-slate-700 cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        </div>
        <div id="document-preview-body" class="flex-1 min-h-0 bg-slate-100 dark:bg-slate-950 flex items-center justify-center"></div>
    </div>
</div>

<script>
    // URL datang dari data-url yang dirender server (route
    // customers.documents.show — cek permission + Region scope — atau
    // foto_publik() untuk foto lapangan), klien tidak merakit path sendiri.
    // Elemen dibangun lewat DOM, bukan innerHTML, supaya judul tidak pernah
    // ditafsirkan sebagai HTML.
    function openDocumentPreview(trigger) {
        const url = trigger.dataset.url;
        const body = document.getElementById('document-preview-body');
        body.replaceChildren();

        if (trigger.dataset.image === '1') {
            const img = document.createElement('img');
            img.src = url;
            img.alt = trigger.dataset.title;
            img.className = 'max-h-full max-w-full object-contain';
            body.appendChild(img);
        } else {
            const viewer = document.createElement('object');
            viewer.data = url;
            viewer.type = 'application/pdf';
            viewer.className = 'w-full h-full';
            const fallback = document.createElement('p');
            fallback.className = 'p-6 text-xs text-slate-500 text-center';
            fallback.textContent = 'Browser ini tidak bisa menampilkan PDF langsung — gunakan "Buka di tab baru".';
            viewer.appendChild(fallback);
            body.appendChild(viewer);
        }

        document.getElementById('document-preview-title').textContent = trigger.dataset.title;
        document.getElementById('document-preview-open').href = url;
        document.getElementById('document-preview-modal').classList.remove('hidden');
    }

    function closeDocumentPreview() {
        document.getElementById('document-preview-body').replaceChildren();
        document.getElementById('document-preview-modal')?.classList.add('hidden');
    }
</script>
