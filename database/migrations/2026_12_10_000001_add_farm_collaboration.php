<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // A nullable role is reserved for new Google accounts awaiting selection.
            $table->string('account_role', 20)->nullable()->default('propietario');
            $table->timestamp('role_selected_at')->nullable();
            $table->unsignedBigInteger('farm_access_revision')->default(1);
        });
        // No Eloquent save: do not rotate sessions, credentials or existing profile journals.
        DB::table('users')->update(['account_role' => 'propietario', 'role_selected_at' => now()]);
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_account_role_check CHECK (account_role IS NULL OR account_role IN ('propietario', 'veterinario'))");
        }

        Schema::create('farm_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finca_id')->constrained('fincas')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('granted_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamp('accepted_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['finca_id', 'user_id']);
            $table->index(['user_id', 'status', 'finca_id']);
        });
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE farm_memberships ADD CONSTRAINT farm_memberships_status_check CHECK (status IN ('active', 'suspended', 'revoked'))");
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE farm_memberships ENABLE ROW LEVEL SECURITY');
            DB::statement('REVOKE ALL ON TABLE farm_memberships FROM PUBLIC');
            DB::statement('REVOKE ALL ON SEQUENCE farm_memberships_id_seq FROM PUBLIC');
            foreach (['anon', 'authenticated'] as $role) {
                if (DB::table('pg_roles')->where('rolname', $role)->exists()) {
                    DB::statement('REVOKE ALL ON TABLE farm_memberships FROM "'.$role.'"');
                    DB::statement('REVOKE ALL ON SEQUENCE farm_memberships_id_seq FROM "'.$role.'"');
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('farm_memberships');
        if (DB::getDriverName() === 'mysql') {
            // MariaDB and MySQL use different names for removing CHECK constraints.
            $version = DB::selectOne('SELECT VERSION() AS version')->version;
            DB::statement('ALTER TABLE users DROP '.(stripos($version, 'MariaDB') !== false ? 'CONSTRAINT' : 'CHECK').' users_account_role_check');
        } elseif (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT users_account_role_check');
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['account_role', 'role_selected_at', 'farm_access_revision']));
    }
};
