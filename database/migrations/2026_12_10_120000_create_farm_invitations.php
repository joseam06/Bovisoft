<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void {
        Schema::create('farm_invitations',function(Blueprint $t){
            $t->uuid('id')->primary();$t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->string('email_identity');$t->string('active_identity')->nullable();$t->string('token_hash',64)->unique();
            $t->json('farm_ids');$t->string('status',20)->default('pending');$t->unsignedBigInteger('version')->default(1);
            $t->string('mail_status',20)->default('pending');
            $t->dateTime('expires_at');$t->dateTime('sent_at');$t->dateTime('resolved_at')->nullable();
            $t->foreignId('accepted_by')->nullable()->constrained('users')->restrictOnDelete();$t->timestamps();
            $t->unique(['owner_id','active_identity']);$t->index(['email_identity','status','expires_at']);
        });
        if(DB::getDriverName()!=='sqlite'){
            DB::statement("ALTER TABLE farm_invitations ADD CONSTRAINT farm_invitation_status_check CHECK (status IN ('pending','accepted','declined','cancelled'))");
            DB::statement("ALTER TABLE farm_invitations ADD CONSTRAINT farm_invitation_mail_check CHECK (mail_status IN ('pending','sent','failed'))");
            DB::statement("ALTER TABLE farm_invitations ADD CONSTRAINT farm_invitation_identity_check CHECK ((status = 'pending' AND active_identity = email_identity) OR (status <> 'pending' AND active_identity IS NULL))");
        }
        if(DB::getDriverName()==='pgsql'){
            DB::statement('ALTER TABLE farm_invitations ENABLE ROW LEVEL SECURITY');
            DB::statement('REVOKE ALL ON TABLE farm_invitations FROM PUBLIC');
            foreach(['anon','authenticated'] as $role)if(DB::table('pg_roles')->where('rolname',$role)->exists())DB::statement('REVOKE ALL ON TABLE farm_invitations FROM "'.$role.'"');
        }
    }
    public function down(): void {Schema::dropIfExists('farm_invitations');}
};
