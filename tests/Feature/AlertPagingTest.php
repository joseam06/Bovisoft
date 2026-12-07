<?php
namespace Tests\Feature;
use App\Models\{Animal,Finca,Salud,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\FincasTestCase;
class AlertPagingTest extends FincasTestCase
{
    use RefreshDatabase;
    public function test_alert_pages_preserve_all_counts_and_ownership():void
    {
        $this->withoutVite();$a=User::factory()->create();$b=User::factory()->create();
        $farm=Finca::create(['user_id'=>$a->id,'codigo'=>'AP-F','nombre'=>'Propia','activa'=>true]);
        $animal=Animal::create(['user_id'=>$a->id,'finca_id'=>$farm->id,'codigo'=>'AP-A','tipo'=>'vaca','sexo'=>'hembra']);
        for($i=0;$i<45;$i++)Salud::create(['user_id'=>$a->id,'animal_id'=>$animal->id,'finca_id'=>$farm->id,'codigo'=>'AP-S-'.$i,'nombre_producto'=>'Ficticio','tipo'=>'vacunacion','fecha_aplicacion'=>today()->subDays(9),'proxima_aplicacion'=>today()->subDays(8),'estado'=>'completado']);
        $this->actingAs($a);$first=$this->get('/alertas')->assertOk();$this->assertSame(45,$first->viewData('alertCounts')['critico']);$this->assertCount(40,$first->viewData('criticas'));
        $second=$this->get('/alertas?critico_page=2')->assertOk();$this->assertCount(5,$second->viewData('criticas'));$this->assertEmpty($first->viewData('criticas')->pluck('id')->intersect($second->viewData('criticas')->pluck('id')));
        $this->actingAs($b)->get('/alertas')->assertOk()->assertViewHas('alertCounts',fn($c)=>array_sum($c)===0);
    }
}
