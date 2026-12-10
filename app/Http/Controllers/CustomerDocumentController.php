<?php

namespace App\Http\Controllers;

use App\Enums\DocumentType;
use App\Http\Controllers\Concerns\RedirectsToCustomer;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerDocument;
use App\Services\FileUploadService;
use App\Services\PhotoThumbnailService;
use App\Support\UploadLimit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerDocumentController extends Controller
{
    use RedirectsToCustomer;

    public function store(Request $request, Customer $customer)
    {
        abort_unless(auth()->user()->hasPermission('customers.detail.documents.upload'), 403);
        $this->authorizeCustomerAccess($customer);

        $validated = $request->validate([
            'document_type' => ['required', 'string', Rule::enum(DocumentType::class)],
            'document_file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|'.UploadLimit::rule(),
        ]);

        $file = $request->file('document_file');
        $type = $validated['document_type'];

        $path = match ($type) {
            'rumah' => FileUploadService::uploadSurveyPhoto($file, $customer, 'house'),
            'survey' => FileUploadService::uploadSurveyPhoto($file, $customer, 'odp'),
            'kontrak' => FileUploadService::uploadInstallationPhoto($file, $customer, 'kontrak'),
            'pemasangan' => FileUploadService::uploadInstallationPhoto($file, $customer, 'pemasangan'),
            default => FileUploadService::uploadCustomerRegistrationDoc($file, $customer, $type),
        };

        $document = CustomerDocument::create([
            'customer_id' => $customer->id,
            'document_type' => $validated['document_type'],
            'file_path' => $path,
            'uploaded_by' => auth()->id(),
        ]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'module' => 'Dokumen Pelanggan',
            'action' => 'upload',
            'auditable_type' => CustomerDocument::class,
            'auditable_id' => $document->id,
            'old_values' => null,
            'new_values' => [
                'customer_id' => $document->customer_id,
                'document_type' => $document->document_type,
                'file_path' => $document->file_path,
                'uploaded_by' => $document->uploaded_by,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        return $this->redirectToCustomer($customer, fragment: 'dokumen')
            ->with('success', 'Dokumen pelanggan berhasil diupload.');
    }

    public function show(Request $request, CustomerDocument $document): StreamedResponse
    {
        abort_unless(auth()->user()->hasPermission('customers.detail.documents.view'), 403);
        $this->authorizeCustomerAccess($document->customer);

        $disk = Storage::disk('public')->exists($document->file_path) ? 'public' : 'local';
        abort_unless(Storage::disk($disk)->exists($document->file_path), 404);

        // `?ukuran=thumb` = kartu kecil tab Dokumen: thumbnail ±50 KB kalau ada,
        // kalau belum jatuh ke file asli — halaman tidak pernah rusak.
        $path = $request->query('ukuran') === 'thumb' && PhotoThumbnailService::exists($disk, $document->file_path)
            ? PhotoThumbnailService::thumbPath($document->file_path)
            : $document->file_path;

        $response = Storage::disk($disk)->response($path);

        // Dulu tanpa header cache: tiap buka tab Dokumen semua foto diunduh
        // ulang lewat PHP. Cache `private` HANYA untuk URL berversi (`v` = sidik
        // path, CustomerDocument::thumbUrl()) — foto pengganti dapat URL baru.
        if ($request->filled('v')) {
            $response->headers->set('Cache-Control', 'private, max-age=604800');
        }

        return $response;
    }

    private function authorizeCustomerAccess(Customer $customer): void
    {
        abort_unless(Customer::query()->applyUserScope()->whereKey($customer->id)->exists(), 403);
    }
}
