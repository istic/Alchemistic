<?php

namespace Database\Factories;

use App\Models\PendingServiceRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PendingServiceRole>
 */
class PendingServiceRoleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service' => 'fake',
            'resource_id' => '1',
            'resource_label' => 'One',
            'role' => 'editor',
        ];
    }
}
