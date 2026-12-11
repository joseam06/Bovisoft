<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void {
        Schema::create('farm_audit_events',function(Blueprint $t){
            $t->bigIncrements('id');$t->uuid('event_uuid')->unique();$t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();$t->string('actor_name');$t->string('actor_role',20);
            $t->foreignId('finca_id')->nullable()->constrained('fincas')->nullOnDelete();$t->string('module',30);$t->string('action',30);
            $t->string('record_uuid',64);$t->unsignedBigInteger('record_version')->default(0);$t->uuid('operation_uuid');$t->string('source',30);
            $t->json('before_values')->nullable();$t->json('after_values')->nullable();$t->json('changed_fields');
            $t->unsignedBigInteger('reverts_event_id')->nullable();$t->dateTime('confirmed_at');$t->dateTime('declared_at')->nullable();
            $t->unique(['operation_uuid','module','record_uuid','record_version'],'farm_audit_operation_unique');
            $t->index(['owner_id','id']);$t->index(['owner_id','finca_id','id']);
        });
        if(DB::getDriverName()==='pgsql'){
            DB::statement('ALTER TABLE farm_audit_events ENABLE ROW LEVEL SECURITY');DB::statement('REVOKE ALL ON TABLE farm_audit_events FROM PUBLIC');
            DB::statement('REVOKE ALL ON SEQUENCE farm_audit_events_id_seq FROM PUBLIC');
            foreach(['anon','authenticated'] as $role)if(DB::table('pg_roles')->where('rolname',$role)->exists()){
                DB::statement('REVOKE ALL ON TABLE farm_audit_events FROM "'.$role.'"');DB::statement('REVOKE ALL ON SEQUENCE farm_audit_events_id_seq FROM "'.$role.'"');
            }
        }
    }
    public function down():void {Schema::dropIfExists('farm_audit_events');}
};
