<?php
namespace Tests\Feature;
use App\Models\{User,Finca,Animal};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Notification};
use Tests\FincasTestCase;
use Tests\Support\PerformanceDataset;
final class GlobalSearchTest extends FincasTestCase
{
    use RefreshDatabase;
    public function test_authorized_search_pagination_accents_dates_and_literal_wildcards():void
    {
        Notification::fake();$a=User::factory()->create();$b=User::factory()->create();(new PerformanceDataset($a))->grow(100);
        $farm=Finca::create(['user_id'=>$b->id,'nombre'=>'Árbol%_ rural','codigo'=>'B-001','area'=>2,'activa'=>true]);
        Finca::create(['user_id'=>$b->id,'nombre'=>'Otra finca','codigo'=>'B-002','area'=>2,'activa'=>true]);
        $this->actingAs($b)->getJson('/api/buscar?q=PERF')->assertOk()->assertJsonPath('total',0);
        foreach(['arbol','%','_'] as $query)$this->getJson('/api/buscar?q='.urlencode($query))->assertOk()->assertJsonPath('total',1)->assertJsonPath('records.0.record_uuid',$farm->client_uuid);
        $this->getJson('/api/buscar?q=rural&module=malicious')->assertUnprocessable();
        $this->actingAs($a);$first=$this->getJson('/api/buscar?q=PERF')->assertOk()->assertJsonCount(20,'records')->json();
        $second=$this->getJson('/api/buscar?q=PERF&page=2')->assertOk()->assertJsonCount(20,'records')->json();
        $this->assertSame(342,$first['total']);$this->assertSame($first['total'],$second['total']);
        $ids=fn($rows)=>array_map(fn($r)=>$r['module'].':'.$r['record_uuid'],$rows);
        $this->assertEmpty(array_intersect($ids($first['records']),$ids($second['records'])));
        $this->getJson('/api/buscar?q=PERF-A-1&module=animales')->assertOk()->assertJsonPath('records.0.codigo','PERF-A-1');
        $this->getJson('/api/buscar?q=2026-11-24&module=produccion')->assertOk()->assertJsonPath('total',100);
        foreach(['2026-99-99','2026-02-29','2024-02-30','0000-01-01','2026-04-31'] as $date)$this->getJson('/api/buscar?q='.$date)->assertOk()->assertJsonPath('total',0);
        DB::table('producciones')->where('id',1)->update(['fecha'=>'2024-02-29']);
        $this->getJson('/api/buscar?q=2024-02-29&module=produccion')->assertOk()->assertJsonPath('total',1);
        $this->getJson('/api/buscar?q=PERF&farm='.$farm->client_uuid)->assertOk()->assertJsonPath('total',0);
        DB::table('animales')->where('id',1)->update(['finca_id'=>$farm->id,'nombre'=>'Intruso ficticio']);
        $this->getJson('/api/buscar?q=Intruso')->assertOk()->assertJsonPath('total',0);
        $this->actingAs($b)->getJson('/api/buscar?q=Intruso')->assertOk()->assertJsonPath('total',0);
        $this->assertSame(100,Animal::count());
    }
}
