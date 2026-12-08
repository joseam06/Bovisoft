<?php
namespace Tests\Feature;
use App\Models\{Animal,Finca,Reproduccion,User};
use App\Services\{CalendarEvents,CalendarReadSources};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\FincasTestCase;
class CalendarReadSourcesTest extends FincasTestCase
{
    use RefreshDatabase;
    public function test_reusing_rows_preserves_original_farm_filters_and_rejects_another_owner():void
    {
        $a=User::factory()->create();$b=User::factory()->create();
        $f=Finca::create(['user_id'=>$a->id,'codigo'=>'CS-F','nombre'=>'Origen','activa'=>true]);$g=Finca::create(['user_id'=>$a->id,'codigo'=>'CS-G','nombre'=>'Destino','activa'=>true]);
        $animal=Animal::create(['user_id'=>$a->id,'finca_id'=>$g->id,'codigo'=>'CS-A','sexo'=>'hembra','tipo'=>'vaca']);
        foreach([['monta',$f,today()->subDays(20),null],['diagnostico',$g,today()->subDay(),'positivo']] as [$type,$farm,$date,$result])Reproduccion::create(['user_id'=>$a->id,'finca_id'=>$farm->id,'animal_id'=>$animal->id,'codigo'=>'CS-'.$type,'tipo'=>$type,'fecha'=>$date,'resultado'=>$result,'dias_gestacion'=>283]);
        $sources=new CalendarReadSources($a->id,collect(),collect(),Reproduccion::where('user_id',$a->id)->toBase()->get());$service=app(CalendarEvents::class);
        foreach([[],['finca_id'=>$f->id],['finca_id'=>$g->id]] as $filter){$filter+=['_planning_only'=>true];$this->assertSame($service->forUser($a,today()->toDateString(),today()->addDays(14)->toDateString(),$filter),$service->forUser($a,today()->toDateString(),today()->addDays(14)->toDateString(),$filter,$sources));}
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);$service->forUser($b,today()->toDateString(),today()->addDay()->toDateString(),[],$sources);
    }
}
