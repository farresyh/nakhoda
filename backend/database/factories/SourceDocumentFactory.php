<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\SourceDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SourceDocument>
 */
class SourceDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'uploaded_by' => User::factory(),
            'source_type' => 'upload',
            'original_filename' => fake()->word().'.pdf',
            'file_path' => 'source-documents/'.fake()->uuid().'.pdf',
            'mime_type' => 'application/pdf',
            'size' => fake()->numberBetween(1024, 2_000_000),
            'status' => 'pending',
            'error_message' => null,
            'extracted_text' => null,
        ];
    }
}
