<?php
namespace Tests\Feature;
use App\Models\{Animal,Finca,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\FincasTestCase;

class AnimalPaginationTest extends FincasTestCase
{
    use RefreshDatabase;
    public function test_server_pages_and_search_preserve_totals_and_account_isolation():void
    {
        $this->withoutVite();$a=User::factory()->create();$b=User::factory()->create();
        $farm=Finca::create(['user_id'=>$a->id,'codigo'=>'PAGE-F','nombre'=>'Propia','activa'=>true]);
        $foreign=Finca::create(['user_id'=>$b->id,'codigo'=>'PAGE-G','nombre'=>'Ajena','activa'=>true]);
        for($i=1;$i<=55;$i++)Animal::create(['user_id'=>$a->id,'finca_id'=>$farm->id,'codigo'=>'PAGE-'.$i,'nombre'=>'Animal '.$i,'tipo'=>'vaca','sexo'=>'hembra']);
        Animal::create(['user_id'=>$b->id,'finca_id'=>$foreign->id,'codigo'=>'PAGE-B','nombre'=>'Privado ajeno','tipo'=>'vaca','sexo'=>'hembra']);
        $this->actingAs($a);$first=$this->get('/animales')->assertOk()->assertDontSee('Privado ajeno');
        $this->assertCount(50,$first->viewData('animales'));$this->assertSame(55,$first->viewData('pagination')->total());
        $this->assertSame(55,array_sum(array_diff_key($first->viewData('animalStats'),['total'=>true])));
        $second=$this->get('/animales?page=2')->assertOk();$this->assertCount(5,$second->viewData('animales'));
        $this->assertEmpty($first->viewData('animales')->pluck('id')->intersect($second->viewData('animales')->pluck('id')));
        $this->get('/animales?q=PAGE-1&tipo=vaca&finca_id='.$farm->id)->assertOk()->assertViewHas('pagination',fn($p)=>$p->total()===11);
        $this->get('/animales?q=%25')->assertOk()->assertViewHas('pagination',fn($p)=>$p->total()===0);
        $this->get('/animales?finca_id='.$foreign->id)->assertOk()->assertViewHas('pagination',fn($p)=>$p->total()===0);
    }
}
