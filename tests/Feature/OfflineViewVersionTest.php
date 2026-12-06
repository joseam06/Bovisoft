<?php

namespace Tests\Feature;

use App\Http\Controllers\OfflineReadController;
use Illuminate\Support\Facades\File;
use Tests\FincasTestCase;

final class OfflineViewVersionTest extends FincasTestCase
{
    public function test_blade_only_changes_refresh_the_version_without_changing_cached_resource_urls(): void
    {
        $controller = app(OfflineReadController::class);
        $baseline = $controller->assets()->getData(true);
        $this->assertSame($baseline, $controller->assets()->getData(true));
        // Virtual Blade tree: never edit a real view while an ordinary local server is running.
        $originalRoot = base_path();
        $originalPublic = public_path();
        $folder = sys_get_temp_dir().'/bovisoft-view-version-'.bin2hex(random_bytes(8));
        File::makeDirectory($folder, 0700, true);
        try {
            File::copyDirectory(resource_path('views'), $folder.'/resources/views');
            $this->app->usePublicPath($originalPublic);
            $this->app->setBasePath($folder);
            $this->assertSame($baseline, $controller->assets()->getData(true));
            $targets=['dashboard.blade.php','components/global-search.blade.php','components/pwa-install.blade.php','components/pwa-head.blade.php'];
            foreach (['dashboard/overview.blade.php','components/dashboard-metric.blade.php'] as $optional) if (File::exists(resource_path('views/'.$optional))) $targets[]=$optional;
            foreach ($targets as $view) {
                $path = resource_path('views/'.$view);
                $original = File::get($path);
                File::append($path, '\n<!-- fictional view-only update -->');
                $updated = $controller->assets()->getData(true);
                $this->assertNotSame($baseline['version'], $updated['version'], $view);
                $this->assertSame($baseline['urls'], $updated['urls']);
                File::put($path, $original);
                $this->assertSame($baseline['version'], $controller->assets()->getData(true)['version']);
            }
        } finally {
            $this->app->setBasePath($originalRoot);
            $resolved = realpath($folder);
            $prefix = rtrim(realpath(sys_get_temp_dir()), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'bovisoft-view-version-';
            if (!$resolved || !str_starts_with($resolved, $prefix)) throw new \RuntimeException('Directorio temporal inesperado');
            File::deleteDirectory($resolved);
        }
    }
}
