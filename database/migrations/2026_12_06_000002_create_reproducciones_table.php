<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void {
        Schema::table('animales',function(Blueprint $t){$t->foreignId('madre_id')->nullable()->constrained('animales')->restrictOnDelete();$t->foreignId('padre_id')->nullable()->constrained('animales')->restrictOnDelete();});
        Schema::create('reproducciones',function(Blueprint $t){
            $t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('finca_id')->constrained('fincas')->restrictOnDelete();
            $t->foreignId('animal_id')->constrained('animales')->restrictOnDelete();$t->foreignId('padre_id')->nullable()->constrained('animales')->restrictOnDelete();
            $t->uuid('client_uuid')->unique();$t->unsignedInteger('version')->default(1);$t->string('codigo')->unique();$t->string('tipo',30);$t->date('fecha');
            $t->string('resultado',30)->nullable();$t->unsignedSmallInteger('dias_gestacion')->default(283);$t->date('fecha_control')->nullable();$t->json('crias')->nullable();
            $t->text('observaciones')->nullable();$t->timestamps();$t->softDeletes();$t->index(['user_id','animal_id','fecha']);
        });
        DB::table('workspace_code_counters')->insertOrIgnore(['name'=>'reproduccion','value'=>0]);
    }
    public function down():void {Schema::dropIfExists('reproducciones');Schema::table('animales',function(Blueprint $t){$t->dropConstrainedForeignId('madre_id');$t->dropConstrainedForeignId('padre_id');});}
};
