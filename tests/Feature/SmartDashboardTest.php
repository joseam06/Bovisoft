<?php
namespace Tests\Feature;
use App\Models\{Animal,Egreso,Finca,Ingreso,Produccion,User,WorkspaceProfile};
use App\Services\{DashboardFilters,DashboardInsights,WorkspaceRecords};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\{Facades\DB,Facades\Notification,Str};
use Tests\FincasTestCase;
class SmartDashboardTest extends FincasTestCase {
    use RefreshDatabase;
    public function test_dashboard_filters_exact_totals_authorization_and_shared_preference_versions():void{
        Notification::fake();$a=User::factory()->create();$b=User::factory()->create();$f=Finca::create(['user_id'=>$a->id,'codigo'=>'SMART-F','nombre'=>'Finca propia','activa'=>true]);$g=Finca::create(['user_id'=>$b->id,'codigo'=>'SMART-G','nombre'=>'Finca privada ajena','activa'=>true]);
        $cow=Animal::create(['user_id'=>$a->id,'finca_id'=>$f->id,'codigo'=>'SMART-A','tipo'=>'vaca','sexo'=>'hembra','estado'=>'activo']);
        Animal::create(['user_id'=>$b->id,'finca_id'=>$g->id,'codigo'=>'SMART-B','nombre'=>'Animal privado','tipo'=>'vaca','sexo'=>'hembra','estado'=>'activo']);
        Produccion::create(['user_id'=>$a->id,'finca_id'=>$f->id,'animal_id'=>$cow->id,'codigo'=>'SMART-P','fecha'=>today(),'sesion'=>'manana','litros'=>'13.20','calidad'=>'buena']);
        Ingreso::create(['user_id'=>$a->id,'finca_id'=>$f->id,'codigo'=>'SMART-I','fecha'=>today(),'tipo'=>'otro','monto'=>'100.10','descripcion'=>'Ficticio']);Egreso::create(['user_id'=>$a->id,'finca_id'=>$f->id,'codigo'=>'SMART-E','fecha'=>today(),'categoria'=>'otro','monto'=>'40.02','descripcion'=>'Ficticio']);
        Ingreso::create(['user_id'=>$b->id,'finca_id'=>$g->id,'codigo'=>'SMART-J','fecha'=>today(),'tipo'=>'otro','monto'=>'9999.00','descripcion'=>'Ajeno']);
        $this->actingAs($a);$response=$this->get('/dashboard')->assertOk()->assertSee('Resumen de tu operación')->assertDontSee('Finca privada ajena')->assertDontSee('9999.00');
        $summary=$response->viewData('summary');$this->assertSame(1,$summary['counts']['animales']);$this->assertSame('13.20',$summary['counts']['produccion']);$this->assertSame('100.10',$summary['money']['ingresos']);$this->assertSame('60.08',$summary['money']['neto']);$this->assertNull($summary['reproduction']['tasa']);$this->assertFalse($summary['previous']['has_data']);
        $this->get('/dashboard?finca_id='.$g->id)->assertNotFound();$this->get('/dashboard?finca_id='.$f->client_uuid)->assertOk()->assertViewHas('summary',fn($s)=>$s['filters']['finca_uuid']===$f->client_uuid);
        $this->get('/dashboard?finca_id=not-a-uuid')->assertNotFound();$this->get('/calendario/not-a-uuid')->assertNotFound();$this->get('/reproduccion/not-a-uuid')->assertNotFound();
        $p=WorkspaceProfile::where('user_id',$a->id)->firstOrFail();$pref=['focus'=>'leche','widgets'=>['animales','produccion','agenda']];
        $this->post('/dashboard/preferencias',['base_version'=>$p->version,'dashboard_preferences'=>$pref])->assertRedirect('/dashboard');$this->assertSame($pref,$p->fresh()->dashboard_preferences);
        $this->post('/dashboard/preferencias',['base_version'=>$p->version,'dashboard_preferences'=>['focus'=>'general','widgets'=>['fincas']]])->assertSessionHasErrors('base_version');$this->assertSame($pref,$p->fresh()->dashboard_preferences);
        $op=['operation_uuid'=>(string)Str::uuid(),'record_uuid'=>$p->client_uuid,'module'=>'perfil','type'=>'update','base_version'=>$p->fresh()->version,'data'=>['dashboard_preferences'=>['focus'=>'general','widgets'=>['animales','finanzas']]]];$body=['account_id'=>$a->id,'device_uuid'=>(string)Str::uuid(),'operation'=>$op];
        $reply=$this->postJson('/api/offline/v1/workspace/operations',$body)->assertOk()->assertJsonPath('status',200)->json();$this->assertSame($op['base_version']+1,$reply['record']['version']);$this->postJson('/api/offline/v1/workspace/operations',$body)->assertOk()->assertJsonPath('record.version',$reply['record']['version']);
        $this->actingAs($b)->postJson('/api/offline/v1/workspace/operations',array_replace($body,['account_id'=>$b->id]))->assertOk()->assertJsonPath('status',404);
    }
    public function test_dashboard_query_count_does_not_grow_per_animal():void{
        Notification::fake();$a=User::factory()->create();$f=Finca::create(['user_id'=>$a->id,'codigo'=>'SMART-Q','nombre'=>'Finca para consultas','activa'=>true]);$this->actingAs($a);$this->get('/dashboard')->assertOk();
        $counts=[];foreach([2,25] as $volume){for($i=0;$i<$volume;$i++)Animal::create(['user_id'=>$a->id,'finca_id'=>$f->id,'codigo'=>'SMART-Q-'.$volume.'-'.$i,'tipo'=>'vaca','sexo'=>'hembra','estado'=>'activo']);DB::flushQueryLog();DB::enableQueryLog();$this->get('/dashboard')->assertOk();$counts[]=count(DB::getQueryLog());DB::disableQueryLog();}
        $this->assertLessThanOrEqual($counts[0]+2,$counts[1]);$this->assertLessThan(75,$counts[1]);
    }
}
