<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $filename = fake()->slug().'.txt';

        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'description' => fake()->optional()->sentence(),
            'original_filename' => $filename,
            'disk_path' => 'documents/'.$filename,
            'mime_type' => 'text/plain',
            'byte_size' => fake()->numberBetween(100, 10_000),
            'status' => DocumentStatus::Pending,
            'error_code' => null,
            'processed_at' => null,
        ];
    }

    public function ready(): static
    {
        return $this->state(fn () => [
            'status' => DocumentStatus::Ready,
            'processed_at' => now(),
        ]);
    }
}
