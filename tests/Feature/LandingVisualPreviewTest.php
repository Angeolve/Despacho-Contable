<?php

namespace Tests\Feature;

use App\Models\Service;
use Database\Seeders\CatalogSeeder;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class LandingVisualPreviewTest extends TestCase
{
    use UsesIsolatedDatabase;

    public function test_export_isolated_landing_preview(): void
    {
        $this->migrateIsolatedDatabase();
        (require base_path('database/migrations/2026_12_21_000001_create_services_table.php'))->up();
        $this->seed(CatalogSeeder::class);

        $html = $this->get('/')->assertOk()->getContent();
        $publicUrl = 'file:///'.str_replace('\\', '/', public_path()).'/';
        $html = str_replace(['http://localhost/', 'http://wbalance.test/'], $publicUrl, $html);
        $directory = storage_path('app/private/previews/landing');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        file_put_contents($directory.'/catalog.html', $html);
        $this->assertFileExists($directory.'/catalog.html');

        Service::query()->where('publication_type', Service::INDIVIDUAL)
            ->whereNotIn('code', ['annual_return', 'fiscal_advice'])->update(['is_active' => false]);
        $few = str_replace(['http://localhost/', 'http://wbalance.test/'], $publicUrl, $this->get('/')->assertOk()->getContent());
        file_put_contents($directory.'/catalog-two.html', $few);
        Service::query()->where('code', 'fiscal_advice')->update(['is_active' => false]);
        $single = str_replace(['http://localhost/', 'http://wbalance.test/'], $publicUrl, $this->get('/')->assertOk()->getContent());
        file_put_contents($directory.'/catalog-one.html', $single);
        $this->assertFileExists($directory.'/catalog-two.html');
        $this->assertFileExists($directory.'/catalog-one.html');
    }
}
