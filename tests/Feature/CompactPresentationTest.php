<?php
namespace Tests\Feature;
use App\Models\{Actividad,Animal,Finca,User};
use App\Services\ReproductionReadModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\FincasTestCase;
class CompactPresentationTest extends FincasTestCase
{
    use RefreshDatabase;
    public function test_preview_totals_and_compact_reproduction_preserve_authorization():void
    {
        $this->withoutVite();$a=User::factory()->create();$b=User::factory()->create();
        $f=Finca::create(['user_id'=>$a->id,'codigo'=>'CP-F','nombre'=>'Propia','activa'=>true]);
        $g=Finca::create(['user_id'=>$b->id,'codigo'=>'CP-G','nombre'=>'Ajena','activa'=>true]);
        $animal=Animal::create(['user_id'=>$a->id,'finca_id'=>$f->id,'codigo'=>'CP-A','nombre'=>'Propia','sexo'=>'hembra','tipo'=>'vaca','estado'=>'activo','observaciones'=>'Texto que no necesita el listado']);
        Animal::create(['user_id'=>$b->id,'finca_id'=>$g->id,'codigo'=>'CP-B','nombre'=>'Privado','sexo'=>'hembra','tipo'=>'vaca']);
        for($i=0;$i<8;$i++)Actividad::create(['user_id'=>$a->id,'finca_id'=>$f->id,'codigo'=>'CP-C-'.$i,'titulo'=>'Actividad '.$i,'categoria'=>'personalizada','fecha'=>today()->addDay(),'estado'=>'pendiente','repeticion'=>'ninguna','zona_horaria'=>'America/Bogota']);
        $this->actingAs($a);$summary=$this->get('/dashboard')->assertOk()->viewData('summary');$this->assertSame(8,$summary['agenda_counts']['proximos']);$this->assertCount(4,$summary['agenda']['proximos']);
        $model=app(ReproductionReadModel::class)->forUser($a)['model'];$this->assertCount(1,$model['animales']);$this->assertSame($animal->client_uuid,$model['animales'][0]['record_uuid']);$this->assertArrayNotHasKey('observaciones',$model['animales'][0]);$this->assertStringNotContainsString('Privado',json_encode($model));
        $this->get('/calendario?desde='.today()->toDateString().'&hasta='.today()->addDays(2)->toDateString())->assertOk();
    }
}
