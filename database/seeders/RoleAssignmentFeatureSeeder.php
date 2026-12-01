<?php

namespace Database\Seeders;

use App\Services\RoleAssignmentFeatureService;
use Illuminate\Database\Seeder;

/**
 * Izin "Tetapkan Role" per role (users_assign_role.{kode}.assign). Idempoten.
 * Logika ada di RoleAssignmentFeatureService — seeder ini cuma pemanggilnya.
 */
class RoleAssignmentFeatureSeeder extends Seeder
{
    public function run(): void
    {
        app(RoleAssignmentFeatureService::class)->syncAll();
    }
}
