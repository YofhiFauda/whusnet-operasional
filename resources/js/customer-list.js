/**
 * Perilaku List Pelanggan: navigasi keyboard tabel, Modal Quick Hub, modal
 * Ganti Paket / Putus Langganan, Tandai Antrean Isolir, dan realtime badge
 * tab Aktif/Isolir. Pasangan wajib: customers.partials._list_table +
 * _quick_hub_modal, dimuat lewat customers.partials._list_scripts.
 *
 * Kenapa modul Vite, bukan <script> inline lagi (audit Lighthouse List
 * Pelanggan 2026-11-24): dulu ±50 KB kode ini ikut di HTML SETIAP load &
 * setiap navigasi hx-boost — tidak pernah ter-cache browser dan di-parse
 * ulang tiap kali. Sebagai modul ia diunduh sekali, di-cache (nama file
 * ber-hash), dan dieksekusi SEKALI per dokumen.
 *
 * Konsekuensi "sekali per dokumen" (wajib dipahami sebelum mengubah file ini):
 * hx-boost menukar <body> tanpa reload, dan modul yang sudah pernah jalan
 * TIDAK dieksekusi ulang. Jadi semua yang terikat ke DOM halaman (keyboard,
 * listener Echo per Region, konfigurasi dari server) dipasang di `init()`, yang
 * dipanggil loader inline di _list_scripts tiap kali halaman ini tampil.
 * Fungsi yang dipanggil dari atribut `onclick`/`@click` di markup
 * diekspos ke `window` di bagian bawah — dulu otomatis global karena script
 * klasik, sekarang tidak.
 *
 * Nilai dari server (filter status aktif, URL, Region di halaman) dibaca dari
 * atribut data-* #customer-list-config — URL tetap dirender lewat route(),
 * tidak dirakit di sini (ADHOC-20).
 */

let selectedCustomerData = {};
let hubRemainingAmount = 0;

/** @type {{ statusFilter: string, isolirQueueStoreUrl: string|null, statusCountsUrl: string, popIds: Array<number|string> }} */
let config = { statusFilter: '', isolirQueueStoreUrl: null, statusCountsUrl: '', popIds: [] };

/**
 * Pasang modal Quick Hub/Ganti Paket/Putus/Atur Jaringan dari
 * <template id="customer-list-modals-template"> (_quick_hub_modal) saat
 * pertama dibutuhkan — modal yang tak pernah dibuka tidak ikut menggemukkan
 * DOM. Idempoten; no-op di halaman tanpa template itu (mis. Antrean
 * Verifikasi yang memasang modal Atur Jaringan langsung).
 */
function ensureModalsMounted() {
    const template = document.getElementById('customer-list-modals-template');
    if (!template || template.dataset.mounted === '1') return;
    template.dataset.mounted = '1';
    template.parentNode.insertBefore(template.content.cloneNode(true), template);
}

function readConfig(el) {
    if (!el) {
        return { statusFilter: '', isolirQueueStoreUrl: null, statusCountsUrl: '', popIds: [] };
    }
    let popIds = [];
    try {
        popIds = JSON.parse(el.dataset.popIds || '[]');
    } catch (e) {
        popIds = [];
    }
    return {
        statusFilter: el.dataset.statusFilter || '',
        isolirQueueStoreUrl: el.dataset.isolirQueueStoreUrl || null,
        statusCountsUrl: el.dataset.statusCountsUrl || '',
        popIds,
    };
}

/* ── Navigasi keyboard tabel ── */
function bindKeyboardNavigation() {
    const table = document.getElementById('customerTable');
    if (!table) return;

    let activeRow = -1;
    // Baris data ditandai [data-customer-row] — baris "tidak ada data" tidak
    // punya penanda ini, jadi tidak ikut jadi target navigasi.
    const rowEls = () => Array.from(table.querySelectorAll('tbody tr[data-customer-row]'));

    function setActiveRow(i) {
        const rows = rowEls();
        if (!rows.length) return;
        activeRow = Math.min(Math.max(0, i), rows.length - 1);
        rows.forEach(r => r.classList.remove('row-active'));
        const el = rows[activeRow];
        el.classList.add('row-active');
        el.scrollIntoView({ block: 'nearest' });
    }

    // Elemen modal yang BELUM dipasang (masih di <template>) = tertutup.
    // Versi lama `!el?.classList.contains('hidden')` menghasilkan true untuk
    // elemen yang tidak ada — keyboard tabel mati sebelum modal pernah dibuka.
    function isModalOpen(id) {
        const el = document.getElementById(id);
        return !!el && !el.classList.contains('hidden');
    }

    function anyModalOpen() {
        return isModalOpen('actions-modal')
            || isModalOpen('network-modal-wrapper')
            || isModalOpen('package-change-modal-wrapper');
    }

    window.pageListen(document, 'keydown', e => {
        const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName)
                    || document.activeElement.isContentEditable;

        if (e.key === 'Escape') {
            const actionsModal = document.getElementById('actions-modal');
            if (actionsModal && !actionsModal.classList.contains('hidden')) {
                e.preventDefault();
                closeActionsModal();
                return;
            }
            const netModal = document.getElementById('network-modal-wrapper');
            if (netModal && !netModal.classList.contains('hidden')) {
                e.preventDefault();
                closeNetworkAssignmentModal();
                return;
            }
            const pkgModal = document.getElementById('package-change-modal-wrapper');
            if (pkgModal && !pkgModal.classList.contains('hidden')) {
                e.preventDefault();
                closePackageChangeModal();
                return;
            }
        }

        if (e.altKey && e.key.toLowerCase() === 'n') {
            const addLink = document.querySelector('a[href="/customers/create"]');
            if (addLink) { e.preventDefault(); window.location = addLink.href; }
            return;
        }

        if (typing || anyModalOpen()) return;

        const rows = rowEls();
        switch (e.key) {
            case 'ArrowDown':
                e.preventDefault(); setActiveRow(activeRow < 0 ? 0 : activeRow + 1); break;
            case 'ArrowUp':
                e.preventDefault(); setActiveRow(activeRow < 0 ? 0 : activeRow - 1); break;
            case 'Home':
                if (!rows.length) return; e.preventDefault(); setActiveRow(0); break;
            case 'End':
                if (!rows.length) return; e.preventDefault(); setActiveRow(rows.length - 1); break;
            // PageUp/PageDown pindah halaman paginasi. Sudah didokumentasikan
            // di modal Pintasan (layouts/app.blade.php) tapi belum pernah
            // diimplementasikan di halaman ini.
            case 'PageUp': {
                const prev = document.getElementById('paginatePrev');
                if (prev && prev.tagName === 'A' && prev.href) { e.preventDefault(); window.location = prev.href; }
                break;
            }
            case 'PageDown': {
                const next = document.getElementById('paginateNext');
                if (next && next.tagName === 'A' && next.href) { e.preventDefault(); window.location = next.href; }
                break;
            }
            case 'Enter': {
                if (activeRow < 0) return;
                e.preventDefault();
                const actionBtn = rows[activeRow].querySelector('button[onclick^="openActionsModal"]');
                if (actionBtn) actionBtn.click();
                break;
            }
        }
    });
}

// Cuma kelas STATE yang ditukar, bukan className utuh. Menimpa className
// penuh (versi lama) ikut menghapus kelas responsif tab (text-[11px]
// sm:text-xs, sm:px-4, snap-start) — begitu user pindah tab sekali, header
// tab langsung berantakan di layar kecil.
const TAB_ACTIVE_CLASSES = ['font-bold', 'border-sky-600', 'text-sky-600', 'dark:text-sky-400', 'bg-white', 'dark:bg-slate-800'];
const TAB_INACTIVE_CLASSES = ['font-medium', 'border-transparent', 'text-slate-500', 'hover:text-slate-700', 'dark:hover:text-slate-300'];

function switchActionTab(tabName) {
    const tabs = ['profile', 'technical', 'field', 'documents', 'finance'];
    tabs.forEach(t => {
        const btn = document.getElementById(`tab-btn-${t}`);
        const content = document.getElementById(`tab-content-${t}`);
        const isActive = t === tabName;

        if (btn) {
            btn.classList.remove(...(isActive ? TAB_INACTIVE_CLASSES : TAB_ACTIVE_CLASSES));
            btn.classList.add(...(isActive ? TAB_ACTIVE_CLASSES : TAB_INACTIVE_CLASSES));
        }
        if (content) content.classList.toggle('hidden', !isActive);
    });
}

function showModalToast(msg) {
    ensureModalsMounted();
    const toast = document.getElementById('modal-toast');
    const text = document.getElementById('modal-toast-text');
    if (!toast || !text) return;
    text.innerText = msg;
    toast.classList.remove('hidden');
    toast.classList.add('flex');
    setTimeout(() => {
        toast.classList.add('hidden');
        toast.classList.remove('flex');
    }, 3500);
}

/* ── DIHAPUS: Dropdown & link template WA (toggleWaDropdown/
   focusWaTemplates/getWaLink + listener klik-di-luar). Tombol Kirim WA
   sudah dicabut dari footer aksi (restrukturisasi 2026-10, gak kepake) —
   markup wa-dropdown-container/wa-menu-dropdown/btn-wa-* sudah tidak ada,
   fungsi ini jadi dead code. ── */

/* ── DIHAPUS: Helper Form Pembayaran Modal Hub (restrukturisasi tab
   2026-10). Catat bayar sekarang cuma lewat halaman Detail Pelanggan /
   Invoice — Quick Hub cuma baca Ringkasan Tagihan + Riwayat Pembayaran.
   Fungsi hubToggle/Populate/Apply/Set/Refresh* beserta pemanggilnya
   (listener #payment-form, #hub-pay-use-balance) ikut dibuang karena
   elemen target-nya sudah tidak ada di markup. ── */

function updateHubStatusUi(rawStatus) {
    selectedCustomerData.rawStatus = rawStatus;
    const isActive = rawStatus === 'active';
    const isSuspended = rawStatus === 'suspended';

    // Update Modal Status Badge
    const badgeEl = document.getElementById('actions-modal-status-badge');
    if (badgeEl) {
        const statusLabelSpan = badgeEl.querySelector('span:last-child') || badgeEl;
        statusLabelSpan.innerText = isSuspended ? 'ISOLIR' : (isActive ? 'ACTIVE' : rawStatus.toUpperCase());
        if (isActive) {
            badgeEl.className = 'px-2 py-0.5 rounded-full text-[10px] font-semibold border inline-flex items-center gap-1 bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800';
        } else if (isSuspended) {
            badgeEl.className = 'px-2 py-0.5 rounded-full text-[10px] font-semibold border inline-flex items-center gap-1 bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800';
        } else {
            badgeEl.className = 'px-2 py-0.5 rounded-full text-[10px] font-semibold border inline-flex items-center gap-1 bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800';
        }
    }

    // Update Button Top
    const toggleBtn = document.getElementById('btn-hub-toggle-status');
    const toggleBtnText = document.getElementById('btn-hub-toggle-status-text');
    if (toggleBtn && toggleBtnText) {
        toggleBtnText.innerText = isActive ? 'Isolir Layanan' : 'Aktifkan Layanan';
        if (isActive) {
            toggleBtn.className = 'flex-1 min-w-[140px] h-11 px-2.5 rounded-xl border border-amber-200 dark:border-amber-900/40 bg-amber-50/60 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 text-xs font-semibold flex items-center justify-center gap-1.5 hover:bg-amber-100 transition-all btn-interactive touch-target';
        } else {
            toggleBtn.className = 'flex-1 min-w-[140px] h-11 px-2.5 rounded-xl border border-emerald-200 dark:border-emerald-900/40 bg-emerald-50/60 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 text-xs font-semibold flex items-center justify-center gap-1.5 hover:bg-emerald-100 transition-all btn-interactive touch-target';
        }
    }

    // Update Footer Toggle Button
    const footerToggleText = document.getElementById('btn-hub-footer-toggle-text');
    if (footerToggleText) {
        footerToggleText.innerText = isActive ? 'Isolir' : 'Aktifkan';
    }
}

function openActionsModal(button) {
    ensureModalsMounted();
    const modal = document.getElementById('actions-modal');
    if (!modal) return;

    selectedCustomerData = {
        id: button.getAttribute('data-id'),
        code: button.getAttribute('data-code'),
        name: button.getAttribute('data-name'),
        nik: button.getAttribute('data-nik') || '-',
        phone: button.getAttribute('data-phone') || '',
        email: button.getAttribute('data-email') || '-',
        status: button.getAttribute('data-status') || '-',
        rawStatus: button.getAttribute('data-raw-status') || 'active',
        pop: button.getAttribute('data-pop') || '-',
        reg: button.getAttribute('data-reg') || '-',
        package: button.getAttribute('data-package') || '-',
        bandwidth: button.getAttribute('data-bandwidth') || '-',
        price: button.getAttribute('data-price') || '-',
        dueDate: button.getAttribute('data-due-date') || '-',
        address: button.getAttribute('data-address') || '-',
        landmark: button.getAttribute('data-landmark') || '-',
        rtRw: button.getAttribute('data-rt-rw') || '-',
        village: button.getAttribute('data-village') || '-',
        district: button.getAttribute('data-district') || '-',
        city: button.getAttribute('data-city') || '-',
        postalCode: button.getAttribute('data-postal-code') || '-',
        lat: button.getAttribute('data-lat') || '',
        lng: button.getAttribute('data-lng') || '',
        completenessPct: button.getAttribute('data-completeness-pct') || '0',
        completenessStatus: button.getAttribute('data-completeness-status') || 'Draft',
        pppoe: button.getAttribute('data-pppoe') || '-',
        vlan: button.getAttribute('data-vlan') || '-',
        onu: button.getAttribute('data-onu') || '-',
        onuBrand: button.getAttribute('data-onu-brand') || '-',
        router: button.getAttribute('data-router') || '-',
        routerBrand: button.getAttribute('data-router-brand') || '-',
        contract: button.getAttribute('data-contract') || '-',
        distribution: button.getAttribute('data-distribution') || '-',
        paymentInfoUrl: button.getAttribute('data-payment-info-url') || '',
        networkUpdateUrl: button.getAttribute('data-network-update-url') || '',
        networkDataUrl: button.getAttribute('data-network-data-url') || '',
        detailUrl: button.getAttribute('data-detail-url') || '',
        packageUpdateUrl: button.getAttribute('data-package-update-url') || '',
        packagePreviewUrl: button.getAttribute('data-package-preview-url') || '',
        packageRequestUrl: button.getAttribute('data-package-request-url') || '',
        currentPackageId: button.getAttribute('data-current-package-id') || '',
        toggleSuspendUrl: button.getAttribute('data-toggle-suspend-url') || '',
        terminateUrl: button.getAttribute('data-terminate-url') || '',
        canTerminate: button.getAttribute('data-can-terminate') === '1',
        penaltyEligible: button.getAttribute('data-penalty-eligible') === '1',
    };

    const setElemText = (id, txt) => {
        const el = document.getElementById(id);
        if (el) el.innerText = txt;
    };

    // Header & Bindings
    setElemText('actions-modal-title', selectedCustomerData.name);
    setElemText('actions-modal-code', selectedCustomerData.code);
    
    const avatarEl = document.getElementById('actions-modal-avatar');
    if (avatarEl && selectedCustomerData.name) {
        avatarEl.innerText = selectedCustomerData.name.substring(0, 2).toUpperCase();
    }

    updateHubStatusUi(selectedCustomerData.rawStatus);

    const fullLoc = `${selectedCustomerData.pop} (${selectedCustomerData.village})`;
    setElemText('actions-modal-location-text', fullLoc);

    // Maps Link
    const fieldMapsBtn = document.getElementById('btn-field-launch-maps');
    let mapsUrl = '#';
    if (selectedCustomerData.lat && selectedCustomerData.lng) {
        mapsUrl = `https://www.google.com/maps/search/?api=1&query=${selectedCustomerData.lat},${selectedCustomerData.lng}`;
    } else {
        const queryAddr = `${selectedCustomerData.address}, ${selectedCustomerData.village}, ${selectedCustomerData.district}`;
        mapsUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(queryAddr)}`;
    }
    if (fieldMapsBtn) fieldMapsBtn.href = mapsUrl;

    // Pre-fill Static Data
    setElemText('hub-fin-due-date', selectedCustomerData.dueDate);
    setElemText('hub-prof-package', selectedCustomerData.package);
    setElemText('hub-prof-price', selectedCustomerData.price);

    setElemText('hub-tech-pppoe', selectedCustomerData.pppoe);
    document.getElementById('hub-tech-pppoe-warning')?.classList.add('hidden');
    setElemText('hub-tech-vlan', selectedCustomerData.vlan);
    setElemText('hub-tech-bandwidth', selectedCustomerData.bandwidth);
    setElemText('hub-tech-onu', selectedCustomerData.onu);
    setElemText('hub-tech-router', selectedCustomerData.router);
    setElemText('hub-tech-distribution', selectedCustomerData.distribution);
    setElemText('hub-tech-contract', selectedCustomerData.contract);

    setElemText('hub-field-address-full', `${selectedCustomerData.address !== '-' ? selectedCustomerData.address + ', ' : ''}Kel. ${selectedCustomerData.village}, Kec. ${selectedCustomerData.district}`);
    setElemText('hub-field-village', selectedCustomerData.village);
    setElemText('hub-field-district', selectedCustomerData.district);
    setElemText('hub-field-city', selectedCustomerData.city);
    setElemText('hub-field-postal-code', selectedCustomerData.postalCode);
    setElemText('hub-field-coords', (selectedCustomerData.lat && selectedCustomerData.lng) ? `${selectedCustomerData.lat}, ${selectedCustomerData.lng}` : 'Belum Diatur');

    setElemText('hub-prof-fullname', selectedCustomerData.name);
    setElemText('hub-prof-nik', selectedCustomerData.nik);
    setElemText('hub-prof-cid', selectedCustomerData.code);
    setElemText('hub-prof-phone', selectedCustomerData.phone || '-');
    setElemText('hub-prof-email', selectedCustomerData.email || '-');
    setElemText('hub-prof-reg', selectedCustomerData.reg);
    setElemText('hub-prof-completeness-status', selectedCustomerData.completenessStatus);
    setElemText('hub-prof-completeness-bar-text', selectedCustomerData.completenessPct + '%');
    const compBar = document.getElementById('hub-prof-completeness-bar');
    if (compBar) compBar.style.width = selectedCustomerData.completenessPct + '%';

    switchActionTab('profile');
    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');

    setLatestReceipt(null);
    renderHubDocuments(null, null);

    // Fetch Live Payment Info
    loadHubPaymentInfo();
}

function loadHubPaymentInfo() {
    if (!selectedCustomerData.paymentInfoUrl) return;

    const loadingEl = document.getElementById('modal-hub-loading');
    if (loadingEl) loadingEl.classList.remove('hidden');

    fetch(selectedCustomerData.paymentInfoUrl)
        .then(res => res.json())
        .then(data => {
            if (loadingEl) loadingEl.classList.add('hidden');
            const formatRp = (num) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(num);

            hubRemainingAmount = parseFloat(data.remaining_amount) || 0;

            if (data.invoice_id) {
                const elPeriod = document.getElementById('hub-invoice-period-badge');
                if (elPeriod) elPeriod.innerText = `Periode: ${data.billing_period || '-'}`;
                const elDue = document.getElementById('hub-fin-due-date');
                if (elDue) elDue.innerText = data.due_date || selectedCustomerData.dueDate;
                const elArrears = document.getElementById('hub-fin-arrears');
                if (elArrears) elArrears.innerText = data.total_piutang > 0 ? formatRp(data.total_piutang) : 'Rp 0';
                const elTotalPay = document.getElementById('hub-fin-total-pay');
                if (elTotalPay) elTotalPay.innerText = formatRp(hubRemainingAmount);
            } else {
                const elPeriod = document.getElementById('hub-invoice-period-badge');
                if (elPeriod) elPeriod.innerText = 'Tidak Ada Tagihan Aktif';
                const elTotalPay = document.getElementById('hub-fin-total-pay');
                if (elTotalPay) elTotalPay.innerText = 'Rp 0';
                const elArrears = document.getElementById('hub-fin-arrears');
                if (elArrears) elArrears.innerText = 'Rp 0';
            }

            const tbody = document.getElementById('hub-recent-payments-body');
            if (tbody) {
                if (data.recent_payments && data.recent_payments.length > 0) {
                    tbody.innerHTML = data.recent_payments.map(p => `
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors">
                            <td class="py-2.5 px-3 font-mono text-slate-600 dark:text-slate-300">${p.date}</td>
                            <td class="py-2.5 px-3 font-mono font-semibold text-slate-800 dark:text-white">${p.invoice_number}</td>
                            <td class="py-2.5 px-3"><span class="px-2 py-0.5 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 rounded text-[10px] font-semibold border border-slate-200 dark:border-slate-700">${p.method}</span></td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-emerald-600 dark:text-emerald-400">${formatRp(p.amount)}</td>
                            <td class="py-2.5 px-3 text-center">
                                <a href="${p.receipt_url}" target="_blank" class="inline-flex items-center justify-center p-1 rounded text-sky-600 dark:text-sky-400 hover:bg-sky-50 dark:hover:bg-slate-800 transition-colors" title="Cetak Struk Pembayaran Ini">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-5a2 2 0 00-2-2H5a2 2 0 00-2 2v5a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4"/></svg>
                                </a>
                            </td>
                        </tr>
                    `).join('');
                } else {
                    tbody.innerHTML = '<tr><td colspan="5" class="py-4 text-center text-slate-400">Belum ada riwayat pembayaran.</td></tr>';
                }
            }

            setLatestReceipt(data.recent_payments && data.recent_payments.length > 0
                ? data.recent_payments[0].receipt_url
                : null);

            renderHubDocuments(data.documents, data.documents_upload_url);

            if (data.technical) {
                const elPppoe = document.getElementById('hub-tech-pppoe');
                if (elPppoe) elPppoe.innerText = data.technical.pppoe_username || selectedCustomerData.pppoe;
                // Peringatan PPPoE ≠ CID (ADHOC-107 K2) — teks dari server, klien cuma menampilkan.
                const elPppoeWarning = document.getElementById('hub-tech-pppoe-warning');
                if (elPppoeWarning) {
                    elPppoeWarning.innerText = data.technical.pppoe_warning || '';
                    elPppoeWarning.classList.toggle('hidden', !data.technical.pppoe_warning);
                }
                const elVlan = document.getElementById('hub-tech-vlan');
                if (elVlan) elVlan.innerText = data.technical.vlan || selectedCustomerData.vlan;
                const elBw = document.getElementById('hub-tech-bandwidth');
                if (elBw) elBw.innerText = data.technical.bandwidth || selectedCustomerData.bandwidth;
                const elOnu = document.getElementById('hub-tech-onu');
                if (elOnu) elOnu.innerText = data.technical.onu_sn || selectedCustomerData.onu;
                const elRouter = document.getElementById('hub-tech-router');
                if (elRouter) elRouter.innerText = data.technical.router_sn || selectedCustomerData.router;
                const elDist = document.getElementById('hub-tech-distribution');
                if (elDist) elDist.innerText = data.technical.distribution || selectedCustomerData.distribution;
                const elContract = document.getElementById('hub-tech-contract');
                if (elContract) elContract.innerText = data.technical.contract_type || selectedCustomerData.contract;
                const elAttenuation = document.getElementById('hub-tech-attenuation');
                if (elAttenuation) elAttenuation.innerText = data.technical.attenuation || '-';
            }
        })
        .catch(err => {
            console.error(err);
            if (loadingEl) loadingEl.classList.add('hidden');
            setLatestReceipt(null);
        });
}

// URL struk pembayaran terakhir pelanggan yang lagi dibuka di Modal Hub.
let latestReceiptUrl = null;

function setLatestReceipt(url) {
    latestReceiptUrl = url || null;
    const btns = document.querySelectorAll('.btn-print-receipt-action, #btn-print-receipt, #btn-hub-footer-print-receipt');
    btns.forEach(btn => {
        btn.disabled = !latestReceiptUrl;
        btn.title = latestReceiptUrl
            ? 'Cetak struk pembayaran terakhir'
            : 'Belum ada pembayaran yang bisa dicetak';
    });
}

function printLatestReceipt() {
    if (!latestReceiptUrl) {
        showModalToast('Belum ada pembayaran yang bisa dicetak.');
        return;
    }
    window.open(latestReceiptUrl, '_blank');
}

function renderHubDocuments(documents, uploadUrl) {
    document.querySelectorAll('.hub-document-form').forEach(form => {
        form.action = uploadUrl || '';
        form.reset();
    });

    ['rumah'].forEach(type => {
        const doc = documents ? documents[type] : null;
        const badge = document.getElementById(`hub-doc-${type}-badge`);
        const link = document.getElementById(`hub-doc-${type}-link`);
        const empty = document.getElementById(`hub-doc-${type}-empty`);

        if (doc && doc.exists) {
            if (badge) {
                badge.textContent = 'Ada';
                badge.className = 'text-[10px] px-2 py-0.5 rounded bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 font-semibold shrink-0';
            }
            if (link) {
                link.href = doc.url;
                link.classList.remove('hidden');
                link.classList.add('flex');
            }
            if (empty) empty.classList.add('hidden');
        } else {
            if (badge) {
                badge.textContent = 'Belum';
                badge.className = 'text-[10px] px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 font-semibold shrink-0';
            }
            if (link) {
                link.href = '#';
                link.classList.add('hidden');
                link.classList.remove('flex');
            }
            if (empty) empty.classList.remove('hidden');
        }
    });
}

function closeActionsModal() {
    const modal = document.getElementById('actions-modal');
    if (modal) modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

function copyTechInfo() {
    const pppoe = document.getElementById('hub-tech-pppoe')?.innerText || selectedCustomerData.pppoe;
    const vlan = document.getElementById('hub-tech-vlan')?.innerText || selectedCustomerData.vlan;
    const bw = document.getElementById('hub-tech-bandwidth')?.innerText || selectedCustomerData.bandwidth;
    const onu = document.getElementById('hub-tech-onu')?.innerText || selectedCustomerData.onu;
    const devInfo = document.getElementById('hub-tech-router')?.innerText || selectedCustomerData.router;
    const dist = document.getElementById('hub-tech-distribution')?.innerText || selectedCustomerData.distribution;

    const textToCopy = `[DATA TEKNIS PELANGGAN]
Nama: ${selectedCustomerData.name} (${selectedCustomerData.code})
Region: ${selectedCustomerData.pop}
PPPoE: ${pppoe}
VLAN: ${vlan}
Bandwidth: ${bw}
SN Perangkat: ${onu}
Merk/Model/MAC: ${devInfo}
ODP/Distribusi: ${dist}`;

    navigator.clipboard.writeText(textToCopy).then(() => {
        showModalToast('Kredensial teknis berhasil disalin!');
    });
}

function copyPppoeUsername() {
    const pppoe = document.getElementById('hub-tech-pppoe')?.innerText || selectedCustomerData.pppoe;
    if (!pppoe || pppoe === '-') return;
    navigator.clipboard.writeText(pppoe).then(() => {
        showModalToast('Username PPPoE berhasil disalin!');
    });
}

/* ── Fungsi Nyata Suspend / Isolir Layanan Pelanggan ── */
function triggerHubToggleConnection() {
    if (!selectedCustomerData.id) return;
    const isCurrentActive = selectedCustomerData.rawStatus === 'active';
    const isSuspended = selectedCustomerData.rawStatus === 'suspended';

    if (!isCurrentActive && !isSuspended) {
        showModalToast('Layanan hanya dapat diisolir atau diaktifkan untuk pelanggan aktif atau terisolir.');
        return;
    }

    const actionText = isCurrentActive ? 'mengisolir / menonaktifkan' : 'mengaktifkan kembali';

    // window.Dialog — modal konfirmasi standar app (lihat layouts/app.blade.php).
    // Dulu pakai confirm() bawaan browser: gak konsisten sama modal lain di
    // app ini, dan di beberapa kombinasi browser/extension bisa ke-suppress
    // diam-diam sehingga tombol kelihatan "gak ngapa-ngapain".
    window.Dialog.show({
        title: isCurrentActive ? 'Isolir Layanan' : 'Aktifkan Kembali Layanan',
        message: `Apakah Anda yakin ingin ${actionText} koneksi internet untuk pelanggan "${selectedCustomerData.name}"?`,
        icon: 'warning',
        buttons: [
            { text: 'Batal', type: 'secondary', onClick: () => window.Dialog.close() },
            {
                text: isCurrentActive ? 'Ya, Isolir' : 'Ya, Aktifkan',
                type: isCurrentActive ? 'danger' : 'primary',
                onClick: () => {
                    window.Dialog.close();
                    submitHubToggleConnection(isCurrentActive);
                },
            },
        ],
    });
}

function submitHubToggleConnection(isCurrentActive) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || document.querySelector('input[name="_token"]')?.value;
    const btnTop = document.getElementById('btn-hub-toggle-status');
    const btnText = document.getElementById('btn-hub-toggle-status-text');

    if (btnTop) btnTop.disabled = true;
    if (btnText) btnText.innerText = 'Memproses...';

    // Target POST dirender server-side (data-toggle-suspend-url di
    // tombol Aksi) — jangan rakit URL-nya di sini. ADHOC-20 langkah 3.
    fetch(selectedCustomerData.toggleSuspendUrl, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({
            _token: csrfToken,
            note: isCurrentActive ? 'Isolir Layanan dari List Pelanggan' : 'Aktivasi Kembali Layanan dari List Pelanggan'
        })
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            throw new Error(data.message || 'Gagal mengubah status layanan.');
        }
        return data;
    })
    .then(data => {
        // Capture SEBELUM updateHubStatusUi menimpa rawStatus — delta
        // badge butuh status LAMA & BARU (docs/plan/rancangan-list-isolir.md §3.3).
        const oldStatus = selectedCustomerData.rawStatus;
        updateHubStatusUi(data.raw_status);
        showModalToast(data.message || 'Status layanan berhasil diperbarui.');

        // Update status badge di tabel list utama secara realtime jika elemennya ada
        const tableRows = document.querySelectorAll(`button[data-id="${selectedCustomerData.id}"]`);
        tableRows.forEach(btn => {
            btn.setAttribute('data-raw-status', data.raw_status);
            btn.setAttribute('data-status', data.status_label);
            const tr = btn.closest('tr');
            if (tr) {
                const statusTd = tr.querySelector('td:nth-last-child(2)');
                if (statusTd) {
                    const isNowActive = data.raw_status === 'active';
                    const isNowSuspended = data.raw_status === 'suspended';
                    statusTd.innerHTML = `
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border ${isNowActive ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800' : (isNowSuspended ? 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800' : 'bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800')}">
                            <span class="w-1.5 h-1.5 rounded-full ${isNowActive ? 'bg-emerald-500 animate-pulse-glow' : (isNowSuspended ? 'bg-amber-500' : 'bg-rose-500')} mr-1.5"></span>
                            <span>${data.status_label}</span>
                        </span>
                    `;
                }
            }
        });

        // Aksi sendiri: badge tab Aktif/Isolir + strip statistik dihitung
        // LANGSUNG dari delta (tahu persis apa yang berubah, gak perlu
        // nunggu round-trip Reverb) — ini perbaikan utama ADHOC yang
        // diminta user (badge gak nambah, baris gak hilang dari tab Isolir).
        bumpCustomerStatusBadges(oldStatus, data.raw_status);
        removeCustomerRowIfMismatch(selectedCustomerData.id, data.raw_status);
    })
    .catch(err => {
        console.error(err);
        showModalToast(err.message || 'Terjadi kesalahan sistem.');
        updateHubStatusUi(selectedCustomerData.rawStatus);
    })
    .finally(() => {
        if (btnTop) btnTop.disabled = false;
    });
}

/* ── Realtime badge tab Aktif/Isolir + hapus baris ──
   docs/plan/rancangan-list-isolir.md §3.3. Dua pemicu:
   1. Aksi SENDIRI (toggle isolir di atas) — delta diketahui pasti, jadi
      badge dihitung LANGSUNG tanpa fetch (lihat bumpCustomerStatusBadges).
   2. Aksi user LAIN di Region yang sama, lewat Reverb
      (App\Events\CustomerVerificationStatusChanged, channel
      `customers-list.{popId}`) — delta TIDAK diketahui (payload cuma
      customer_id + status baru), jadi badge diambil ulang dari server
      lewat refreshCustomerStatusCounts() (scope-aware, authoritative). */
function setCustomerStatusCountEl(id, count) {
    document.querySelectorAll(`[data-customer-status-count="${id}"]`).forEach(el => {
        el.textContent = Number(count).toLocaleString('id-ID');
    });
}

function applyCustomerStatusCounts(active, suspended) {
    setCustomerStatusCountEl('active', active);
    setCustomerStatusCountEl('suspended', suspended);
}

function bumpCustomerStatusBadges(oldStatus, newStatus) {
    if (oldStatus === newStatus) return;

    const read = (id) => {
        const el = document.querySelector(`[data-customer-status-count="${id}"]`);
        return el ? (parseInt(el.textContent.replace(/\D/g, ''), 10) || 0) : 0;
    };

    let active = read('active');
    let suspended = read('suspended');

    if (oldStatus === 'active') active = Math.max(0, active - 1);
    if (oldStatus === 'suspended') suspended = Math.max(0, suspended - 1);
    if (newStatus === 'active') active += 1;
    if (newStatus === 'suspended') suspended += 1;

    applyCustomerStatusCounts(active, suspended);
}

let customerStatusCountsTimer = null;
function refreshCustomerStatusCounts() {
    clearTimeout(customerStatusCountsTimer);
    customerStatusCountsTimer = setTimeout(async () => {
        try {
            const res = await fetch(config.statusCountsUrl, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) return;
            const data = await res.json();
            applyCustomerStatusCounts(data.active, data.suspended);
        } catch (e) {
            // Gagal jaringan ⇒ biarkan angka lama; event berikutnya atau
            // navigasi ulang akan mengoreksi.
        }
    }, 300);
}

// Hapus baris pelanggan dari tabel kalau status barunya TIDAK LAGI cocok
// filter tab yang sedang dibuka (?status=active / ?status=suspended).
// Tab "Semua" (config.statusFilter === '') tidak pernah menghapus baris
// — active & suspended dua-duanya tetap tampil di sana.
function removeCustomerRowIfMismatch(customerId, newStatus) {
    if (config.statusFilter === '' || config.statusFilter === newStatus) {
        return;
    }

    document.querySelectorAll(`button[data-id="${customerId}"]`).forEach(btn => {
        btn.closest('tr[data-customer-row]')?.remove();
    });
}


function bindRealtime() {
    if (typeof window.Echo === 'undefined' || !window.Echo) {
        return;
    }

    // Region yang kelihatan di HALAMAN INI (bukan seluruh scope user) — sama
    // persis keterbatasannya dengan invoices/index.blade.php: pelanggan
    // yang berubah di Region yang TIDAK tampil di halaman saat ini tidak
    // memicu refresh baris (badge tetap kena, itu scope-aware sendiri di
    // server). Baris baru "muncul masuk" ke tab lewat aksi user lain juga
    // di luar cakupan — sama seperti baris cicilan baru di invoices,
    // perlu buka ulang/filter ulang.
    const popIds = config.popIds;
    popIds.forEach(function (popId) {
        window.pageEcho('customers-list.' + popId, document.getElementById('customerTable') || document.body)
            .listen('.CustomerVerificationStatusChanged', function (payload) {
                refreshCustomerStatusCounts();
                removeCustomerRowIfMismatch(payload.customer_id, payload.status);
            });
    });
}

function triggerDetail() {
    if (!selectedCustomerData.detailUrl) return;
    window.location.href = selectedCustomerData.detailUrl;
}

/* ── Tandai Antrean Isolir (docs/plan/rancangan-list-isolir.md) ──
   Fetch/JSON, BUKAN form tradisional — dialog ini dipanggil dari List
   Pelanggan (halaman List), bukan halaman Antrean sendiri, jadi
   back()->withErrors() bakal nutup modal & nampilin List kosong tanpa
   pesan error (lihat aturan 3-pola aksi baru di CLAUDE.md). Pola identik
   triggerHubToggleConnection di atas. */
function triggerMarkIsolirQueue() {
    if (!selectedCustomerData.id || !config.isolirQueueStoreUrl) return;

    const fieldId = 'isolir-queue-note';
    const errorId = fieldId + '-error';

    const doSubmit = () => {
        const input = document.getElementById(fieldId);
        const note = (input?.value || '').trim();

        if (note === '') {
            document.getElementById(errorId)?.classList.remove('hidden');
            input?.focus();
            return;
        }

        window.Dialog.close();
        submitMarkIsolirQueue(note);
    };

    window.Dialog.show({
        title: 'Tandai Antrean Isolir',
        icon: 'warning',
        contentHtml: `
            <p class="mb-3">Tandai pelanggan "${selectedCustomerData.name}" masuk Antrean Isolir. Catatan/alasan wajib diisi:</p>
            <textarea id="${fieldId}" rows="3" maxlength="500"
                placeholder="Contoh: Menunggak 2 bulan, sudah diingatkan lewat telepon."
                class="w-full text-sm rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-2.5 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 transition-all"></textarea>
            <span id="${errorId}" class="hidden text-xs text-rose-600 font-semibold">Catatan wajib diisi.</span>
        `,
        buttons: [
            { text: 'Batal', type: 'secondary', onClick: () => window.Dialog.close() },
            { text: 'Tandai', type: 'primary', onClick: () => doSubmit() },
        ],
    });

    setTimeout(() => document.getElementById(fieldId)?.focus(), 50);
}

function submitMarkIsolirQueue(note) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

    fetch(config.isolirQueueStoreUrl, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken,
        },
        body: JSON.stringify({ customer_id: selectedCustomerData.id, note: note }),
    })
        .then(async (res) => {
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                throw new Error(data.message || 'Gagal menandai pelanggan.');
            }
            return data;
        })
        .then((data) => {
            showModalToast(data.message || 'Pelanggan ditandai masuk Antrean Isolir.');
        })
        .catch((err) => {
            showModalToast(err.message || 'Terjadi kesalahan sistem.');
        });
}

// Jembatan Modal Hub → Modal Atur Jaringan.
function triggerNetworkAssignmentFromHub() {
    if (!selectedCustomerData || !selectedCustomerData.networkUpdateUrl) return;
    const updateUrl = selectedCustomerData.networkUpdateUrl;
    const dataUrl = selectedCustomerData.networkDataUrl;
    closeActionsModal();
    openNetworkAssignmentModal(updateUrl, dataUrl);
}

// Jembatan Modal Hub → Modal Ganti Paket. Data (paket/harga aktif) sudah
// ada di selectedCustomerData (dari data-* baris tabel), jadi tidak perlu
// fetch ulang seperti Atur Jaringan.
function triggerPackageChangeFromHub() {
    if (!selectedCustomerData || !selectedCustomerData.packageUpdateUrl) return;
    closeActionsModal();
    openPackageChangeModal(
        selectedCustomerData.packageUpdateUrl,
        selectedCustomerData.packagePreviewUrl,
        selectedCustomerData.currentPackageId,
        selectedCustomerData.package,
        selectedCustomerData.price,
        selectedCustomerData.name
    );
}

// Quick Hub → halaman Ajukan Request Upgrade/Downgrade ke NOC. URL dari
// data-package-request-url (server-side, kosong kalau pelanggan belum punya
// layanan) — jangan rakit path dari id di sini (ADHOC-20).
function triggerPackageRequestFromHub() {
    if (!selectedCustomerData || !selectedCustomerData.packageRequestUrl) {
        alert('Pelanggan belum punya layanan aktif — belum ada paket untuk di-upgrade/downgrade.');
        return;
    }
    window.location.href = selectedCustomerData.packageRequestUrl;
}

/* ── Modal Ganti Paket Internet ──
   @param {string} updateUrl PUT target (customers.package.update), dirender
   server-side lewat data-package-update-url di tombol pemanggil. JANGAN
   merakit path dari id pelanggan di sini — ADHOC-20 langkah 3.
   @param {string} previewUrl GET view-only (customers.package.preview),
   dirender server-side sama seperti updateUrl — dipakai loadPackagePreview()
   tiap dropdown paket berubah, nunjukin breakdown "Prorate Paket Lama +
   Prorate Paket Baru" (Skema-downgrade-dan-upgrade.md) sebelum submit. */
function openPackageChangeModal(updateUrl, previewUrl, currentPackageId, currentPackageLabel, currentPriceLabel, customerName) {
    ensureModalsMounted();
    const wrapper = document.getElementById('package-change-modal-wrapper');
    const form = document.getElementById('package-change-form');
    const select = document.getElementById('pkg-select');
    const nameEl = document.getElementById('pkg-customer-name');
    const currentPackageEl = document.getElementById('pkg-current-package');
    const currentPriceEl = document.getElementById('pkg-current-price');

    if (!wrapper || !form) return;
    if (!updateUrl) {
        if (window.Toast) {
            window.Toast.error('Aksi Gagal', 'Target penyimpanan paket tidak dikenal. Muat ulang halaman.');
        }

        return;
    }

    form.action = updateUrl;
    form.dataset.previewUrl = previewUrl || '';
    if (select) {
        select.value = currentPackageId || '';
        // Set value lewat JS tidak memicu `change` — tanpa event ini kartu
        // x-package-summary menampilkan paket pelanggan yang dibuka sebelumnya.
        // Sengaja BUKAN `change`: itu memicu loadPackagePreview() untuk paket
        // yang belum diganti.
        select.dispatchEvent(new Event('package:sync'));
    }
    // Kategori dikosongkan tiap buka — jangan bawa pilihan pelanggan sebelumnya.
    const categorySelect = document.getElementById('pkg-category');
    if (categorySelect) categorySelect.value = '';
    if (nameEl) nameEl.textContent = customerName || '-';
    if (currentPackageEl) currentPackageEl.textContent = currentPackageLabel || '-';
    if (currentPriceEl) currentPriceEl.textContent = currentPriceLabel || '-';

    resetPackagePreview();

    wrapper.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}

function closePackageChangeModal() {
    const wrapper = document.getElementById('package-change-modal-wrapper');
    if (wrapper) wrapper.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
    resetPackagePreview();
}

function formatRupiahPkg(value) {
    if (value === null || value === undefined) return '-';
    return 'Rp ' + Number(value).toLocaleString('id-ID', { maximumFractionDigits: 0 });
}

function resetPackagePreview() {
    const toggle = document.getElementById('pkg-preview-toggle');
    const detail = document.getElementById('pkg-preview-detail');
    const status = document.getElementById('pkg-preview-status');
    if (toggle) toggle.classList.add('hidden');
    if (detail) { detail.classList.add('hidden'); detail.innerHTML = ''; }
    if (status) status.textContent = '';
}

/* Dipanggil @change dari #pkg-select. Fetch GET view-only, render
   breakdown prorate ke #pkg-preview-detail. Gagal diam-diam kalau
   previewUrl belum sempat terisi (modal belum selesai dibuka). */
function loadPackagePreview() {
    const form = document.getElementById('package-change-form');
    const select = document.getElementById('pkg-select');
    const toggle = document.getElementById('pkg-preview-toggle');
    const detail = document.getElementById('pkg-preview-detail');
    const status = document.getElementById('pkg-preview-status');
    if (!form || !select) return;

    const previewUrl = form.dataset.previewUrl;
    resetPackagePreview();

    if (!previewUrl || !select.value) return;

    if (status) status.textContent = 'Menghitung rincian tagihan…';
    if (toggle) toggle.classList.remove('hidden');

    fetch(previewUrl + '?internet_package_id=' + encodeURIComponent(select.value), {
        headers: { Accept: 'application/json' },
    })
        .then((res) => res.json().catch(() => ({})).then((data) => {
            // 422 = ganti paket diblok (mis. tagihan Upgrade Paket belum lunas)
            // — tampilkan alasan dari server, bukan pesan generik.
            if (!res.ok) throw new Error(data.error || 'Gagal memuat rincian tagihan.');
            return data;
        }))
        .then((data) => {
            if (status) status.textContent = 'Lihat rincian tagihan periode ini';
            if (detail) {
                detail.innerHTML = renderPackagePreview(data);
            }
        })
        .catch((err) => {
            if (status) status.textContent = 'Rincian tidak bisa dihitung';
            if (detail) {
                detail.innerHTML = '<p class="text-rose-600 dark:text-rose-400">' + escapeHtmlPkg(err.message) + '</p>';
                detail.classList.remove('hidden');
            }
        });
}

function togglePackagePreviewDetail() {
    const detail = document.getElementById('pkg-preview-detail');
    if (detail) detail.classList.toggle('hidden');
}

function escapeHtmlPkg(value) {
    const div = document.createElement('div');
    div.textContent = String(value ?? '');
    return div.innerHTML;
}

/* Tagihan bulan depan yang sudah terbit (ADHOC-346) — sebulan penuh paket
   baru. Lunas → selisih masuk tagihan Upgrade Paket / deposit; belum lunas →
   dihitung ulang. Sama dengan blok Alpine di customers/show.blade.php. */
function renderAdvancePeriodsPkg(data) {
    const periods = (data && data.advance_periods) || [];
    if (!periods.length) return '';

    const muted = 'text-slate-500 dark:text-slate-400';
    let html = '<div class="border-t border-sky-200 dark:border-sky-900/50 pt-1.5 mt-1.5 space-y-1.5">' +
        '<p class="font-bold text-slate-900 dark:text-white">Tagihan bulan depan yang sudah terbit (sebulan penuh paket baru):</p>';

    periods.forEach((period) => {
        let effect;
        if (period.is_prepaid) {
            if (period.sisa_tagih > 0) effect = '+ ' + formatRupiahPkg(period.sisa_tagih) + ' (Upgrade Paket)';
            else if (period.deposit_baru > 0) effect = formatRupiahPkg(period.deposit_baru) + ' → deposit';
            else effect = 'tidak berubah';
        } else {
            effect = formatRupiahPkg(period.total_tagihan) + ' → ' + formatRupiahPkg(period.total_baru);
        }

        html += '<div class="flex items-center justify-between gap-2">' +
            '<span>' + escapeHtmlPkg(period.billing_period) + ' · <span class="font-mono">' + escapeHtmlPkg(period.invoice_number) + '</span>' +
            (period.is_prepaid ? ' (lunas)' : ' (belum lunas)') + '</span>' +
            '<span class="font-mono shrink-0">' + effect + '</span>' +
            '</div>';
    });

    if (data.surcharge_total > 0) {
        html += '<div class="flex items-center justify-between gap-2 border-t border-sky-200 dark:border-sky-900/50 pt-1 mt-1 font-bold text-sky-700 dark:text-sky-300">' +
            '<span>Total tagihan "Upgrade Paket" (semua periode)</span>' +
            '<span class="font-mono shrink-0">' + formatRupiahPkg(data.surcharge_total) + '</span>' +
            '</div>';
    }

    return html + '<p class="' + muted + '">Tagihan yang sudah lunas tidak diubah; yang belum lunas dihitung ulang ke harga paket baru.</p></div>';
}

function renderPackagePreview(data) {
    if (!data || !data.has_current_invoice) {
        return '<p>Belum ada tagihan periode ini — harga baru langsung berlaku penuh mulai tagihan periode berikutnya, tanpa prorate.</p>' +
            renderAdvancePeriodsPkg(data);
    }

    let rows = (data.segments || []).map((segment) => (
        '<div class="flex items-center justify-between gap-2">' +
        '<span>' + escapeHtmlPkg(segment.package_name) + ' — ' + escapeHtmlPkg(segment.days) + ' hari</span>' +
        '<span class="font-mono shrink-0">' + formatRupiahPkg(segment.amount) + '</span>' +
        '</div>'
    )).join('');

    const line = (label, value, extraClass = '') => (
        '<div class="flex items-center justify-between gap-2 ' + extraClass + '">' +
        '<span>' + label + '</span>' +
        '<span class="font-mono shrink-0">' + value + '</span>' +
        '</div>'
    );
    const divider = 'border-t border-sky-200 dark:border-sky-900/50 pt-1 mt-1';
    const muted = 'text-slate-500 dark:text-slate-400';

    let body = line('Total biaya paket periode ini', formatRupiahPkg(data.subtotal_paket), divider + ' font-bold');

    if (data.is_prepaid) {
        // Prabayar (tagihan periode ini lunas): tagihan itu tidak disentuh.
        // Tampilkan porsi paket yang sudah dibayar supaya asal selisihnya jelas:
        // total paket baru − sudah dibayar = tagihan Upgrade Paket (TAG) / deposit.
        body += line('Sudah dibayar untuk paket periode ini', '− ' + formatRupiahPkg(data.paket_sudah_dibayar));
        if (data.deposit_baru > 0) {
            body += line('Kelebihan → jadi deposit', formatRupiahPkg(data.deposit_baru), divider + ' font-bold text-emerald-600 dark:text-emerald-400');
            body += '<p class="' + muted + '">Saldo memotong tagihan berikutnya. Tidak ada tagihan baru.</p>';
        } else if (data.sisa_tagih > 0) {
            body += line('Selisih upgrade (tagihan baru)', formatRupiahPkg(data.sisa_tagih), divider + ' font-bold text-sky-700 dark:text-sky-300');
            body += '<p class="' + muted + '">Terbit sebagai tagihan "Upgrade Paket" bernomor TAG-….</p>';
        } else {
            body += line('Selisih', formatRupiahPkg(0), divider + ' font-bold');
        }
        body += '<p class="' + muted + '">Tagihan <span class="font-mono">' + escapeHtmlPkg(data.invoice_number) + '</span> sudah lunas dan tidak diubah.</p>';
    } else {
        // Pascabayar: tagihan periode ini dihitung ulang di tempat. Uang yang
        // sudah masuk menutup tagihan utuh (paket + biaya aktivasi), jadi
        // pengurangnya dari total tagihan, bukan dari total paket.
        if (data.one_time_fees > 0) {
            body += line('Biaya aktivasi (sekali bayar, tidak berubah)', formatRupiahPkg(data.one_time_fees), muted);
            body += line('Total tagihan periode ini', formatRupiahPkg(data.total_invoice_periode), divider + ' font-bold');
        }
        if (data.previously_paid > 0) {
            body += line('Sudah dibayar (tagihan ' + escapeHtmlPkg(data.invoice_number) + ')', '− ' + formatRupiahPkg(data.previously_paid));
        }
        if (data.deposit_baru > 0) {
            body += line('Kelebihan → jadi deposit', formatRupiahPkg(data.deposit_baru), divider + ' font-bold text-emerald-600 dark:text-emerald-400');
        } else {
            body += line('Sisa yang harus dibayar', formatRupiahPkg(data.sisa_tagih), divider + ' font-bold');
        }
        body += '<p class="' + muted + '">Tagihan <span class="font-mono">' + escapeHtmlPkg(data.invoice_number) + '</span> belum lunas — nominalnya dihitung ulang.</p>';
    }

    if (data.is_prepaid && data.one_time_fees > 0) {
        body += line('Biaya aktivasi (sudah lunas, tidak ditagih ulang)', formatRupiahPkg(data.one_time_fees), muted);
    }

    return (
        '<p class="font-bold text-slate-900 dark:text-white">Tagihan periode ' + escapeHtmlPkg(data.billing_period) + ' (prorate ganti paket):</p>' +
        rows +
        body +
        renderAdvancePeriodsPkg(data)
    );
}

function triggerEdit() {
    window.location.href = '/customers/' + selectedCustomerData.id + '/edit';
}

// Jembatan Modal Hub → Modal Request Putus Langganan. Dulu cuma redirect
// ke panel inline di halaman Detail (`#terminate`) — sekarang modal
// sendiri, tapi SUBMIT-nya AJAX (bukan form POST biasa) persis alasan di
// _termination_modal.blade.php: form POST+referer di atas List bikin
// validasi gagal nutup modal tanpa pesan error nyantol (ADHOC-20).
function triggerTerminate() {
    if (!selectedCustomerData.canTerminate) {
        showModalToast('Request Putus Langganan hanya untuk pelanggan aktif/terisolir yang sudah punya layanan.');
        return;
    }
    closeActionsModal();
    openTerminationModal();
}

function openTerminationModal() {
    ensureModalsMounted();
    const wrapper = document.getElementById('termination-modal-wrapper');
    const form = document.getElementById('termination-form');
    const select = document.getElementById('terminate-reason-select');
    const nameEl = document.getElementById('terminate-customer-name');
    const errBox = document.getElementById('termination-modal-errors');
    if (!wrapper || !form || !selectedCustomerData.terminateUrl) return;

    form.action = selectedCustomerData.terminateUrl;
    if (select) select.value = '';
    if (nameEl) nameEl.textContent = selectedCustomerData.name || '-';
    if (errBox) { errBox.classList.add('hidden'); errBox.innerHTML = ''; }

    const penaltyWrapper = document.getElementById('terminate-penalty-wrapper');
    const penaltyInput = document.getElementById('terminate-penalty-input');
    const freeNote = document.getElementById('terminate-penalty-free-note');
    if (selectedCustomerData.penaltyEligible) {
        penaltyWrapper?.classList.remove('hidden');
        freeNote?.classList.add('hidden');
        if (penaltyInput) penaltyInput.value = 0;
    } else {
        penaltyWrapper?.classList.add('hidden');
        freeNote?.classList.remove('hidden');
    }
    window.formatInputRupiah && window.formatInputRupiah();

    wrapper.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}

function closeTerminationModal() {
    const wrapper = document.getElementById('termination-modal-wrapper');
    if (wrapper) wrapper.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

function onTerminationReasonChange() {
    if (!selectedCustomerData.penaltyEligible) return;
    const select = document.getElementById('terminate-reason-select');
    const input = document.getElementById('terminate-penalty-input');
    const opt = select?.selectedOptions[0];
    if (input && opt && opt.dataset.default !== undefined) {
        input.value = opt.dataset.default;
        window.formatInputRupiah && window.formatInputRupiah();
    }
}

function submitTerminationModal(event) {
    event.preventDefault();
    window.Dialog.show({
        title: 'Konfirmasi Putus Langganan',
        message: `Yakin memutuskan langganan pelanggan "${selectedCustomerData.name}"? Layanan akan dihentikan permanen dan tidak bisa diaktifkan lagi lewat toggle Isolir.`,
        icon: 'error',
        buttons: [
            { text: 'Batal', type: 'secondary', onClick: () => window.Dialog.close() },
            {
                text: 'Ya, Putuskan', type: 'danger', onClick: () => {
                    window.Dialog.close();
                    doSubmitTermination();
                },
            },
        ],
    });
}

function renderTerminationErrors(errors) {
    const errBox = document.getElementById('termination-modal-errors');
    if (!errBox) return;
    const messages = Object.values(errors || {}).flat();
    if (!messages.length) { errBox.classList.add('hidden'); errBox.innerHTML = ''; return; }
    errBox.innerHTML = messages.map((m) => `<p>${m}</p>`).join('');
    errBox.classList.remove('hidden');
}

function doSubmitTermination() {
    const form = document.getElementById('termination-form');
    const btn = document.getElementById('terminate-submit-btn');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || document.querySelector('input[name="_token"]')?.value;
    if (!form) return;

    // Submit programatik (bukan `form.submit()`/event submit asli) — event
    // `submit` listener global yang biasa melucuti masking `[data-rupiah]`
    // (lihat layouts/app.blade.php) tidak terpicu di sini, jadi dipanggil
    // manual sebelum FormData dibaca. Tanpa ini server terima "500.000"
    // bukan "500000".
    window.Rupiah && window.Rupiah.normalisasiForm(form);

    const formData = new FormData(form);
    if (btn) btn.disabled = true;

    fetch(form.action, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken,
        },
        body: formData,
    })
        .then(async (res) => {
            const data = await res.json().catch(() => ({}));
            if (res.status === 422 && data.errors) {
                renderTerminationErrors(data.errors);
                throw null;
            }
            if (!res.ok) {
                throw new Error(data.message || 'Gagal memutuskan langganan.');
            }
            return data;
        })
        .then((data) => {
            closeTerminationModal();
            if (window.Toast) window.Toast.success('Berhasil', data.message || 'Layanan pelanggan berhasil dihentikan.');
            window.location.reload();
        })
        .catch((err) => {
            if (err === null) return;
            console.error(err);
            if (window.Toast) window.Toast.error('Gagal', err.message || 'Terjadi kesalahan sistem.');
        })
        .finally(() => {
            if (btn) btn.disabled = false;
        });
}

/**
 * Dipanggil loader inline tiap kali halaman List Pelanggan tampil (full load
 * maupun navigasi hx-boost). Modal ditutup state-nya oleh markup baru, jadi
 * cukup reset data pelanggan terpilih.
 */
function init(configEl) {
    config = readConfig(configEl);
    selectedCustomerData = {};
    hubRemainingAmount = 0;
    latestReceiptUrl = null;
    bindKeyboardNavigation();
    bindRealtime();
}

Object.assign(window, {
    // Dipanggil openNetworkAssignmentModal() (partial inline
    // _network_assignment_js, dipakai bersama Antrean Verifikasi).
    ensureCustomerListModals: ensureModalsMounted,
    switchActionTab,
    showModalToast,
    updateHubStatusUi,
    openActionsModal,
    loadHubPaymentInfo,
    setLatestReceipt,
    printLatestReceipt,
    renderHubDocuments,
    closeActionsModal,
    copyTechInfo,
    copyPppoeUsername,
    triggerHubToggleConnection,
    submitHubToggleConnection,
    setCustomerStatusCountEl,
    applyCustomerStatusCounts,
    bumpCustomerStatusBadges,
    refreshCustomerStatusCounts,
    removeCustomerRowIfMismatch,
    triggerDetail,
    triggerMarkIsolirQueue,
    submitMarkIsolirQueue,
    triggerNetworkAssignmentFromHub,
    triggerPackageChangeFromHub,
    triggerPackageRequestFromHub,
    openPackageChangeModal,
    closePackageChangeModal,
    formatRupiahPkg,
    resetPackagePreview,
    loadPackagePreview,
    togglePackagePreviewDetail,
    escapeHtmlPkg,
    renderPackagePreview,
    triggerEdit,
    triggerTerminate,
    openTerminationModal,
    closeTerminationModal,
    onTerminationReasonChange,
    submitTerminationModal,
    renderTerminationErrors,
    doSubmitTermination,
});

window.CustomerList = { init };
window.dispatchEvent(new Event('customer-list:ready'));
