<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void {
        Schema::create('animal_photos',function(Blueprint $t){
            $t->uuid('id')->primary();$t->foreignId('owner_id')->constrained('users')->restrictOnDelete();$t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('animal_id')->nullable()->constrained('animales')->restrictOnDelete();$t->uuid('animal_uuid');
            $t->foreignId('finca_id')->nullable()->constrained('fincas')->nullOnDelete();$t->uuid('operation_uuid');$t->string('driver',20);$t->string('state',20)->default('uploading');
            $t->string('main_key');$t->string('thumb_key');$t->char('source_sha256',64);$t->char('main_sha256',64);$t->char('thumb_sha256',64);
            $t->unsignedInteger('width');$t->unsignedInteger('height');$t->unsignedInteger('main_size');$t->unsignedInteger('thumb_size');
            $t->dateTime('purge_requested_at')->nullable()->index();$t->timestamps();$t->unique(['actor_id','operation_uuid']);$t->index(['animal_id','state']);
        });
        Schema::table('animales',fn(Blueprint $t)=>$t->foreignUuid('photo_uuid')->nullable()->constrained('animal_photos')->restrictOnDelete());
        if(DB::getDriverName()==='pgsql'){
            DB::statement('ALTER TABLE animal_photos ENABLE ROW LEVEL SECURITY');DB::statement('REVOKE ALL ON TABLE animal_photos FROM PUBLIC');
            foreach(['anon','authenticated'] as $role)if(DB::table('pg_roles')->where('rolname',$role)->exists())DB::statement('REVOKE ALL ON TABLE animal_photos FROM "'.$role.'"');
        }
    }
    public function down():void {Schema::table('animales',function(Blueprint $t){$t->dropForeign(['photo_uuid']);$t->dropColumn('photo_uuid');});Schema::dropIfExists('animal_photos');}
};
