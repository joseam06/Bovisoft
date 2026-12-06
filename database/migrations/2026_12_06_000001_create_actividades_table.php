<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('actividades', function(Blueprint $table) {
            $table->id();$table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('finca_id')->constrained('fincas')->restrictOnDelete();
            $table->foreignId('animal_id')->nullable()->constrained('animales')->restrictOnDelete();
            $table->foreignId('potrero_id')->nullable()->constrained('potreros')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();$table->unsignedInteger('version')->default(1);
            $table->string('codigo')->unique();$table->string('titulo',160);$table->string('categoria',30);
            $table->date('fecha');$table->string('hora',5)->nullable();$table->string('zona_horaria',64)->default('America/Bogota');
            $table->string('estado',20)->default('pendiente');$table->string('repeticion',20)->default('ninguna');
            $table->date('hasta')->nullable();$table->unsignedInteger('recordatorio_minutos')->default(0);
            $table->json('excepciones')->nullable();$table->text('observaciones')->nullable();
            $table->timestamps();$table->softDeletes();$table->index(['user_id','fecha']);
        });
        DB::table('workspace_code_counters')->insertOrIgnore(['name'=>'actividades','value'=>0]);
    }
    public function down(): void {Schema::dropIfExists('actividades');DB::table('workspace_code_counters')->where('name','actividades')->delete();}
};
