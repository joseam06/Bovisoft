<?php
namespace Tests\Feature;
use App\Models\User;
use App\Services\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Notification};
use Tests\FincasTestCase;
use Tests\Support\PerformanceDataset;

// Explicit opt-in: never adds load to an ordinary regression run.
final class SearchPerformanceTest extends FincasTestCase {
    use RefreshDatabase;
    public function test_focused_search_measurements():void {
        if(!getenv('BOVISOFT_MEASURE_SEARCH'))$this->markTestSkipped('Medición bajo demanda en base desechable.');
        Notification::fake();$user=User::factory()->create();$dataset=new PerformanceDataset($user);$samples=[];
        foreach([1,25,100,500,2000] as $volume){
            $dataset->grow($volume);
            foreach(['animal'=>['q'=>'PERF-A-1','module'=>'animales'],'all'=>['q'=>'PERF']] as $kind=>$input){
                app(GlobalSearch::class)->query($user,$input);$times=[];
                for($i=0;$i<3;$i++){
                    DB::flushQueryLog();DB::enableQueryLog();$start=hrtime(true);
                    $result=app(GlobalSearch::class)->query($user,$input);$times[]=(hrtime(true)-$start)/1e6;$queries=count(DB::getQueryLog());DB::disableQueryLog();
                }
                sort($times);$this->assertNotEmpty($result['records']);
                $samples[]=['animals'=>$volume,'query'=>$kind,'median_ms'=>round($times[1],2),'queries'=>$queries,'bytes'=>strlen(json_encode($result))];
            }
        }
        $label=getenv('BOVISOFT_MEASURE_SEARCH');if(!in_array($label,['before','after']))throw new \RuntimeException('Etiqueta no válida');
        $result=['engine'=>DB::connection()->getDriverName(),'version'=>DB::selectOne('SELECT VERSION() AS version')->version,'samples'=>$samples];
        file_put_contents(sys_get_temp_dir().'/bovisoft-search-'.$label.'.json',json_encode($result,JSON_PRETTY_PRINT));
        echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;
    }
}
