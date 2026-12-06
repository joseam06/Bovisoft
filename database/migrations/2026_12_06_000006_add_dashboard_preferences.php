<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void{Schema::table('workspace_profiles',fn(Blueprint $t)=>$t->json('dashboard_preferences')->nullable());}
    public function down():void{Schema::table('workspace_profiles',fn(Blueprint $t)=>$t->dropColumn('dashboard_preferences'));}
};
