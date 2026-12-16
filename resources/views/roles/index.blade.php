@extends('layouts.app')

@section('title', 'Manajemen Role & Permission')
@section('page_title', 'Manajemen Role & Permission')

@section('content')

@php
    $userRoleCode     = auth()->user()->role?->code;
    $isOwner          = $userRoleCode === 'owner';
    $canCreateRole    = \App\Models\Role::canBeCreatedBy(auth()->user());

    // Stat Summary
    $totalRoles     = $roles->count();
    $systemRoles    = $roles->where('is_system', true)->count();
    $customRoles    = $roles->where('is_system', false)->count();
    $totalUsers     = $roles->sum('users_count');
@endphp

<div x-data="rolesManagement()" class="space-y-5">

    {{-- ================================================ --}}
    {{-- 1. PAGE HEADER (NAKED — Tanpa Card Wrapper)      --}}
    {{-- ================================================ --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <div class="max-md:hidden flex items-center gap-2 text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">
                <span>Pengaturan</span>
                <svg class="h-3 w-3 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                </svg>
                <span class="text-slate-700 dark:text-slate-200">Pengguna & RBAC</span>
            </div>
            <h1 class="text-xl sm:text-[22px] font-bold tracking-tight text-slate-900 dark:text-slate-100">
                Manajemen Role & Permission
            </h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                Kelola master data jabatan (Role) dan matriks hak akses (Permission) pengguna sistem.
            </p>
        </div>

        @if(auth()->user()->hasPermission('roles.create') && $canCreateRole)
            <button
                type="button"
                onclick="openCreateModal()"
                class="max-md:hidden shrink-0 inline-flex items-center justify-center gap-1.5 h-9 px-4 text-sm font-semibold text-white bg-sky-600 hover:bg-sky-700 rounded-lg transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40"
            >
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                </svg>
                Tambah Role
            </button>
        @endif
    </div>

    {{-- HP: tombol utama jadi FAB kanan bawah (pola sama dengan "Buat Tagihan"
         dan "Tambah User"), supaya header tidak dihabiskan tombol selebar layar. --}}
    @if(auth()->user()->hasPermission('roles.create') && $canCreateRole)
        <button type="button"
                onclick="openCreateModal()"
                aria-label="Tambah role"
                class="md:hidden fixed right-4 bottom-[calc(env(safe-area-inset-bottom)+1rem)] z-30 inline-flex items-center justify-center w-14 h-14 rounded-full bg-sky-600 hover:bg-sky-700 active:scale-95 text-white shadow-lg shadow-slate-900/20 transition-transform cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900">
            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        </button>
    @endif

    {{-- ================================================ --}}
    {{-- 2. SUMMARY STRIP (Flat, pemisah 1px = gap-px)    --}}
    {{-- ================================================ --}}
    {{-- HP 2×2, mulai md satu baris. Dulu divide-y/divide-x: di 2×2 garis
         vertikal antar kolom hilang. gap-px di atas latar garis selalu rapi. --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-px overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-200 dark:bg-slate-700">
        @foreach([
            ['Total role', $totalRoles, 'jabatan', 'text-slate-900 dark:text-slate-100'],
            ['Role sistem', $systemRoles, 'bawaan', 'text-sky-600 dark:text-sky-400'],
            ['Role custom', $customRoles, 'tambahan', 'text-emerald-600 dark:text-emerald-400'],
            ['Total pengguna', $totalUsers, 'user', 'text-slate-900 dark:text-slate-100'],
        ] as [$label, $value, $unit, $valueClass])
            <div class="min-w-0 bg-white dark:bg-slate-800 px-4 py-3">
                <span class="block text-xs font-medium text-slate-500 dark:text-slate-400">{{ $label }}</span>
                <div class="mt-0.5 flex items-baseline gap-1.5">
                    <span class="font-mono text-xl font-bold tabular-nums {{ $valueClass }}">{{ $value }}</span>
                    <span class="text-xs text-slate-500 dark:text-slate-400">{{ $unit }}</span>
                </div>
            </div>
        @endforeach
    </div>

    {{-- ================================================ --}}
    {{-- 3. FILTER BAR (NAKED — Tanpa Card Wrapper)       --}}
    {{-- ================================================ --}}
    {{-- Filter murni sisi klien (daftar role pendek) — cuma 2 kontrol, jadi di
         HP tetap sebaris; tidak perlu bottom sheet seperti Tagihan. --}}
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between sm:gap-3">
        <div class="flex items-center gap-2 flex-1 sm:max-w-xl">
            <div class="relative flex-1 min-w-0">
                <label for="roleSearch" class="sr-only">Cari role</label>
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
                <input
                    type="text"
                    id="roleSearch"
                    x-model="searchQuery"
                    placeholder="Cari role atau kode"
                    class="w-full h-10 md:h-9 pl-9 pr-10 text-sm bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-900 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition-colors"
                >
                <button
                    x-show="searchQuery.length > 0"
                    @click="searchQuery = ''"
                    type="button"
                    aria-label="Hapus pencarian"
                    class="absolute inset-y-0 right-0 w-10 flex items-center justify-center text-slate-400 hover:text-slate-600 dark:hover:text-slate-300 cursor-pointer"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <label for="roleTypeFilter" class="sr-only">Tipe role</label>
            <select
                id="roleTypeFilter"
                x-model="typeFilter"
                class="w-32 sm:w-44 shrink-0 h-10 md:h-9 px-3 text-sm bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-900 dark:text-slate-100 focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition-colors cursor-pointer"
            >
                <option value="all">Semua Tipe</option>
                <option value="system">Sistem</option>
                <option value="custom">Custom</option>
                <option value="protected">Dilindungi</option>
            </select>
        </div>

        <div class="text-xs text-slate-500 dark:text-slate-400">
            Menampilkan <span class="font-mono font-semibold text-slate-700 dark:text-slate-200" x-text="filteredRolesCount"></span> dari <span class="font-mono font-semibold text-slate-700 dark:text-slate-200">{{ $totalRoles }}</span> role
        </div>
    </div>

    {{-- ================================================ --}}
    {{-- 4. TABLE PANEL (1 CARD BUDGET)                   --}}
    {{-- ================================================ --}}
    @php
        // Kolom dilipat lewat container query atas LEBAR PANEL (sidebar 72/256px
        // membuat lebar konten beda di ukuran layar yang sama):
        //   panel ≥ 72rem : tabel, semua kolom
        //   panel 52–72rem: Kode & Deskripsi dilipat ke bawah Nama
        //   panel < 52rem : <table>/<tbody> block, tiap <tr> jadi GRID (kartu),
        //                   header kolom disembunyikan, angka diberi satuan.
        //     < 40rem (HP)  : [nama | tipe] / [user | permission] / [aksi]
        //     40–52 (tablet): [nama | user | permission | tipe] / [aksi]
        $cellPad = 'px-4 py-3 @max-[52rem]:p-0!';
        // Tombol aksi: 32px di tabel (rapat), 40px di kartu (target jari).
        $actionBtn = 'inline-flex items-center justify-center gap-1.5 h-8 @max-[52rem]:h-10 px-2.5 @max-[52rem]:w-full rounded-lg border shadow-xs text-xs @max-[52rem]:text-sm font-semibold whitespace-nowrap transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40';
        $canUpdateRoles = auth()->user()->hasPermission('roles.update');
        $canDeleteRoles = auth()->user()->hasPermission('roles.delete');
    @endphp
    <div class="@container overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-xs @if(auth()->user()->hasPermission('roles.create') && $canCreateRole) max-md:mb-20 @endif">
        {{-- [contain:paint] WAJIB: tanpa ini lebar tabel bisa bocor ke viewport
             browser HP lalu seluruh halaman di-zoom-out (bug ADHOC-387). --}}
        <div class="overflow-x-auto overscroll-x-contain [contain:paint]">
            <table class="w-full text-left text-sm border-collapse @max-[52rem]:block">
                <thead class="@max-[52rem]:hidden">
                    <tr class="bg-slate-50 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400 font-semibold text-xs">
                        <th scope="col" class="{{ $cellPad }}">Nama Role</th>
                        <th scope="col" class="{{ $cellPad }} hidden @min-[72rem]:table-cell">Kode</th>
                        <th scope="col" class="{{ $cellPad }} hidden @min-[72rem]:table-cell">Deskripsi</th>
                        <th scope="col" class="{{ $cellPad }} text-center">Users</th>
                        <th scope="col" class="{{ $cellPad }} text-center">Permissions</th>
                        <th scope="col" class="{{ $cellPad }} text-center">Tipe</th>
                        <th scope="col" class="{{ $cellPad }} text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50 @max-[52rem]:block">
                    @forelse($roles as $role)
                        @php
                            $canManage  = $role->canBeManagedBy(auth()->user());
                            $showMatrix = ! $role->isOwner() && $canManage && $canUpdateRoles;
                            $showEdit   = $canManage && $canUpdateRoles;
                            $showDelete = $canManage && $canDeleteRoles && ! $role->isProtected();
                            $hasAction  = $role->isOwner() || $showMatrix || $showEdit || $showDelete;
                        @endphp
                        <tr
                            x-show="matchesFilter('{{ strtolower(addslashes($role->name)) }}', '{{ strtolower(addslashes($role->code)) }}', {{ $role->is_system ? 'true' : 'false' }}, {{ $role->isProtected() ? 'true' : 'false' }})"
                            class="transition-colors hover:bg-slate-50 dark:hover:bg-slate-700/40 {{ !$canManage && !$isOwner ? 'opacity-60' : '' }} @max-[52rem]:grid @max-[52rem]:gap-x-3 @max-[52rem]:gap-y-2.5 @max-[52rem]:px-4 @max-[52rem]:py-3.5 @max-[40rem]:grid-cols-[minmax(0,1fr)_auto] @max-[40rem]:[grid-template-areas:'nama_tipe'_'users_perms'_'aksi_aksi'] @min-[40rem]:grid-cols-[minmax(0,1fr)_auto_auto_auto] @min-[40rem]:[grid-template-areas:'nama_users_perms_tipe'_'aksi_aksi_aksi_aksi']"
                        >
                            {{-- Nama Role (+ Kode & Deskripsi saat dilipat) --}}
                            <td class="{{ $cellPad }} @max-[52rem]:block @max-[52rem]:[grid-area:nama] @max-[52rem]:min-w-0">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 font-semibold text-slate-900 dark:text-slate-100">
                                    <span class="break-words">{{ $role->name }}</span>
                                    @if($role->isOwner())
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-400 border border-amber-200/60 dark:border-amber-800/60">
                                            <svg class="h-3 w-3 fill-amber-500" viewBox="0 0 20 20" aria-hidden="true">
                                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                                            </svg>
                                            Owner
                                        </span>
                                    @endif
                                </div>
                                {{-- Kolom Kode & Deskripsi dilipat ke sini kalau panel < 72rem. --}}
                                <div class="@min-[72rem]:hidden mt-1 space-y-0.5">
                                    <span class="font-mono text-xs text-slate-500 dark:text-slate-400">{{ $role->code }}</span>
                                    @if($role->description)
                                        <p class="text-xs text-slate-500 dark:text-slate-400 line-clamp-2">{{ $role->description }}</p>
                                    @endif
                                </div>
                            </td>

                            {{-- Kode --}}
                            <td class="{{ $cellPad }} hidden @min-[72rem]:table-cell">
                                <span class="font-mono text-xs text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-700/50 px-2 py-0.5 rounded border border-slate-200 dark:border-slate-700">
                                    {{ $role->code }}
                                </span>
                            </td>

                            {{-- Deskripsi --}}
                            <td class="{{ $cellPad }} hidden @min-[72rem]:table-cell text-slate-500 dark:text-slate-400 max-w-xs truncate" title="{{ $role->description }}">
                                {{ $role->description ?: '—' }}
                            </td>

                            {{-- Users count (di kartu diberi satuan, karena header kolom hilang) --}}
                            <td class="{{ $cellPad }} text-center whitespace-nowrap @max-[52rem]:block @max-[52rem]:[grid-area:users] @max-[52rem]:self-center @max-[52rem]:text-left">
                                <span class="font-mono text-sm font-semibold text-slate-900 dark:text-slate-100 tabular-nums">{{ $role->users_count }}</span>
                                <span class="hidden @max-[52rem]:inline text-xs text-slate-500 dark:text-slate-400">user</span>
                            </td>

                            {{-- Permissions count --}}
                            <td class="{{ $cellPad }} text-center whitespace-nowrap @max-[52rem]:block @max-[52rem]:[grid-area:perms] @max-[52rem]:self-center @max-[40rem]:text-right @min-[40rem]:@max-[52rem]:text-left">
                                @if($role->isOwner())
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-400">
                                        Semua
                                    </span>
                                @else
                                    <span class="font-mono text-sm font-semibold text-slate-900 dark:text-slate-100 tabular-nums">{{ $role->permissions_count }}</span>
                                @endif
                                <span class="hidden @max-[52rem]:inline text-xs text-slate-500 dark:text-slate-400">permission</span>
                            </td>

                            {{-- Tipe --}}
                            <td class="{{ $cellPad }} text-center @max-[52rem]:block @max-[52rem]:[grid-area:tipe] @max-[52rem]:self-start @max-[40rem]:text-right">
                                @if($role->isProtected())
                                    <span class="inline-flex items-center gap-1 whitespace-nowrap px-2.5 py-0.5 rounded-full text-xs font-medium bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-400 border border-rose-200/60 dark:border-rose-800/60">
                                        <svg class="h-3 w-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/>
                                        </svg>
                                        Dilindungi
                                    </span>
                                @elseif($role->is_system)
                                    <span class="inline-flex items-center whitespace-nowrap px-2.5 py-0.5 rounded-full text-xs font-medium bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-400 border border-sky-200/60 dark:border-sky-800/60">
                                        Sistem
                                    </span>
                                @else
                                    <span class="inline-flex items-center whitespace-nowrap px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 dark:bg-slate-700/50 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                        Custom
                                    </span>
                                @endif
                            </td>

                            {{-- Aksi. Dulu tautan teks 12px; kini tombol berbingkai: 32px di
                                 tabel, 40px & sama lebar di kartu. Hapus warna rose — aksi
                                 merusak dibedakan jelas dari Matrix/Edit. --}}
                            <td class="{{ $cellPad }} text-right @max-[52rem]:block @max-[52rem]:[grid-area:aksi] {{ $hasAction ? '' : '@max-[52rem]:hidden' }}">
                                <div class="flex items-center justify-end gap-2 @max-[52rem]:justify-stretch">
                                    @if($role->isOwner())
                                        <span class="text-xs text-slate-500 dark:text-slate-400 italic whitespace-nowrap @max-[52rem]:mr-auto">Full Access</span>
                                    @endif

                                    @if($showMatrix)
                                        <a href="{{ route('roles.matrix', $role) }}"
                                           aria-label="Atur permission role {{ $role->name }}"
                                           class="{{ $actionBtn }} @max-[52rem]:flex-1 border-sky-300 dark:border-sky-500/50 bg-sky-50 dark:bg-sky-500/10 hover:bg-sky-100 dark:hover:bg-sky-500/20 hover:border-sky-400 text-sky-700 dark:text-sky-300">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                                            </svg>
                                            Matrix
                                        </a>
                                    @endif

                                    @if($showEdit)
                                        <button
                                            type="button"
                                            onclick="openEditModal('{{ route('roles.update_role', $role) }}', '{{ addslashes($role->name) }}', '{{ addslashes($role->code) }}', '{{ addslashes($role->description ?? '') }}', {{ $role->is_system ? 'true' : 'false' }}, {{ $role->is_package_restricted ? 'true' : 'false' }})"
                                            aria-label="Edit role {{ $role->name }}"
                                            class="{{ $actionBtn }} @max-[52rem]:flex-1 border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200"
                                        >
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/>
                                            </svg>
                                            Edit
                                        </button>
                                    @endif

                                    @if($showDelete)
                                        <form
                                            action="{{ route('roles.destroy', $role) }}"
                                            method="POST"
                                            class="inline @max-[52rem]:flex-1"
                                            onsubmit="return confirmRoleDestroy(event, this, '{{ addslashes($role->name) }}', {{ $role->users_count }})"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <button
                                                type="submit"
                                                aria-label="Hapus role {{ $role->name }}"
                                                class="{{ $actionBtn }} border-rose-200 dark:border-rose-500/40 bg-white dark:bg-slate-800 hover:bg-rose-50 dark:hover:bg-rose-500/10 text-rose-600 dark:text-rose-400"
                                            >
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                                Hapus
                                            </button>
                                        </form>
                                    @endif

                                    @unless($hasAction)
                                        <span class="text-xs text-slate-400 dark:text-slate-500">—</span>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr class="@max-[52rem]:block">
                            <td colspan="7" class="py-12 text-center @max-[52rem]:block">
                                <div class="flex flex-col items-center justify-center gap-2 text-slate-400 dark:text-slate-400">
                                    <svg class="h-10 w-10 stroke-[1.25]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 00-3.741-.479 3 3 0 00-3.74 3.741m-6-6.75a3 3 0 013-3h.008a3 3 0 013 3v.008a3 3 0 01-3 3H6a3 3 0 01-3-3v-.008zm0-9.75a3 3 0 013-3h.008a3 3 0 013 3v.008a3 3 0 01-3 3H6a3 3 0 01-3-3V2.25z"/>
                                    </svg>
                                    <p class="text-sm font-medium text-slate-700 dark:text-slate-300">Belum ada role terdaftar</p>
                                    @if($canCreateRole)
                                        <button
                                            type="button"
                                            onclick="openCreateModal()"
                                            class="mt-1 text-xs font-semibold text-sky-600 dark:text-sky-400 hover:underline"
                                        >
                                            + Tambah Role Pertama
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse

                    {{-- Empty Search Result --}}
                    <tr x-show="filteredRolesCount === 0 && {{ $totalRoles }} > 0" style="display: none;" class="@max-[52rem]:block">
                        <td colspan="7" class="py-12 text-center @max-[52rem]:block">
                            <div class="flex flex-col items-center justify-center gap-2 text-slate-400 dark:text-slate-400">
                                <svg class="h-9 w-9 stroke-[1.5]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                                </svg>
                                <p class="text-sm font-medium text-slate-700 dark:text-slate-300">Tidak ada role yang cocok</p>
                                <p class="text-xs text-slate-400 dark:text-slate-400">Coba ubah kata kunci pencarian atau filter tipe.</p>
                                <button
                                    @click="searchQuery = ''; typeFilter = 'all'"
                                    type="button"
                                    class="mt-1 text-xs font-semibold text-sky-600 dark:text-sky-400 hover:underline"
                                >
                                    Reset Filter
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

</div>

{{-- ================================================ --}}
{{-- MODAL FORM: Tambah / Edit Role                   --}}
{{-- ================================================ --}}
<x-ui.modal name="role-modal" title="Form Role" maxWidth="md">
    <form id="roleForm" method="POST" action="{{ route('roles.store') }}" novalidate>
        @csrf
        <input type="hidden" name="_method" id="formMethod" value="POST">

        <div class="space-y-4">

            {{-- Nama Role --}}
            <div class="flex flex-col gap-1.5">
                <label for="roleName" class="text-xs sm:text-sm font-semibold text-slate-900 dark:text-slate-100">
                    Nama Role
                    <span class="text-rose-500 ml-0.5" aria-hidden="true">*</span>
                </label>
                <x-ui.input
                    type="text"
                    name="name"
                    id="roleName"
                    required
                    placeholder="Contoh: Supervisor Region"
                    autocomplete="off"
                    :error="$errors->has('name')"
                />
                @error('name')
                    <p class="text-xs font-medium text-rose-500 dark:text-rose-400" role="alert">{{ $message }}</p>
                @enderror
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Nama resmi yang tampil di interface pengguna.</p>
            </div>

            {{-- Kode Role --}}
            <div class="flex flex-col gap-1.5">
                <label for="roleCode" class="text-xs sm:text-sm font-semibold text-slate-900 dark:text-slate-100">
                    Kode Role
                    <span class="text-rose-500 ml-0.5" aria-hidden="true">*</span>
                </label>
                <x-ui.input
                    type="text"
                    name="code"
                    id="roleCode"
                    required
                    placeholder="Contoh: supervisor_pop"
                    pattern="[a-z0-9_]+"
                    autocomplete="off"
                    :error="$errors->has('code')"
                />
                @error('code')
                    <p class="text-xs font-medium text-rose-500 dark:text-rose-400" role="alert">{{ $message }}</p>
                @enderror
                <p class="text-[11px] text-slate-500 dark:text-slate-400" id="codeHint">
                    Huruf kecil, angka, dan underscore. Contoh: <span class="font-mono text-slate-700 dark:text-slate-300">pop_admin</span>
                </p>
            </div>

            {{-- Deskripsi --}}
            <div class="flex flex-col gap-1.5">
                <label for="roleDescription" class="text-xs sm:text-sm font-semibold text-slate-900 dark:text-slate-100">
                    Deskripsi
                    <span class="text-xs font-normal text-slate-400 dark:text-slate-400 ml-1">(opsional)</span>
                </label>
                <x-ui.textarea
                    name="description"
                    id="roleDescription"
                    rows="3"
                    placeholder="Jelaskan fungsi dan hak tanggung jawab role ini..."
                    :error="$errors->has('description')"
                />
                @error('description')
                    <p class="text-xs font-medium text-rose-500 dark:text-rose-400" role="alert">{{ $message }}</p>
                @enderror
            </div>

            {{-- Restriksi Paket per Role (Skema 1, 2026-09-12) --}}
            <div class="flex items-start gap-2 pt-1">
                <input type="checkbox" name="is_package_restricted" id="roleIsPackageRestricted" value="1"
                       class="mt-0.5 rounded border-slate-300 dark:border-slate-600 text-sky-600 focus:ring-sky-500">
                <label for="roleIsPackageRestricted" class="text-xs sm:text-sm text-slate-700 dark:text-slate-300">
                    <span class="font-semibold">Batasi pilihan paket internet</span> — role ini cuma boleh pilih paket dari daftar yang diatur Business Development di
                    <a href="{{ route('business-development.package-restrictions.index') }}" target="_blank" class="text-sky-600 dark:text-sky-400 underline">Restriksi Paket</a>.
                    Kalau daftarnya masih kosong, sementara tetap tampil semua paket aktif.
                </label>
            </div>

        </div>
    </form>

    <x-slot name="footer">
        <div class="flex items-center justify-end gap-2">
            <x-ui.button type="button" variant="secondary" @click="show = false">
                Batal
            </x-ui.button>
            <x-ui.button type="submit" form="roleForm" variant="primary" id="modalSubmitBtn">
                Simpan Role
            </x-ui.button>
        </div>
    </x-slot>
</x-ui.modal>

@section('scripts')
<script>
    function rolesManagement() {
        return {
            searchQuery: '',
            typeFilter: 'all',
            filteredRolesCount: {{ $totalRoles }},

            matchesFilter(name, code, isSystem, isProtected) {
                const q = this.searchQuery.toLowerCase().trim();
                const matchesSearch = !q || name.includes(q) || code.includes(q);

                let matchesType = true;
                if (this.typeFilter === 'system') {
                    matchesType = isSystem;
                } else if (this.typeFilter === 'custom') {
                    matchesType = !isSystem;
                } else if (this.typeFilter === 'protected') {
                    matchesType = isProtected;
                }

                const result = matchesSearch && matchesType;
                
                this.$nextTick(() => {
                    this.updateCount();
                });

                return result;
            },

            updateCount() {
                const visibleRows = document.querySelectorAll('tbody tr[x-show]:not([style*="display: none"])');
                this.filteredRolesCount = visibleRows.length;
            }
        }
    }

    function openCreateModal() {
        const form = document.getElementById('roleForm');
        form.action = '{{ route("roles.store") }}';
        document.getElementById('formMethod').value = 'POST';

        document.getElementById('roleName').value = '';
        document.getElementById('roleCode').value = '';
        document.getElementById('roleCode').readOnly = false;
        document.getElementById('roleCode').classList.remove('opacity-50', 'cursor-not-allowed', 'bg-surface-muted');
        document.getElementById('roleDescription').value = '';
        document.getElementById('roleIsPackageRestricted').checked = false;

        document.getElementById('codeHint').innerHTML =
            'Huruf kecil, angka, dan underscore. Contoh: <span class="font-mono text-slate-700 dark:text-slate-300">pop_admin</span>';
        resetFieldErrors();

        const modalTitle = document.querySelector('[id="modal-title"]');
        if (modalTitle) modalTitle.textContent = 'Tambah Role';
        document.getElementById('modalSubmitBtn').textContent = 'Simpan Role';

        window.dispatchEvent(new CustomEvent('open-modal', { detail: 'role-modal' }));
    }

    // ---- Buka modal untuk EDIT role ----
    // updateUrl dirender server (route('roles.update_role')) — dulu path dirakit
    // di sini dari id role, melanggar aturan target POST server-side.
    function openEditModal(updateUrl, name, code, description, isSystem, isPackageRestricted) {
        const form = document.getElementById('roleForm');
        form.action = updateUrl;
        document.getElementById('formMethod').value = 'PUT';

        document.getElementById('roleName').value = name;
        document.getElementById('roleCode').value = code;
        document.getElementById('roleDescription').value = description;
        document.getElementById('roleIsPackageRestricted').checked = !!isPackageRestricted;

        const codeInput = document.getElementById('roleCode');
        const codeHint  = document.getElementById('codeHint');
        if (isSystem) {
            // readonly, BUKAN disabled — input disabled gak ikut ke-submit
            // browser standar, bikin field "code" kosong pas dikirim dan
            // nabrak validasi required di server (ADHOC, 2026-09-10).
            codeInput.readOnly = true;
            codeInput.classList.add('opacity-50', 'cursor-not-allowed', 'bg-surface-muted');
            codeHint.textContent = 'Kode role sistem tidak dapat diubah.';
        } else {
            codeInput.readOnly = false;
            codeInput.classList.remove('opacity-50', 'cursor-not-allowed', 'bg-surface-muted');
            codeHint.innerHTML = 'Huruf kecil, angka, dan underscore. Contoh: <span class="font-mono text-slate-700 dark:text-slate-300">pop_admin</span>';
        }

        resetFieldErrors();

        const modalTitle = document.querySelector('[id="modal-title"]');
        if (modalTitle) modalTitle.textContent = 'Edit Role';
        document.getElementById('modalSubmitBtn').textContent = 'Perbarui Role';

        window.dispatchEvent(new CustomEvent('open-modal', { detail: 'role-modal' }));
    }

    // ---- Konfirmasi hapus role via Komponen Kustom Dialog Alert / Confirm ----
    function confirmRoleDestroy(event, form, roleName, usersCount) {
        event.preventDefault();
        if (usersCount > 0) {
            if (window.Alert) {
                window.Alert(
                    'Tidak Dapat Menghapus Role',
                    `Role "${roleName}" tidak dapat dihapus.\nMasih ada ${usersCount} user yang menggunakan role ini.\nPindahkan user ke role lain terlebih dahulu.`,
                    'error'
                );
            } else {
                alert(`Role "${roleName}" tidak dapat dihapus karena masih digunakan oleh ${usersCount} user.`);
            }
            return false;
        }
        if (window.confirmDelete) {
            window.confirmDelete(
                `Apakah Anda yakin ingin menghapus role "${roleName}"?\n\nTindakan ini tidak dapat dibatalkan.`,
                form
            );
        } else {
            if (confirm(`Apakah Anda yakin ingin menghapus role "${roleName}"?`)) {
                form.submit();
            }
        }
        return false;
    }

    // ---- Reset state error field ----
    function resetFieldErrors() {
        document.querySelectorAll('#roleForm [role="alert"]').forEach(el => el.remove());
        document.querySelectorAll('#roleForm .border-rose-500').forEach(el => {
            el.classList.remove('border-rose-500');
        });
    }

    // ---- Auto-generate kode dari nama (hanya saat tambah baru) ----
    document.getElementById('roleName')?.addEventListener('input', function () {
        const codeInput  = document.getElementById('roleCode');
        const formMethod = document.getElementById('formMethod').value;

        if (formMethod === 'POST' && !codeInput.dataset.manualEdit) {
            const generated = this.value
                .toLowerCase()
                .trim()
                .replace(/\s+/g, '_')
                .replace(/[^a-z0-9_]/g, '')
                .substring(0, 50);
            codeInput.value = generated;
        }
    });

    document.getElementById('roleCode')?.addEventListener('input', function () {
        if (document.getElementById('formMethod').value === 'POST') {
            this.dataset.manualEdit = '1';
        }
    });
</script>
@endsection

@endsection
