<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\CustomerTimelineDateService;
use App\Services\EffectiveAccessService;
use App\Support\ReasonValidationRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Koreksi Tanggal Tahapan (ADHOC-342) — form inline di tab Ringkasan Detail
 * Pelanggan. Logic ada di CustomerTimelineDateService; di sini cuma
 * validasi bentuk input + Region scope.
 */
class CustomerTimelineDateController extends Controller
{
    public function update(Request $request, Customer $customer, CustomerTimelineDateService $service): RedirectResponse
    {
        $this->authorizeCustomerPopScope($customer);

        $validated = $request->validate([
            'registration_at' => ['nullable', 'date'],
            'survey_at' => ['nullable', 'date'],
            'admin_filter_at' => ['nullable', 'date'],
            'installation_at' => ['nullable', 'date'],
            'activation_at' => ['nullable', 'date'],
            'reason' => ReasonValidationRule::required(500),
        ]);

        $reason = $validated['reason'];
        unset($validated['reason']);

        $changed = $service->update($customer, $validated, $reason, $request->user());

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', $changed === []
                ? 'Tidak ada tanggal yang berubah.'
                : 'Tanggal tahapan dikoreksi: '.implode(', ', $changed).'.');
    }

    private function authorizeCustomerPopScope(Customer $customer): void
    {
        $access = app(EffectiveAccessService::class);
        $user = auth()->user();

        if ($access->hasAllPopAccess($user)) {
            return;
        }

        abort_unless(
            in_array((int) $customer->pop_id, $access->getAllowedPopIds($user), true),
            403,
            'Anda tidak memiliki akses ke pelanggan di Region ini.'
        );
    }
}
