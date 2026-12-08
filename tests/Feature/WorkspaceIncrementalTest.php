<?php
namespace Tests\Feature;

use App\Models\{Animal,Finca,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\FincasTestCase;

class WorkspaceIncrementalTest extends FincasTestCase
{
    use RefreshDatabase;

    public function test_incremental_membership_rechecks_permissions_without_serializing_the_entire_catalog():void
    {
        $this->withoutVite();
        $a=User::factory()->create();$b=User::factory()->create();
        $farm=Finca::create(['nombre'=>'Propia','codigo'=>'INC-F','user_id'=>$a->id,'activa'=>true]);
        $animal=Animal::create(['codigo'=>'INC-A','nombre'=>'Original','tipo'=>'vaca','sexo'=>'hembra','user_id'=>$a->id,'finca_id'=>$farm->id]);
        \App\Models\WorkspaceProfile::create(['user_id'=>$a->id,'name'=>$a->name]);
        $this->actingAs($a);$base='/api/offline/v1/workspace';
        $snapshot=$this->postJson($base.'/snapshots')->assertOk()->json();
        DB::enableQueryLog();DB::flushQueryLog();
        $idle=$this->getJson($base.'/changes?cursor='.urlencode($snapshot['cursor']))->assertOk()->assertJsonCount(0,'changes')->json();
        $queries=DB::getQueryLog();DB::disableQueryLog();
        $this->assertContains($animal->client_uuid,$idle['valid']['animales']);
        $this->assertArrayHasKey('profile',$idle);$this->assertArrayNotHasKey('csrf_token',$idle['profile']);
        foreach($queries as $query)$this->assertDoesNotMatchRegularExpression('/^select\s+\*\s+from\s+"(animales|salud|producciones)"/i',$query['query']);
        $animal->update(['nombre'=>'Actual']);
        $this->getJson($base.'/changes?cursor='.urlencode($idle['cursor']))->assertOk()->assertJsonPath('changes.0.record.nombre','Actual');
        // Permission changes outside the journal must still revoke local membership.
        $cursor=$this->getJson($base.'/changes?cursor='.urlencode($idle['cursor']))->json('cursor');
        DB::table('fincas')->where('id',$farm->id)->update(['user_id'=>$b->id]);
        $revoked=$this->getJson($base.'/changes?cursor='.urlencode($cursor))->assertOk()->assertJsonCount(0,'changes')->json();
        $this->assertNotContains($animal->client_uuid,$revoked['valid']['animales']);
        $this->assertNotContains($farm->client_uuid,$revoked['valid']['fincas']);
        $this->actingAs($b)->getJson($base.'/changes?cursor='.urlencode($cursor))->assertNotFound();
    }
}
