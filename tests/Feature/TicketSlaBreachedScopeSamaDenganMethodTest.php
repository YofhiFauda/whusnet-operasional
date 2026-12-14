<?php

namespace Tests\Feature;

use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\Pop;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SLA Health Index dashboard FOP menghitung tiket terlambat lewat scope SQL
 * `Ticket::slaBreached()` (dulu: hidrasi semua tiket terbuka + filter
 * `isSlaBreached()` di PHP — 7.876 tiket di data 50k). Dua aturan itu wajib
 * selalu memberi jawaban yang sama untuk tiket yang sama.
 */
class TicketSlaBreachedScopeSamaDenganMethodTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: ?string, 1: ?string}>
     */
    public static function kasusSla(): array
    {
        // [sla_deadline_at relatif sekarang, resolved_at relatif sekarang]
        return [
            'tanpa SLA (data lama)' => [null, null],
            'tanpa SLA tapi sudah resolved' => [null, '-1 hour'],
            'berjalan, deadline sudah lewat' => ['-2 hours', null],
            'berjalan, deadline belum lewat' => ['+2 hours', null],
            'resolved sesudah deadline' => ['-3 hours', '-1 hour'],
            'resolved sebelum deadline' => ['-1 hour', '-3 hours'],
            'resolved sebelum deadline, deadline masih nanti' => ['+3 hours', '-1 hour'],
            'resolved tepat di deadline' => ['-2 hours', '-2 hours'],
        ];
    }

    #[DataProvider('kasusSla')]
    public function test_scope_sla_breached_sama_dengan_is_sla_breached(?string $deadline, ?string $resolved): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-24 10:00:00'));

        $pop = Pop::create(['code' => 'SLA', 'name' => 'Region SLA', 'type' => 'cabang', 'status' => 'active']);
        $customer = Customer::factory()->create(['pop_id' => $pop->id]);

        $ticket = Ticket::create([
            'ticket_number' => 'TKT-SLA-0001',
            'type' => TaskType::MAINTENANCE->value,
            'customer_id' => $customer->id,
            'pop_id' => $pop->id,
            'detail_keluhan' => 'Uji SLA',
            'priority' => 'High',
            'created_by' => User::factory()->create()->id,
        ]);
        $ticket->forceFill([
            'sla_deadline_at' => $deadline ? now()->modify($deadline) : null,
            'resolved_at' => $resolved ? now()->modify($resolved) : null,
        ])->saveQuietly();

        $ticket->refresh();

        $this->assertSame(
            $ticket->isSlaBreached(),
            Ticket::whereKey($ticket->id)->slaBreached()->exists(),
            'Scope slaBreached() menyimpang dari isSlaBreached().'
        );
    }
}
