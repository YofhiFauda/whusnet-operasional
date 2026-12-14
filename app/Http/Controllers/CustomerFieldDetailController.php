<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Contracts\View\View;

/**
 * Detail BACA SAJA untuk pelanggan dari sudut pandang Survey & Pemasangan — dibuka dari
 * ikon mata di antrean. Sengaja TIDAK memuat identitas, kontak, alamat lengkap, billing,
 * maupun foto: data itu ada di Detail Pelanggan (customers.show) dan halaman validasi.
 *
 * Gerbang izin: salah satu dari survey.view / installation.view / devices.view (routes/web.php).
 * Tidak butuh `customers.detail.installation.validate`.
 */
class CustomerFieldDetailController extends Controller
{
    public function show(Customer $customer): View
    {
        // Tetap dibatasi Region scope — pelanggan di luar region user tidak boleh terbuka.
        $customer = Customer::query()
            ->applyUserScope()
            ->whereKey($customer->getKey())
            ->with(['pop', 'latestSurvey.technician', 'latestInstallation.technician'])
            ->firstOrFail();

        return view('customers.field-detail', compact('customer'));
    }
}
