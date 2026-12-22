<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class AdminVisualPreviewTest extends TestCase
{
    use UsesIsolatedDatabase;

    public function test_export_isolated_admin_preview(): void
    {
        $this->migrateIsolatedDatabase();
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create([
            'name' => 'Elisa', 'last_name' => 'Pérez Gómez',
            'email' => 'admin-preview@example.test',
            'role_id' => Role::where('name', Role::ADMINISTRADOR)->sole()->id,
            'email_verified_at' => now(),
        ]);
        $html = $this->actingAs($user)->get('/administrador')->assertOk()->getContent();
        $publicUrl = 'file:///'.str_replace('\\', '/', public_path()).'/';
        $html = str_replace(['http://localhost/', 'http://wbalance.test/'], $publicUrl, $html);
        $html = str_replace('href="/build/', 'href="'.$publicUrl.'build/', $html);
        $html = str_replace('src="/build/', 'src="'.$publicUrl.'build/', $html);
        $html = str_replace('src="/images/', 'src="'.$publicUrl.'images/', $html);
        $directory = storage_path('app/private/previews/admin');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        file_put_contents($directory.'/home.html', $html);
    }

    public function test_export_isolated_catalog_previews(): void
    {
        $this->migrateIsolatedDatabase();
        (require base_path('database/migrations/2026_12_21_000001_create_services_table.php'))->up();
        $this->seed(RoleSeeder::class);
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create([
            'name' => 'Elisa', 'last_name' => 'Pérez Gómez',
            'email' => 'catalog-preview@example.test',
            'role_id' => Role::where('name', Role::ADMINISTRADOR)->sole()->id,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($user);
        $basic = Service::where('code', 'basic_package')->sole();
        $paths = [
            'catalog-list' => route('admin.services'),
            'catalog-package' => route('admin.services.show', $basic),
            'catalog-form' => route('admin.services.edit', $basic),
        ];
        $publicUrl = 'file:///'.str_replace('\\', '/', public_path()).'/';
        $directory = storage_path('app/private/previews/admin');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        foreach ($paths as $name => $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $html = str_replace(['http://localhost/', 'http://wbalance.test/'], $publicUrl, $html);
            file_put_contents($directory.'/'.$name.'.html', $html);
        }
    }
}
