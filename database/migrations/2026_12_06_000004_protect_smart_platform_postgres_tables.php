<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    private const TABLES=['actividades','reproducciones','push_preferences','push_subscriptions','push_deliveries','push_dispatch_state'];
    public function up():void{
        if(DB::getDriverName()!=='pgsql')return;
        // These belong to Laravel's numeric users, not Supabase Auth. Only the
        // owning backend role may access them; never expose subscription keys to Data API.
        foreach(self::TABLES as $table){DB::statement('ALTER TABLE "'.$table.'" ENABLE ROW LEVEL SECURITY');DB::statement('REVOKE ALL ON TABLE "'.$table.'" FROM PUBLIC');
            foreach(['anon','authenticated'] as $role)if(DB::table('pg_roles')->where('rolname',$role)->exists())DB::statement('REVOKE ALL ON TABLE "'.$table.'" FROM "'.$role.'"');}
    }
    public function down():void{if(DB::getDriverName()==='pgsql')foreach(self::TABLES as $table)DB::statement('ALTER TABLE "'.$table.'" DISABLE ROW LEVEL SECURITY');}
};
