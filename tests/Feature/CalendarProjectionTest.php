<?php
namespace Tests\Feature;
use App\Models\{Animal,Finca,Potrero,Reproduccion,Salud,User};
use App\Services\CalendarEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\FincasTestCase;
class CalendarProjectionTest extends FincasTestCase
{
    use RefreshDatabase;
    public function test_lean_events_preserve_dates_origins_nullable_relations_and_filters():void
    {
        $this->travelTo(now()->setDate(2026,12,6)->setTime(12,0));
        $a=User::factory()->create();$b=User::factory()->create();
        $f=Finca::create(['user_id'=>$a->id,'codigo'=>'LEAN-F','nombre'=>'Propia','activa'=>true]);
        $g=Finca::create(['user_id'=>$b->id,'codigo'=>'LEAN-G','nombre'=>'Ajena','activa'=>true]);
        $animal=Animal::create(['user_id'=>$a->id,'finca_id'=>$f->id,'codigo'=>'LEAN-A','tipo'=>'vaca','sexo'=>'hembra']);
        $p=Potrero::create(['user_id'=>$a->id,'finca_id'=>$f->id,'codigo'=>'LEAN-P','nombre'=>'Rotacion','estado'=>'activo','fecha_ultima_rotacion'=>'2026-12-01','dias_descanso'=>7]);
        Salud::create(['user_id'=>$a->id,'finca_id'=>$f->id,'animal_id'=>$animal->id,'codigo'=>'LEAN-S','tipo'=>'vacunacion','estado'=>'completado','nombre_producto'=>'Ficticio','fecha_aplicacion'=>'2026-12-02','proxima_aplicacion'=>'2026-12-09','fin_carencia'=>'2026-12-10']);
        Reproduccion::create(['user_id'=>$a->id,'finca_id'=>$f->id,'animal_id'=>$animal->id,'codigo'=>'LEAN-R','tipo'=>'celo','fecha'=>'2026-12-03','fecha_control'=>'2026-12-11']);
        $service=app(CalendarEvents::class);$events=$service->forUser($a,'2026-12-01','2026-12-14');
        $this->assertCount(6,$events);$this->assertSame(['2026-12-02','2026-12-03','2026-12-08','2026-12-09','2026-12-10','2026-12-11'],array_column($events,'fecha'));
        $this->assertNull($events[0]['potrero_id']);$this->assertNull($events[2]['animal_id']);
        $this->assertCount(5,$service->forUser($a,'2026-12-01','2026-12-14',['animal_id'=>$animal->id]));
        $this->assertCount(1,$service->forUser($a,'2026-12-01','2026-12-14',['potrero_id'=>$p->id]));
        $this->assertSame([],$service->forUser($a,'2026-12-01','2026-12-14',['finca_id'=>$g->id]));
        $this->assertCount(2,$service->forUser($a,'2026-12-01','2026-12-14',['_planning_only'=>true,'_origins_only'=>true]));
    }
}
