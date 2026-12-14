<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\FopTask;
use App\Models\FopTaskTeam;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Services\EffectiveAccessService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaskFeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regresi audit Lighthouse /fop (2026-11-24, data 50k: skor desktop 64, TBT
 * 3,4 s, HTML 2,4 MB, TTFB ±2 s). Penyebab:
 *   1. Payload papan tim (87 tim, 545 task) ditulis DUA kali — JSON +
 *      literal JS — dan tiap task membawa string style/kelas badge sendiri.
 *   2. Tiap baris task membawa @dragstart/@dragend/@click + :class reaktif
 *      (±2.700 directive Alpine saat load).
 *   3. Tab Antrean Survey yang tersembunyi tetap ±2.300 elemen + 100 timer.
 *   4. Relasi berat (pelanggan, wilayah, teknisi) dimuat untuk SEMUA task
 *      tim — termasuk task selesai tim lampau yang tidak pernah dirender.
 */
class FopDashboardTidakMembawaPayloadGandaTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(TaskFeatureSeeder::class);

        $this->pop = Pop::create([
            'code' => 'SMN', 'pop_code' => 'SMN', 'registration_prefix' => 'C', 'cid_prefix' => 'D',
            'name' => 'Region Sooko', 'type' => 'cabang', 'status' => 'active',
        ]);

        $ownerRole = Role::firstOrCreate(['code' => 'owner'], ['name' => 'Owner']);
        $this->owner = User::factory()->create(['role_id' => $ownerRole->id]);
        app(EffectiveAccessService::class)->clearCache($this->owner);
        $this->owner->roleScopes()->create(['role_id' => $ownerRole->id, 'scope_type' => ScopeType::ALL_POP->value]);
    }

    private function makeTask(FopTaskTeam $team, string $number, TaskStatus $status): FopTask
    {
        return FopTask::create([
            'task_number' => $number,
            'tugas' => 'Perbaikan '.$number,
            'category' => TaskType::MAINTENANCE->value,
            'status' => $status->value,
            'task_date' => $team->work_date,
            'customer_id' => Customer::factory()->create(['pop_id' => $this->pop->id])->id,
            'pop_id' => $this->pop->id,
            'team_id' => $team->id,
            'created_by' => $this->owner->id,
        ]);
    }

    private function makeTeam(string $name, Carbon $date): FopTaskTeam
    {
        return FopTaskTeam::create(['name' => $name, 'work_date' => $date->copy()->startOfDay(), 'created_by' => $this->owner->id]);
    }

    public function test_payload_tim_dikirim_sekali_tanpa_style_per_task(): void
    {
        $team = $this->makeTeam('Tim Hari Ini', now());
        $task = $this->makeTask($team, 'TFOP-PAYLOAD-0001', TaskStatus::TERJADWAL);
        $this->makeTask($this->makeTeam('Tim Kedua', now()), 'TFOP-PAYLOAD-0002', TaskStatus::TERJADWAL);

        $html = $this->actingAs($this->owner)->get(route('fop.dashboard'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '"fop_task_id":'.$task->id), 'Payload papan tim ter-embed lebih dari sekali.');
        $this->assertStringContainsString('teamsData: [],', $html);

        preg_match('#<script type="application/json" id="fop-teams-json">(.*?)</script>#s', $html, $m);
        $taskPayload = json_decode($m[1], true)[0]['tasks'][0];
        $this->assertArrayNotHasKey('status_style', $taskPayload);
        $this->assertArrayNotHasKey('badge_classes', $taskPayload);
        $this->assertStringContainsString('taskStatusStyles: {', $html);
        $this->assertStringContainsString('categoryBadges: {', $html);
    }

    public function test_baris_task_papan_tanpa_directive_alpine_per_baris(): void
    {
        $team = $this->makeTeam('Tim Hari Ini', now());
        $task = $this->makeTask($team, 'TFOP-BARIS-0001', TaskStatus::TERJADWAL);
        $this->makeTask($this->makeTeam('Tim Kedua', now()), 'TFOP-BARIS-0002', TaskStatus::TERJADWAL);

        $html = $this->actingAs($this->owner)->get(route('fop.dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<div draggable="true"\s+data-board-task="'.$task->id.'"\s+data-tugas="Perbaikan TFOP-BARIS-0001"\s+data-draggable\s+class="#', $html);
        $this->assertStringNotContainsString('startTaskDrag($event, '.$task->id, $html);
        $this->assertStringNotContainsString('openMobileSwitchTeamModal('.$task->id, $html);
        $this->assertStringContainsString('@dragstart="onBoardDragStart($event, '.$team->id.')"', $html);
        $this->assertStringContainsString('@click="onBoardClick($event, '.$team->id.')"', $html);
        $this->assertStringContainsString('<use href="#fop-icon-switch"/>', $html);
    }

    public function test_tab_antrean_survey_dipasang_saat_dibuka_dan_tetap_bisa_disegarkan(): void
    {
        $html = $this->actingAs($this->owner)->get(route('fop.dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<template x-if="surveyMounted">\s*<div class="flex flex-col gap-3">.*?id="antrian-survey-container"#s', $html);
        // Container survey ada di dalam <template> pada halaman hasil fetch —
        // refresh realtime wajib mencarinya di template.content juga.
        $this->assertStringContainsString('const newEl = this.findInFetchedDoc(doc, id);', $html);
        $this->assertStringContainsString('if (!this.surveyMounted) this.surveyStale = true;', $html);
    }

    public function test_relasi_berat_hanya_dimuat_untuk_task_yang_dirender(): void
    {
        $lampau = $this->makeTeam('Tim Kemarin', now()->subDay());
        $aktif = $this->makeTask($lampau, 'TFOP-LOAD-0001', TaskStatus::TERJADWAL);
        $selesai = $this->makeTask($lampau, 'TFOP-LOAD-0002', TaskStatus::SELESAI);

        // Eager load menulis id mentah ke SQL (whereIntegerInRaw), bukan binding.
        $customerBindings = [];
        DB::listen(function ($query) use (&$customerBindings) {
            if (preg_match('/from [`"]customers[`"] where [`"]customers[`"]\.[`"]id[`"] in \(([^)]*)\)/i', $query->sql, $m)) {
                $ids = array_map('intval', array_filter(array_map('trim', explode(',', $m[1])), 'is_numeric'));
                $customerBindings = array_merge($customerBindings, $ids, array_map('intval', $query->bindings));
            }
        });

        $this->actingAs($this->owner)->get(route('fop.dashboard'))
            ->assertOk()
            ->assertSee('1/2 Selesai', false); // progres tetap dari SEMUA task tim

        $this->assertContains($aktif->customer_id, $customerBindings);
        $this->assertNotContains($selesai->customer_id, $customerBindings, 'Pelanggan task selesai tim lampau (tak dirender) ikut dimuat.');
    }
}
