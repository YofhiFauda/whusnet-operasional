<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\PackageCategory;
use App\Models\PackageGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Master Group Paket — cuma `quickStore`, dipanggil dari modal "Tambah Group"
 * di form Master Paket (create & edit). Pola & alasannya sama persis dengan
 * `PackageCategoryController::quickStore()`: fetch JSON, bukan submit form,
 * supaya gagal validasi tidak melenyapkan isian form paket yang sedang
 * diketik (`back()->withErrors()` balik ke referer).
 */
class PackageGroupController extends Controller
{
    public function quickStore(Request $request): JsonResponse
    {
        $categoryId = PackageCategory::query()
            ->where('name', (string) $request->input('category'))
            ->value('id');

        $validated = $request->validate([
            'category' => ['required', 'string', Rule::exists('package_categories', 'name')],
            // Unik per kategori, bukan global: nama group yang sama boleh hidup
            // di dua kategori berbeda (unique index `package_category_id`+`name`).
            'name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('package_groups', 'name')->where('package_category_id', $categoryId),
            ],
        ], [
            'name.unique' => 'Group ini sudah ada di kategori tersebut.',
        ]);

        $category = PackageCategory::query()->findOrFail($categoryId);

        $group = PackageGroup::create([
            'package_category_id' => $category->id,
            'name' => $validated['name'],
            'is_active' => true,
            'sort_order' => ((int) $category->groups()->max('sort_order')) + 10,
        ]);

        return response()->json([
            'id' => $group->id,
            'name' => $group->name,
            'category' => $category->name,
        ], 201);
    }
}
