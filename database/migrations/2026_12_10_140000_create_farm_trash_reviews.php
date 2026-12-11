<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void {
        Schema::table('farm_audit_events',fn(Blueprint $t)=>$t->index(['owner_id','module','record_uuid','record_version'],'farm_audit_record_version_index'));
        Schema::create('farm_trash_reviews',function(Blueprint $t){
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();$t->string('module',30);$t->string('record_uuid',64);
            $t->unsignedBigInteger('version');$t->dateTime('reviewed_at');$t->primary(['owner_id','module','record_uuid']);
        });
        Schema::create('farm_purged_records',function(Blueprint $t){
            $t->string('module',30);$t->uuid('record_uuid');$t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->char('code_hash',64);$t->unsignedBigInteger('version');$t->dateTime('purged_at');
            $t->primary(['module','record_uuid']);$t->unique(['module','code_hash']);
        });
        if(DB::getDriverName()==='pgsql'){
            foreach(['farm_trash_reviews','farm_purged_records'] as $table){
                DB::statement('ALTER TABLE '.$table.' ENABLE ROW LEVEL SECURITY');DB::statement('REVOKE ALL ON TABLE '.$table.' FROM PUBLIC');
                foreach(['anon','authenticated'] as $role)if(DB::table('pg_roles')->where('rolname',$role)->exists())DB::statement('REVOKE ALL ON TABLE '.$table.' FROM "'.$role.'"');
            }
        }
    }
    public function down():void {Schema::dropIfExists('farm_purged_records');Schema::dropIfExists('farm_trash_reviews');Schema::table('farm_audit_events',fn(Blueprint $t)=>$t->dropIndex('farm_audit_record_version_index'));}
};
