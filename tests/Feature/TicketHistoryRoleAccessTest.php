<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Arsip Ticketing (History/Selesai/Dibatalkan) punya permission sendiri dan tidak boleh
 * menumpang `tickets.view` (Pusat Gangguan) maupun halaman Worksheet Helpdesk (`tickets.create`).
 */
class TicketHistoryRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->role = Role::create(['name' => 'Arsip Tiket', 'code' => 'arsip_tiket', 'is_system' => false]);
        $this->role->permissions()->sync([
            Permission::where('code', 'tickets.history.view')->firstOrFail()->id,
        ]);
    }

    private function userWithRole(Role $role): User
    {
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        UserRoleScope::create(['user_id' => $user->id, 'role_id' => $role->id, 'scope_type' => ScopeType::ALL_POP]);

        return $user;
    }

    #[Test]
    public function history_only_role_can_open_history_and_sidebar_hides_worksheet_helpdesk(): void
    {
        $user = $this->userWithRole($this->role);

        $this->actingAs($user)
            ->get(route('tickets.history'))
            ->assertOk()
            ->assertSee('History Ticketing')
            ->assertDontSee('<span>Worksheet Helpdesk</span>', false);
    }

    #[Test]
    public function history_only_role_gets_403_on_worksheet_helpdesk(): void
    {
        $user = $this->userWithRole($this->role);

        $this->actingAs($user)
            ->get(route('tickets.create'))
            ->assertForbidden();
    }

    /**
     * Bug 2026-12-01: tickets.view memunculkan link Worksheet Helpdesk di sidebar, padahal
     * halamannya butuh tickets.create → klik langsung 403. Link harus ikut gerbang route.
     */
    #[Test]
    public function ticket_view_alone_does_not_show_worksheet_helpdesk_link(): void
    {
        $this->role->permissions()->attach(Permission::where('code', 'tickets.view')->firstOrFail()->id);
        $user = $this->userWithRole($this->role);

        $this->actingAs($user)
            ->get(route('tickets.history'))
            ->assertOk()
            ->assertDontSee('<span>Worksheet Helpdesk</span>', false);
    }

    #[Test]
    public function history_checkbox_is_independent_of_ticket_view_in_matrix(): void
    {
        $owner = User::factory()->create([
            'role_id' => Role::where('code', 'owner')->firstOrFail()->id,
            'status' => 'active',
        ]);

        $html = $this->actingAs($owner)
            ->get(route('roles.matrix', $this->role))
            ->assertOk()
            ->getContent();

        $pos = strpos($html, 'data-perm-code="tickets.history.view"');
        $this->assertNotFalse($pos, 'Checkbox tickets.history.view harus tampil di matrix.');
        $this->assertStringContainsString('data-independent-channel="true"', substr($html, $pos, 900));
    }

    /**
     * Mencentang History saja tidak boleh diam-diam ikut mencentang `tickets.view`.
     */
    #[Test]
    public function saving_history_alone_does_not_auto_grant_ticket_view(): void
    {
        $owner = User::factory()->create([
            'role_id' => Role::where('code', 'owner')->firstOrFail()->id,
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->put(route('roles.update', $this->role), [
                'permissions' => [Permission::where('code', 'tickets.history.view')->firstOrFail()->id],
            ])
            ->assertSessionHasNoErrors();

        $codes = $this->role->fresh()->permissions()->pluck('permissions.code')->all();
        $this->assertContains('tickets.history.view', $codes);
        $this->assertNotContains('tickets.view', $codes);
    }
}
