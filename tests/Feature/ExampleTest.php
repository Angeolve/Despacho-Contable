<?php

namespace Tests\Feature;

use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use UsesIsolatedDatabase;

    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $this->migrateIsolatedDatabase();
        (require base_path('database/migrations/2026_12_21_000001_create_services_table.php'))->up();
        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
