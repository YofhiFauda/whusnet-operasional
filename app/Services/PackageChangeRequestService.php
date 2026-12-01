<?php

namespace App\Services;

use App\Enums\PackageChangeRequestStatus;
use App\Models\Customer;
use App\Models\CustomerPackageChange;
use App\Models\InternetPackage;
use App\Models\PackageChangeCategory;
use App\Models\PackageChangeRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Request Upgrade/Downgrade paket: CS mengajukan → antrean List → NOC
 * mengeksekusi → paket berubah + tagihan terbit.
 *
 * Eksekusi SENGAJA memanggil `CustomerPackageService::change()` apa adanya
 * — satu-satunya jalur yang menghitung prorata, menerbitkan Tagihan "Upgrade
 * Paket" (TAG) atau deposit downgrade (ADHOC-68/ADHOC-333). Konsekuensinya:
 * tanggal efektif = hari NOC eksekusi (paket baru mulai besoknya), BUKAN
 * hari CS mengajukan. Jangan hitung prorata sendiri di sini — dua rumus
 * akan menyimpang.
 *
 * Semua blokir `change()` (tunggakan untuk upgrade, Tagihan Upgrade Paket
 * belum lunas, batas perangkat tambahan) ikut berlaku saat eksekusi; request
 * tetap MENUNGGU kalau eksekusi gagal, supaya NOC bisa coba lagi setelah
 * pelanggan melunasi atau menolaknya dengan alasan.
 */
class PackageChangeRequestService
{
    public function __construct(private readonly CustomerPackageService $packages) {}

    /**
     * @throws ValidationException
     */
    public function request(Customer $customer, InternetPackage $newPackage, PackageChangeCategory $category, ?string $notes, User $actor): PackageChangeRequest
    {
        $service = $customer->customerService;

        if (! $service) {
            throw ValidationException::withMessages(['internet_package_id' => 'Pelanggan belum punya layanan aktif.']);
        }

        if ($service->internet_package_id === $newPackage->id) {
            throw ValidationException::withMessages(['internet_package_id' => 'Paket baru sama dengan paket yang sedang berjalan.']);
        }

        try {
            // Dicek dari awal supaya CS tahu sekarang, bukan NOC yang menemukan
            // saat eksekusi. Cek lain (tunggakan) SENGAJA tidak di sini: bisa
            // keburu dilunasi sebelum NOC eksekusi.
            $this->packages->assertAdditionalDevicesWithinLimit($customer, $newPackage);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['internet_package_id' => $e->getMessage()]);
        }

        return DB::transaction(function () use ($customer, $service, $newPackage, $category, $notes, $actor) {
            $hasPending = PackageChangeRequest::query()
                ->where('customer_id', $customer->id)
                ->where('status', PackageChangeRequestStatus::MENUNGGU->value)
                ->lockForUpdate()
                ->exists();

            if ($hasPending) {
                throw ValidationException::withMessages(['internet_package_id' => 'Pelanggan ini masih punya request ganti paket yang menunggu eksekusi NOC.']);
            }

            $request = new PackageChangeRequest([
                'customer_id' => $customer->id,
                'customer_service_id' => $service->id,
                'pop_id' => $customer->pop_id,
                'from_package_id' => $service->internet_package_id,
                'to_package_id' => $newPackage->id,
                'from_monthly_price' => (float) $service->monthly_price,
                'to_monthly_price' => (float) $newPackage->monthly_price,
                'category_id' => $category->id,
                'status' => PackageChangeRequestStatus::MENUNGGU,
                'notes' => $notes,
                'requested_by' => $actor->id,
                'requested_at' => now(),
            ]);
            $request->syncPendingSlot();
            $request->save();

            return $request;
        });
    }

    /**
     * @throws ValidationException request sudah diproses, paket sudah sama, atau diblok `change()`
     */
    public function execute(PackageChangeRequest $request, User $actor): PackageChangeRequest
    {
        return DB::transaction(function () use ($request, $actor) {
            $request = $this->lockPending($request);
            $customer = $request->customer()->firstOrFail();
            $newPackage = $request->toPackage()->firstOrFail();

            try {
                $changeId = $this->changeAndCaptureAudit($customer, $newPackage, $request->customer_service_id);
            } catch (\RuntimeException|\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['request' => $e->getMessage()]);
            }

            $request->fill([
                'status' => PackageChangeRequestStatus::DIEKSEKUSI,
                'handled_by' => $actor->id,
                'handled_at' => now(),
                'customer_package_change_id' => $changeId,
            ]);
            $request->syncPendingSlot();
            $request->save();

            return $request;
        });
    }

    /**
     * Ganti paket LANGSUNG (form Ganti Paket di Detail/List Pelanggan, tanpa
     * antrean NOC) — tetap meninggalkan satu baris `package_change_requests`
     * berstatus DIEKSEKUSI (pengaju = pengeksekusi = $actor).
     *
     * Kenapa dicatat di tabel request: `customer_package_changes` cuma
     * terbentuk kalau tagihan periode berjalan SUDAH terbit (lihat
     * CustomerPackageService::change()), jadi ganti paket di awal bulan dulu
     * tidak meninggalkan jejak apa pun. Laporan CS (Upgrade/Downgrade +
     * kategori) butuh SEMUA ganti paket — tabel request jadi buku besarnya.
     *
     * @throws \RuntimeException|\InvalidArgumentException diblok change() — dilempar apa adanya
     */
    public function changeDirectly(Customer $customer, InternetPackage $newPackage, PackageChangeCategory $category, User $actor): PackageChangeRequest
    {
        return DB::transaction(function () use ($customer, $newPackage, $category, $actor) {
            $service = $customer->customerService;
            $fromPackageId = $service?->internet_package_id;
            $fromPrice = (float) ($service?->monthly_price ?? 0);

            $changeId = $this->changeAndCaptureAudit($customer, $newPackage, $service?->id);

            $request = new PackageChangeRequest([
                'customer_id' => $customer->id,
                'customer_service_id' => $service->id,
                'pop_id' => $customer->pop_id,
                'from_package_id' => $fromPackageId,
                'to_package_id' => $newPackage->id,
                'from_monthly_price' => $fromPrice,
                'to_monthly_price' => (float) $newPackage->monthly_price,
                'category_id' => $category->id,
                'status' => PackageChangeRequestStatus::DIEKSEKUSI,
                'notes' => 'Ganti paket langsung (tanpa antrean NOC)',
                'requested_by' => $actor->id,
                'requested_at' => now(),
                'handled_by' => $actor->id,
                'handled_at' => now(),
                'customer_package_change_id' => $changeId,
            ]);
            $request->syncPendingSlot();
            $request->save();

            return $request;
        });
    }

    /**
     * Jalankan change() lalu kembalikan id jejak audit `customer_package_changes`
     * yang dibuatnya (null kalau tagihan periode ini belum terbit).
     */
    private function changeAndCaptureAudit(Customer $customer, InternetPackage $newPackage, ?int $customerServiceId): ?int
    {
        $lastChangeId = (int) CustomerPackageChange::query()->max('id');

        $this->packages->change($customer, $newPackage);

        // Satu aksi bisa menulis beberapa baris (bulan berjalan + tiap bulan
        // depan yang sudah terbit, ADHOC-346). Tautkan ke baris bulan berjalan;
        // baris periode di muka hanya kalau tagihan bulan berjalan belum terbit.
        $changeId = CustomerPackageChange::query()
            ->where('customer_service_id', $customerServiceId)
            ->where('id', '>', $lastChangeId)
            ->orderBy('is_advance_period')
            ->orderBy('id')
            ->value('id');

        return $changeId === null ? null : (int) $changeId;
    }

    public function reject(PackageChangeRequest $request, User $actor, string $reason): PackageChangeRequest
    {
        return $this->close($request, $actor, PackageChangeRequestStatus::DITOLAK, $reason);
    }

    public function cancel(PackageChangeRequest $request, User $actor, ?string $reason): PackageChangeRequest
    {
        return $this->close($request, $actor, PackageChangeRequestStatus::DIBATALKAN, $reason);
    }

    private function close(PackageChangeRequest $request, User $actor, PackageChangeRequestStatus $status, ?string $note): PackageChangeRequest
    {
        return DB::transaction(function () use ($request, $actor, $status, $note) {
            $request = $this->lockPending($request);

            $request->fill([
                'status' => $status,
                'handled_by' => $actor->id,
                'handled_at' => now(),
                'handling_note' => $note,
            ]);
            $request->syncPendingSlot();
            $request->save();

            return $request;
        });
    }

    /**
     * Dibaca ulang dengan lock — dua NOC menekan Eksekusi bersamaan tidak
     * boleh menjalankan change() dua kali.
     *
     * @throws ValidationException
     */
    private function lockPending(PackageChangeRequest $request): PackageChangeRequest
    {
        $fresh = PackageChangeRequest::query()->lockForUpdate()->findOrFail($request->id);

        if (! $fresh->isPending()) {
            throw ValidationException::withMessages(['request' => 'Request ini sudah diproses ('.$fresh->status->label().').']);
        }

        return $fresh;
    }
}
