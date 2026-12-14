<?php

namespace Tests\Feature;

use App\Enums\NotificationType;
use App\Enums\ScopeType;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AppNotification;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaskFeatureSeeder;
use Database\Seeders\WorkflowTransitionPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\TestCase;

class NotificationDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $fopUser;

    protected User $fopUser2;

    protected User $techUser;

    protected Pop $pop1;

    protected Pop $pop2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(TaskFeatureSeeder::class);
        $this->seed(WorkflowTransitionPermissionSeeder::class);

        $this->pop1 = Pop::create([
            'code' => 'PON1',
            'pop_code' => 'PON1',
            'registration_prefix' => 'A',
            'cid_prefix' => 'B',
            'name' => 'Region Ponorogo 1',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $this->pop2 = Pop::create([
            'code' => 'PON2',
            'pop_code' => 'PON2',
            'registration_prefix' => 'X',
            'cid_prefix' => 'Y',
            'name' => 'Region Ponorogo 2',
            'type' => 'cabang',
            'status' => 'active',
        ]);

        $fopRole = Role::where('code', 'fop')->first();
        $techRole = Role::where('code', 'teknisi')->first();

        // FOP User 1 (Region 1)
        $this->fopUser = User::factory()->create();
        $this->fopUser->role_id = $fopRole->id;
        $this->fopUser->save();
        $scope1 = $this->fopUser->roleScopes()->create([
            'role_id' => $fopRole->id,
            'scope_type' => ScopeType::SELECTED_POP->value,
        ]);
        $scope1->targets()->create([
            'pop_id' => $this->pop1->id,
        ]);

        // FOP User 2 (Region 2)
        $this->fopUser2 = User::factory()->create();
        $this->fopUser2->role_id = $fopRole->id;
        $this->fopUser2->save();
        $scope2 = $this->fopUser2->roleScopes()->create([
            'role_id' => $fopRole->id,
            'scope_type' => ScopeType::SELECTED_POP->value,
        ]);
        $scope2->targets()->create([
            'pop_id' => $this->pop2->id,
        ]);

        // Technician User (Region 1)
        $this->techUser = User::factory()->create();
        $this->techUser->role_id = $techRole->id;
        $this->techUser->save();
        $scopeTech = $this->techUser->roleScopes()->create([
            'role_id' => $techRole->id,
            'scope_type' => ScopeType::SELECTED_POP->value,
        ]);
        $scopeTech->targets()->create([
            'pop_id' => $this->pop1->id,
        ]);
    }

    public function test_user_can_access_notifications_dashboard(): void
    {
        $response = $this->actingAs($this->fopUser)
            ->get('/notifications');

        $response->assertStatus(200);
        $response->assertViewIs('notifications.index');
    }

    public function test_fop_can_only_see_notifications_within_their_pop_scope(): void
    {
        // Notification 1: for tech in Region 1
        $this->techUser->notify(new AppNotification(
            title: 'Notif Region 1',
            message: 'Ini Notif Region 1',
            type: NotificationType::INFO
        ));

        // Notification 2: for FOP 2 in Region 2
        $this->fopUser2->notify(new AppNotification(
            title: 'Notif Region 2',
            message: 'Ini Notif Region 2',
            type: NotificationType::ERROR
        ));

        // FOP User (Region 1) should see Notif Region 1 but NOT Notif Region 2
        $response = $this->actingAs($this->fopUser)->get('/notifications');
        $response->assertSee('Notif Region 1');
        $response->assertDontSee('Notif Region 2');

        // FOP User 2 (Region 2) should see Notif Region 2 but NOT Notif Region 1
        $response2 = $this->actingAs($this->fopUser2)->get('/notifications');
        $response2->assertSee('Notif Region 2');
        $response2->assertDontSee('Notif Region 1');
    }

    public function test_notifications_can_be_filtered(): void
    {
        // Create an info notification
        $this->fopUser->notify(new AppNotification(
            title: 'Info Alert',
            message: 'Message 1',
            type: NotificationType::INFO
        ));

        // Create a success notification
        $this->fopUser->notify(new AppNotification(
            title: 'Success Alert',
            message: 'Message 2',
            type: NotificationType::SUCCESS
        ));

        // Test filter by type = info
        $response = $this->actingAs($this->fopUser)->get('/notifications?type=info');
        $response->assertSee('Info Alert');
        $response->assertViewHas('notifications', fn ($notifs) => $notifs->count() === 1 && $notifs->first()->data['title'] === 'Info Alert');

        // Test filter by type = success
        $response = $this->actingAs($this->fopUser)->get('/notifications?type=success');
        $response->assertSee('Success Alert');
        $response->assertViewHas('notifications', fn ($notifs) => $notifs->count() === 1 && $notifs->first()->data['title'] === 'Success Alert');
    }

    public function test_can_toggle_notification_read_unread_status(): void
    {
        $this->fopUser->notify(new AppNotification(
            title: 'Unread Alert',
            message: 'Test Message',
            type: NotificationType::INFO
        ));

        $notification = DatabaseNotification::first();
        $this->assertNull($notification->read_at);

        // Mark as read
        $response = $this->actingAs($this->fopUser)
            ->post("/notifications/{$notification->id}/read");

        $response->assertStatus(200);
        $this->assertNotNull($notification->refresh()->read_at);

        // Mark as unread
        $response = $this->actingAs($this->fopUser)
            ->post("/notifications/{$notification->id}/unread");

        $response->assertStatus(200);
        $this->assertNull($notification->refresh()->read_at);
    }
}
