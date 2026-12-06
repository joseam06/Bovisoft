<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void{Schema::table('reproducciones',fn(Blueprint $t)=>$t->boolean('sin_servicio_registrado')->default(false));}
    public function down():void{Schema::table('reproducciones',fn(Blueprint $t)=>$t->dropColumn('sin_servicio_registrado'));}
};
