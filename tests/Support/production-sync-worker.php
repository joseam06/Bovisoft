<?php

use App\Models\User;
use App\Services\ProductionSyncService;
use Tests\Support\FincasApplication;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$path = $argv[1];
$job = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
FincasApplication::create();
$user = User::findOrFail($job['user_id']);
touch($path.'.ready');
$deadline = microtime(true) + 20;
while (! file_exists($job['barrier'])) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('No llegó la señal de inicio concurrente.');
    }
    usleep(10000);
}
if (isset($job['administrative'])) {
    // Test-only consumers reuse the same real-process barrier and isolated DB.
    try {
        match ($job['administrative']) {
            'accept' => app(\App\Services\FarmInvitations::class)->resolve($user, $job['invitation'], true),
            'restore' => app(\App\Services\FarmTrash::class)->restore($user, $job['module'], $job['uuid'], $job['version']),
            'purge' => app(\App\Services\FarmTrash::class)->purge($user, $job['module'], $job['uuid'], $job['version'], $job['code']),
            default => throw new \InvalidArgumentException('Unknown test action'),
        };
        $result = ['status'=>200];
    } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
        $result = ['status'=>404];
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
        $result = ['status'=>$error->getStatusCode()];
    } catch (\Illuminate\Validation\ValidationException) {
        $result = ['status'=>422];
    }
} else $result = ($job['workspace'] ?? false)
    ? app(\App\Services\WorkspaceSync::class)->apply($user, $job['device_uuid'], $job['operation'])
    : app(ProductionSyncService::class)->applyOperation($user, $job['device_uuid'], $job['operation']);
echo json_encode($result, JSON_THROW_ON_ERROR);
