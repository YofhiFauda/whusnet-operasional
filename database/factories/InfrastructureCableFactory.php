<?php

namespace Database\Factories;

use App\Enums\CableStatus;
use App\Models\InfrastructureCable;
use App\Models\NetworkNode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InfrastructureCable>
 */
class InfrastructureCableFactory extends Factory
{
    protected $model = InfrastructureCable::class;

    /**
     * Default tanpa ujung — test wajib memberi `between()` supaya kedua ujung
     * benar-benar satu Cabang dengan `pop_id` (penjaga ada di Service, bukan
     * di factory).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->bothify('KBL-####'),
            'status' => CableStatus::RENCANA,
        ];
    }

    public function between(NetworkNode $endA, NetworkNode $endB, int $cabangId): static
    {
        return $this->state(fn (): array => [
            'pop_id' => $cabangId,
            'end_a_node_id' => $endA->id,
            'end_b_node_id' => $endB->id,
        ]);
    }

    public function active(): static
    {
        return $this->state(fn (): array => ['status' => CableStatus::AKTIF]);
    }
}
