<?php
namespace Tests\Feature;
use App\Models\{Animal,Finca,Potrero,Salud,User};
use App\Http\Controllers\AlertaController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\FincasTestCase;
class ReadProjectionTest extends FincasTestCase
{
    use RefreshDatabase;
    public function test_farm_counts_are_batched_and_authorized_and_alert_dates_are_unchanged():void
    {
        $this->withoutVite();$a=User::factory()->create();$b=User::factory()->create();
        $f=Finca::create(['user_id'=>$a->id,'codigo'=>'COUNT-F','nombre'=>'Propia','activa'=>true]);
        Finca::create(['user_id'=>$a->id,'codigo'=>'COUNT-G','nombre'=>'Otra propia','activa'=>true]);
        $animal=Animal::create(['user_id'=>$a->id,'finca_id'=>$f->id,'codigo'=>'COUNT-A','nombre'=>'Propio','tipo'=>'vaca','sexo'=>'hembra']);
        Animal::create(['user_id'=>$b->id,'finca_id'=>$f->id,'codigo'=>'COUNT-B','nombre'=>'Ajeno','tipo'=>'vaca','sexo'=>'hembra']);
        Potrero::create(['user_id'=>$a->id,'finca_id'=>$f->id,'codigo'=>'COUNT-P','nombre'=>'Propio','estado'=>'activo']);
        $this->actingAs($a);DB::enableQueryLog();DB::flushQueryLog();
        $response=$this->get('/fincas')->assertOk()->assertDontSee('Ajeno');$queries=count(DB::getQueryLog());DB::disableQueryLog();
        $farm=$response->viewData('fincas')->firstWhere('id',$f->id);$this->assertSame(1,$farm->total_animales);$this->assertSame(1,$farm->total_potreros);$this->assertLessThan(12,$queries);
        $health=Salud::create(['user_id'=>$a->id,'finca_id'=>$f->id,'animal_id'=>$animal->id,'codigo'=>'COUNT-S','tipo'=>'vacunacion','nombre_producto'=>'Ficticio','fecha_aplicacion'=>today()->subDay(),'proxima_aplicacion'=>today()->addDay(),'estado'=>'completado']);
        $alerts=AlertaController::generarAlertas($a->id);$this->assertNotEmpty($alerts->where('salud_id',$health->id));
        foreach($alerts as $alert)$this->assertMatchesRegularExpression('~^\d{2}/\d{2}/\d{4}$~',$alert['fecha']);
        $this->assertStringNotContainsString('Ajeno',$alerts->toJson());
    }
}
