<div class="space-y-6">
    <!-- Header Summary -->
    <div class="border border-slate-200 dark:border-slate-700 rounded-xl p-5 bg-slate-50/70 dark:bg-slate-900/40 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-lg bg-sky-100 text-sky-600 flex items-center justify-center font-bold text-sm">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">List Riwayat Perbaruan Data Pelanggan</h3>
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1.5">
                Setiap perubahan data (seperti update paket internet, informasi kontak, alamat, atau perangkat) dicatat secara terperinci mencakup nilai sebelum dan sesudah, pelaku pembaruan, serta waktu kejadian.
            </p>
        </div>

        @php
            $activationDate = $customer->customerService?->activation_date ? \Carbon\Carbon::parse($customer->customerService->activation_date) : null;
        @endphp

        @if($activationDate)
        <div class="bg-sky-50/10 border border-sky-500/20 rounded-xl px-3.5 py-2.5 text-right shrink-0">
            <span class="block text-[11px] font-bold text-sky-500">Tanggal Aktivasi Layanan</span>
            <span class="text-xs font-bold text-sky-400">{{ \App\Support\IndonesianDate::date($activationDate) }}</span>
            <span class="block text-[11px] text-sky-500 mt-0.5 font-medium">Perubahan setelah tanggal ini berstatus Pasca Aktivasi</span>
        </div>
        @elseif($customer->status === 'active')
        <div class="bg-emerald-50/10 border border-emerald-500/20 rounded-xl px-3.5 py-2.5 text-right shrink-0">
            <span class="block text-[11px] font-bold text-emerald-500">Status Layanan</span>
            <span class="text-xs font-bold text-emerald-500">Aktif Beroperasi</span>
        </div>
        @endif
    </div>

    @php
        // Master reference tables for human-readable resolving
        $packageMap = \App\Models\InternetPackage::pluck('name', 'id')->toArray();
        $popMap = \App\Models\Pop::pluck('name', 'id')->toArray();
        $cityMap = \App\Models\City::pluck('name', 'id')->toArray();
        $districtMap = \App\Models\District::pluck('name', 'id')->toArray();
        $villageMap = \App\Models\Village::pluck('name', 'id')->toArray();
        // Kolom pelanggan yang menunjuk akun user (ID Sales, Agent referral —
        // rancangan-satu-master-agent.md) ditampilkan sebagai nama, bukan ID.
        // Hanya id yang muncul di riwayat pelanggan ini yang dimuat — bukan
        // seluruh tabel users seperti peta master di atas.
        $userFields = ['sales_user_id', 'referral_agent_user_id'];
        $userIds = collect($auditLogs ?? [])
            ->flatMap(fn ($log) => collect($userFields)->flatMap(fn ($field) => [($log->old_values ?? [])[$field] ?? null, ($log->new_values ?? [])[$field] ?? null]))
            ->filter()->unique()->values();
        $userNameMap = $userIds->isEmpty() ? [] : \App\Models\User::whereKey($userIds)->pluck('name', 'id')->toArray();

        // Field label dictionary
        $fieldDictionary = [
            'full_name' => 'Nama Lengkap Pelanggan',
            'identity_number' => 'No. Identitas (KTP/SIM)',
            'gender' => 'Jenis Kelamin',
            'phone' => 'No. Telepon / WhatsApp',
            'primary_phone' => 'No. Telepon Utama',
            'alternative_phone' => 'No. Telepon Alternatif',
            'email' => 'Alamat Email',
            'customer_code' => 'Kode Pelanggan / ID Req',
            'cid' => 'Customer ID (CID)',
            'status' => 'Status Pelanggan',
            'customer_status' => 'Status Pelanggan',
            'registration_date' => 'Tanggal Registrasi',
            'address' => 'Alamat Rumah / Jalan',
            'full_address' => 'Alamat Lengkap',
            'rt' => 'RT',
            'rw' => 'RW',
            'postal_code' => 'Kode Pos',
            'pop_id' => 'Region Area',
            'distribution_id' => 'ODP / Distribusi Area',
            'city_id' => 'Kota / Kabupaten',
            'district_id' => 'Kecamatan',
            'village_id' => 'Desa / Kelurahan',
            'latitude' => 'Koordinat Latitude',
            'longitude' => 'Koordinat Longitude',
            'internet_package_id' => 'Paket Internet',
            'package_name_snapshot' => 'Nama Paket Layanan',
            'monthly_price' => 'Biaya Bulanan',
            'discount' => 'Potongan Diskon',
            'discount_amount' => 'Nominal Diskon',
            'ppn' => 'PPN (%)',
            'tax_percent' => 'Pajak PPN (%)',
            'other_fee' => 'Biaya Tambahan Lainnya',
            'total_monthly_bill' => 'Total Tagihan Bulanan',
            'contract_period_months' => 'Masa Kontrak (Bulan)',
            'download_speed_mbps' => 'Kecepatan Download',
            'upload_speed_mbps' => 'Kecepatan Upload',
            'activation_date' => 'Tanggal Aktivasi Layanan',
            'due_date' => 'Tanggal Jatuh Tempo',
            'billing_cycle' => 'Siklus Tagihan Bulanan',
            'service_status' => 'Status Aktif Layanan',
            'billing_status' => 'Status Tagihan / Billing',
            'ont_sn' => 'Serial Number (SN) ONT/Modem',
            'ont_serial_number' => 'Serial Number (SN) ONT/Modem',
            'ont_mac_address' => 'MAC Address ONT/Modem',
            'ip_address' => 'IP Address / Static IP',
            'odp_code' => 'Kode ODP / Kotak Distribusi',
            'odp_port' => 'Port ODP',
            'olt_code' => 'Kode OLT / Perangkat Pusat',
            'vlan_id' => 'VLAN ID Network',
            'modem_sn' => 'Serial Number Router',
            'router_type' => 'Tipe Perangkat Router',
            'sales_code' => 'Kode Sales',
            'sales_user_id' => 'ID Sales',
            'agent_code' => 'Kode Agent / Mitra',
            'referral_agent_user_id' => 'Agent (Referral)',
            'referral_customer_code' => 'Kode Referral Pelanggan',
            'note' => 'Catatan Tambahan',
            'notes' => 'Catatan Tambahan',
            'pending_initial_invoice' => 'Rincian Tagihan Awal (Menunggu Verifikasi BD)',
            'data_completeness_status' => 'Kelengkapan Data',
            'activation_time' => 'Jam Aktivasi',
            'activated_by_name' => 'Diaktifkan Oleh',
            'activated_by_user_id' => 'Diaktifkan Oleh (ID Pengguna)',
            'contract_type' => 'Jenis Kontrak',
            'prorate_amount' => 'Biaya Prorata',
            'extra_installation_fee' => 'Biaya Pemasangan',
            'extra_cable_fee' => 'Biaya Kabel Tambahan',
            'extra_pole_fee' => 'Biaya Tiang Tambahan',
        ];

        $rupiahText = fn ($amount) => 'Rp '.number_format((float) $amount, 0, ',', '.');

        // Snapshot `customers.pending_initial_invoice` (hasil
        // InitialInvoiceService::calculate(), dititipkan sampai BD menyetujui)
        // dulu dirender json_encode mentah — {"billing":{"prorate_amount":…}}.
        // Disusun jadi kalimat rincian biaya yang bisa dibaca CS/admin.
        $formatPendingInvoice = function (array $value) use ($rupiahText) {
            $billing = $value['billing'] ?? [];
            if ($billing === []) {
                return '- (Kosong)';
            }

            $parts = [];
            if ((float) ($billing['prorate_amount'] ?? 0) > 0) {
                $days = isset($billing['prorate_days'], $billing['days_in_month'])
                    ? " ({$billing['prorate_days']} dari {$billing['days_in_month']} hari)"
                    : '';
                $parts[] = 'Langganan prorata'.$days.' '.$rupiahText($billing['prorate_amount']);
            }
            foreach ([
                'extra_installation_fee' => 'Biaya pemasangan',
                'extra_cable_fee' => 'Kabel tambahan',
                'extra_pole_fee' => 'Tiang tambahan',
                'other_fee' => 'Materai / biaya lain',
            ] as $billingKey => $billingLabel) {
                if ((float) ($billing[$billingKey] ?? 0) > 0) {
                    $parts[] = $billingLabel.' '.$rupiahText($billing[$billingKey]);
                }
            }
            if ((float) ($billing['modem_sale_amount'] ?? 0) > 0) {
                $parts[] = ($billing['modem_sale_description'] ?? 'Pembelian modem').' '.$rupiahText($billing['modem_sale_amount']);
            }
            if ((float) ($billing['discount'] ?? 0) > 0) {
                $parts[] = 'Diskon −'.$rupiahText($billing['discount']);
            }
            if ((float) ($billing['ppn_amount'] ?? 0) > 0) {
                $parts[] = 'PPN '.$rupiahText($billing['ppn_amount']);
            }

            $total = 'Total '.$rupiahText($billing['total_amount'] ?? 0);
            $issueDate = ! empty($value['issue_date'])
                ? ' · Tanggal aktivasi '.\App\Support\IndonesianDate::date(\Carbon\Carbon::parse($value['issue_date']))
                : '';

            return implode(' · ', $parts).($parts ? ' · ' : '').$total.$issueDate;
        };

        // Ignored system fields
        $ignoredFields = ['id', 'customer_id', 'created_at', 'updated_at', 'updated_by', 'remember_token', 'password'];

        $formatValue = function($key, $value) use ($packageMap, $popMap, $cityMap, $districtMap, $villageMap, $userFields, $userNameMap, $formatPendingInvoice) {
            if (is_null($value) || $value === '') return '- (Kosong)';
            if (is_bool($value)) return $value ? 'Ya' : 'Tidak';
            if ($key === 'pending_initial_invoice' && is_array($value)) return $formatPendingInvoice($value);
            // Array lain: pasangan "Label: nilai", bukan JSON mentah.
            if (is_array($value)) {
                return collect($value)
                    ->map(fn ($item, $itemKey) => ucwords(str_replace('_', ' ', (string) $itemKey)).': '.(is_scalar($item) ? $item : json_encode($item, JSON_UNESCAPED_UNICODE)))
                    ->implode(' · ');
            }

            if ($key === 'internet_package_id') return $packageMap[$value] ?? "ID #$value";
            if ($key === 'pop_id') return $popMap[$value] ?? "ID #$value";
            if ($key === 'city_id') return $cityMap[$value] ?? "ID #$value";
            if ($key === 'district_id') return $districtMap[$value] ?? "ID #$value";
            if ($key === 'village_id') return $villageMap[$value] ?? "ID #$value";
            if (in_array($key, $userFields, true)) return $userNameMap[$value] ?? "ID #$value";

            if ($key === 'contract_type') {
                return match ($value) { 'beli' => 'Beli Putus', 'sewa' => 'Sewa', default => (string) $value };
            }

            if (in_array($key, ['monthly_price', 'discount', 'discount_amount', 'other_fee', 'total_monthly_bill', 'prorate_amount', 'extra_installation_fee', 'extra_cable_fee', 'extra_pole_fee'])) {
                if (is_numeric($value)) {
                    return 'Rp ' . number_format((float)$value, 0, ',', '.');
                }
            }

            if (in_array($key, ['download_speed_mbps', 'upload_speed_mbps'])) {
                if (is_numeric($value)) return $value . ' Mbps';
            }

            if (in_array($key, ['status', 'customer_status', 'service_status'])) {
                return match(strtolower((string)$value)) {
                    'active', 'aktif' => 'Aktif (Beroperasi)',
                    'suspended', 'isolir' => 'Terisolir / Suspend',
                    'terminated', 'berhenti' => 'Terminated (Putus Langganan)',
                    'waiting_survey', 'survey' => 'Menunggu Survey',
                    'waiting_installation', 'menunggu_pemasangan' => 'Menunggu Pemasangan',
                    'registered', 'calon_pelanggan' => 'Calon Pelanggan / Terdaftar',
                    default => ucfirst((string)$value)
                };
            }

            return (string)$value;
        };

        // Determine category of change
        $determineCategory = function($changedKeys) {
            $packageKeys = ['internet_package_id', 'package_name_snapshot', 'monthly_price', 'discount_amount', 'tax_percent', 'other_fee', 'total_monthly_bill', 'download_speed_mbps', 'upload_speed_mbps'];
            $techKeys = ['ont_sn', 'ont_serial_number', 'ip_address', 'odp_code', 'olt_code', 'vlan_id', 'modem_sn', 'router_type'];
            $contactKeys = ['full_name', 'phone', 'primary_phone', 'alternative_phone', 'email', 'identity_number'];
            $addressKeys = ['address', 'full_address', 'rt', 'rw', 'postal_code', 'city_id', 'district_id', 'village_id', 'pop_id', 'latitude', 'longitude'];
            $statusKeys = ['status', 'customer_status', 'service_status', 'billing_status'];

            $hasPackage = count(array_intersect($changedKeys, $packageKeys)) > 0;
            $hasTech = count(array_intersect($changedKeys, $techKeys)) > 0;
            $hasContact = count(array_intersect($changedKeys, $contactKeys)) > 0;
            $hasAddress = count(array_intersect($changedKeys, $addressKeys)) > 0;
            $hasStatus = count(array_intersect($changedKeys, $statusKeys)) > 0;

            if ($hasPackage) {
                return ['label' => 'Perbaruan Paket Layanan & Biaya', 'icon' => '📦', 'badge_class' => 'bg-sky-50/10 text-sky-500 border-sky-500/20'];
            }
            if ($hasTech) {
                return ['label' => 'Perbaruan Perangkat & Teknis Jaringan', 'icon' => '🔧', 'badge_class' => 'bg-teal-50/10 text-teal-500 border-teal-500/20'];
            }
            if ($hasContact || $hasAddress) {
                return ['label' => 'Perbaruan Profil & Alamat Pelanggan', 'icon' => '👤', 'badge_class' => 'bg-blue-50/10 text-blue-500 border-blue-500/20'];
            }
            if ($hasStatus) {
                return ['label' => 'Perbaruan Status Pelanggan', 'icon' => '🔄', 'badge_class' => 'bg-emerald-50/10 text-emerald-500 border-emerald-500/20'];
            }
            return ['label' => 'Perbaruan Data Pelanggan', 'icon' => '📝', 'badge_class' => 'bg-purple-50/10 text-purple-500 border-purple-500/20'];
        };

        // Group updates by (timestamp_minute + user_id) so simultaneous edits merge cleanly
        $groupedUpdates = [];
        $creationLog = null;

        foreach ($auditLogs as $alog) {
            if ($alog->action === 'create') {
                if (!$creationLog || ($alog->created_at && $alog->created_at->lt($creationLog['created_at']))) {
                    // Pelanggan hasil migrasi legacy: audit log 'create' selalu
                    // nyatet waktu & aktor SAAT IMPORT dijalankan (wall clock +
                    // admin yang jalanin command), bukan kapan/siapa yang
                    // beneran mendaftarkan pelanggan itu di sistem lama.
                    // registered_by_name cuma keisi lewat jalur migrasi, jadi
                    // aman dipakai sebagai penanda "ini data legacy".
                    if ($customer->registered_by_name) {
                        $creationLog = [
                            'user_name' => $customer->registered_by_name,
                            'user_role' => 'Data Migrasi Legacy',
                            'created_at' => $customer->registration_date ? \Carbon\Carbon::parse($customer->registration_date) : ($alog->created_at ?: $customer->created_at),
                        ];
                    } else {
                        $creationLog = [
                            'user_name' => $alog->user ? $alog->user->name : 'Petugas Registrasi',
                            'user_role' => $alog->user ? ($alog->user->role?->name ?? 'Petugas') : 'System',
                            'created_at' => $alog->created_at ?: $customer->created_at,
                        ];
                    }
                }
                continue;
            }

            if ($alog->action !== 'update') continue;

            $oldValues = $alog->old_values ?? [];
            $newValues = $alog->new_values ?? [];

            // Extract real changed keys
            $changedItems = [];
            foreach ($newValues as $k => $newVal) {
                if (in_array($k, $ignoredFields)) continue;
                $oldVal = $oldValues[$k] ?? null;

                // Compare formatted string to ignore loose type differences
                $formattedOld = $formatValue($k, $oldVal);
                $formattedNew = $formatValue($k, $newVal);

                if ($formattedOld !== $formattedNew) {
                    $label = $fieldDictionary[$k] ?? ucwords(str_replace('_', ' ', $k));
                    $changedItems[$label] = [
                        'key' => $k,
                        'label' => $label,
                        'old' => $formattedOld,
                        'new' => $formattedNew,
                    ];
                }
            }

            if (empty($changedItems)) continue;

            $timeGroup = $alog->created_at ? $alog->created_at->format('Y-m-d H:i') : 'Unknown';
            $userId = $alog->user_id ?: 'system';
            $groupKey = $timeGroup . '_' . $userId;

            $isPostActivation = false;
            if ($activationDate && $alog->created_at && $alog->created_at->gte($activationDate)) {
                $isPostActivation = true;
            } elseif (!$activationDate && in_array($customer->status, ['active', 'suspended', 'terminated'])) {
                $isPostActivation = true;
            }

            if (!isset($groupedUpdates[$groupKey])) {
                $groupedUpdates[$groupKey] = [
                    'group_key' => $groupKey,
                    'created_at' => $alog->created_at,
                    'user_name' => $alog->user ? $alog->user->name : 'System Automasi',
                    'user_role' => $alog->user ? ($alog->user->role?->name ?? 'Petugas') : 'System',
                    'is_post_activation' => $isPostActivation,
                    'changes' => [],
                ];
            }

            // Merge items avoiding duplicates
            foreach ($changedItems as $lbl => $itemData) {
                $groupedUpdates[$groupKey]['changes'][$lbl] = $itemData;
            }
        }

        // Also merge customer status transitions from CustomerStatusLog
        foreach ($statusLogs as $slog) {
            $timeGroup = $slog->created_at ? $slog->created_at->format('Y-m-d H:i') : 'Unknown';
            $userId = $slog->user_id ?: 'system';
            $groupKey = $timeGroup . '_' . $userId;

            $oldFormatted = $formatValue('status', $slog->from_status);
            $newFormatted = $formatValue('status', $slog->to_status);

            if ($oldFormatted !== $newFormatted) {
                if (!isset($groupedUpdates[$groupKey])) {
                    $isPostActivation = ($activationDate && $slog->created_at && $slog->created_at->gte($activationDate)) || (!$activationDate && in_array($customer->status, ['active', 'suspended', 'terminated']));
                    $groupedUpdates[$groupKey] = [
                        'group_key' => $groupKey,
                        'created_at' => $slog->created_at,
                        'user_name' => $slog->user ? $slog->user->name : 'System Automasi',
                        'user_role' => $slog->user ? ($slog->user->role?->name ?? 'Petugas') : 'System',
                        'is_post_activation' => $isPostActivation,
                        'changes' => [],
                    ];
                }
                $groupedUpdates[$groupKey]['changes']['Status Pelanggan'] = [
                    'key' => 'status',
                    'label' => 'Status Pelanggan',
                    'old' => $oldFormatted,
                    'new' => $newFormatted . ($slog->note ? " (Catatan: {$slog->note})" : ''),
                ];
            }
        }

        // Sort descending by created_at
        usort($groupedUpdates, function($a, $b) {
            return ($b['created_at']?->timestamp ?? 0) <=> ($a['created_at']?->timestamp ?? 0);
        });
    @endphp

    @if(empty($groupedUpdates))
        <div class="py-12 text-center text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700 rounded-xl bg-slate-50/50 dark:bg-slate-900/30">
            <svg class="mx-auto h-12 w-12 text-slate-300 dark:text-slate-600 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
            </svg>
            <h4 class="text-sm font-semibold text-slate-900 dark:text-slate-100">Belum Ada Perbaruan Data</h4>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-md mx-auto">
                Sejak pelanggan ini didaftarkan, belum ada aktivitas perubahan data (seperti penggantian paket, update alamat, atau ganti perangkat) yang tercatat oleh sistem.
            </p>
        </div>
    @else
        <!-- Timeline List Perbaruan Data -->
        <div class="relative pl-6 border-l-2 border-sky-200 dark:border-sky-800 space-y-6 ml-2 my-4">
            @foreach($groupedUpdates as $group)
                @php
                    $changedKeysList = array_map(fn($item) => $item['key'], $group['changes']);
                    $categoryInfo = $determineCategory($changedKeysList);
                @endphp

                <div class="relative group">
                    <!-- Timeline Bullet Indicator -->
                    <div class="absolute -left-[31px] top-1.5 w-6 h-6 rounded-full border-2 border-white dark:border-slate-800 flex items-center justify-center {{ $group['is_post_activation'] ? 'bg-sky-600 text-white' : 'bg-slate-500 text-white' }}">
                        <span class="text-xs leading-none">{{ $categoryInfo['icon'] }}</span>
                    </div>

                    <!-- Card List Item -->
                    <div class="border border-slate-200 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 overflow-hidden transition-all hover:border-slate-300 dark:border-slate-600">
                        <!-- Card Header Bar -->
                        <div class="px-5 py-3.5 bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-2.5 flex-wrap">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $categoryInfo['badge_class'] }}">
                                    {{ $categoryInfo['icon'] }} {{ $categoryInfo['label'] }}
                                </span>
                            </div>

                            <div class="flex items-center gap-2 text-xs">
                                @if($group['is_post_activation'])
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold bg-sky-50/10 text-sky-500 border border-sky-500/20">
                                        Pasca Aktivasi
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 dark:bg-slate-700 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                                        Pra Aktivasi
                                    </span>
                                @endif

                                <span class="font-bold text-slate-900 dark:text-slate-100">
                                    {{ $group['created_at'] ? \Carbon\Carbon::parse($group['created_at'])->translatedFormat('d M Y, H:i') . ' WIB' : '-' }}
                                </span>
                            </div>
                        </div>

                        <!-- Card Body: User Info & Table of Changed Fields -->
                        <div class="p-5">
                            <div class="flex items-center justify-between gap-2 mb-3.5 pb-3 border-b border-slate-200 dark:border-slate-700 text-xs">
                                <div class="flex items-center gap-2">
                                    <span class="text-slate-500 dark:text-slate-400">Diperbarui Oleh:</span>
                                    <span class="font-bold text-slate-900 dark:text-slate-100 bg-slate-100 dark:bg-slate-700 px-2 py-0.5 rounded border border-slate-200 dark:border-slate-700">
                                        {{ $group['user_name'] }}
                                    </span>
                                    <span class="text-slate-500 dark:text-slate-400 font-medium">({{ $group['user_role'] }})</span>
                                </div>
                                <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">
                                    Total {{ count($group['changes']) }} atribut diubah
                                </span>
                            </div>

                            <!-- List of Changes Table -->
                            <div class="border border-slate-200 dark:border-slate-700 rounded-xl overflow-hidden">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="bg-slate-100/80 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700 text-[11px] font-bold text-slate-500 dark:text-slate-400">
                                            <th class="py-2.5 px-4 w-1/3">Data / Atribut yang Diperbarui</th>
                                            <th class="py-2.5 px-4 w-1/3 text-rose-600 dark:text-rose-400 bg-rose-50/60 dark:bg-rose-950/20">Data Sebelum Perubahan</th>
                                            <th class="py-2.5 px-4 w-1/3 text-emerald-600 dark:text-emerald-400 bg-emerald-50/60 dark:bg-emerald-950/20">Data Sesudah Perubahan</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                                        @foreach($group['changes'] as $change)
                                            <tr class="hover:bg-slate-50 dark:bg-slate-900/50 transition-colors">
                                                <td class="py-3 px-4 font-bold text-slate-900 dark:text-slate-100 bg-slate-50/50 dark:bg-slate-900/30">
                                                    {{ $change['label'] }}
                                                </td>
                                                <td class="py-3 px-4 text-rose-600 dark:text-rose-400 bg-rose-50/40 dark:bg-rose-950/10 font-medium break-words">
                                                    {{ $change['old'] }}
                                                </td>
                                                <td class="py-3 px-4 text-emerald-600 dark:text-emerald-400 bg-emerald-50/40 dark:bg-emerald-950/10 font-bold break-words">
                                                    {{ $change['new'] }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <!-- Initial Creation Milestone -->
    @if($creationLog)
        <div class="mt-8 border border-dashed border-slate-200 dark:border-slate-700 rounded-xl p-4 bg-slate-50/60 dark:bg-slate-900/40 flex items-center justify-between text-xs text-slate-700 dark:text-slate-300">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold">
                    ✨
                </div>
                <div>
                    <span class="font-bold text-slate-900 dark:text-slate-100">Registrasi & Pembuatan Data Awal Pelanggan</span>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Didaftarkan ke dalam sistem oleh <strong class="text-slate-700 dark:text-slate-300">{{ $creationLog['user_name'] }}</strong> ({{ $creationLog['user_role'] }})</p>
                </div>
            </div>
            <div class="text-right font-mono text-[11px] text-slate-500 dark:text-slate-400 font-semibold">
                {{ $creationLog['created_at'] ? \Carbon\Carbon::parse($creationLog['created_at'])->translatedFormat('d M Y, H:i') . ' WIB' : '-' }}
            </div>
        </div>
    @endif
</div>
