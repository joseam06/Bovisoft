<?php

// Measures only the existing explicitly disposable local performance database.
require dirname(__DIR__, 2).'/vendor/autoload.php';
use App\Models\User;
use App\Services\GlobalSearch;
use Illuminate\Support\Facades\DB;
use Tests\Support\FincasApplication;
use Tests\Support\PerformanceDataset;

$settings = json_decode(file_get_contents(sys_get_temp_dir().'/bovisoft-performance-runtime.json'), true, flags: JSON_THROW_ON_ERROR);
if (!in_array($settings['engine'], ['mysql','pgsql'], true) || !preg_match('/^bovisoft_test_piloto_[a-f0-9]{16}$/', $settings['database'])) throw new RuntimeException('Solo bases locales desechables');
putenv('BOVISOFT_TEST_ENGINE='.$settings['engine']);
putenv('BOVISOFT_TEST_DATABASE='.$settings['database']);
FincasApplication::create();
$user = User::where('email','performance@example.test')->firstOrFail();
if (DB::table('animales')->where('user_id',$user->id)->count()!==100) throw new RuntimeException('Prepara una base desechable nueva con exactamente 100 animales antes de medir');
$dataset = new PerformanceDataset($user);
$results = [];
foreach ([100,500,2000] as $volume) {
    $dataset->grow($volume);
    foreach (['exact'=>['q'=>'PERF-A-100','module'=>'animales'], 'all'=>['q'=>'PERF'], 'invalid_date'=>['q'=>'2026-99-99']] as $name=>$input) {
        $samples = [];
        // Warm once, then keep three short comparable samples.
        app(GlobalSearch::class)->query($user,$input);
        for ($i=0;$i<3;$i++) {
            DB::flushQueryLog(); DB::enableQueryLog(); memory_reset_peak_usage();
            $start = hrtime(true); $response = app(GlobalSearch::class)->query($user,$input);
            $samples[] = round((hrtime(true)-$start)/1e6,2);
            $queries = count(DB::getQueryLog()); DB::disableQueryLog();
            $memory = round(memory_get_peak_usage(true)/1048576,2);
        }
        sort($samples);
        if (count($response['records'])>20 || $name==='exact' && ($response['records'][0]['codigo']??null)!=='PERF-A-100' || $name==='invalid_date' && $response['total']!==0) throw new RuntimeException('Resultado de búsqueda inesperado');
        $results[] = ['animals'=>$volume,'query'=>$name,'median_ms'=>$samples[1],'queries'=>$queries,'peak_mib'=>$memory,'response_bytes'=>strlen(json_encode($response)),'total'=>$response['total']];
    }
}
echo json_encode(['engine'=>$settings['engine'],'server'=>DB::selectOne('SELECT VERSION() AS version')->version,'samples'=>$results], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
