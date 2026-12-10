<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\Animal;
use App\Models\Finca;
use App\Models\User;
use App\Services\FarmAccess;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\FincasTestCase;

class FarmCollaborationTest extends FincasTestCase
{
    use RefreshDatabase;

    private function farm(User $owner, string $code): Finca
    {
        return Finca::create(['user_id' => $owner->id, 'codigo' => $code, 'nombre' => 'Finca ficticia '.$code,
            'latitud' => 4.6, 'longitud' => -74.1, 'activa' => true]);
    }

    public function test_roles_are_not_mass_assignable_and_existing_roles_are_immutable(): void
    {
        $owner = User::factory()->create();
        $this->assertTrue($owner->fresh()->isOwner());
        $owner->fill(['account_role' => 'veterinario', 'role_selected_at' => null, 'farm_access_revision' => 999]);
        $this->assertTrue($owner->isOwner());
        $owner->forceFill(['account_role' => 'veterinario']);
        $this->expectException(ValidationException::class);
        $owner->save();
    }

    public function test_memberships_cross_owners_and_revoke_one_farm_without_changing_ownership(): void
    {
        $a = User::factory()->create(); $b = User::factory()->create();
        // New veterinarian creation is trusted server-side; role is never fillable.
        $vet = new User(['name' => 'Veterinaria ficticia', 'email' => 'vet@example.test', 'password' => 'Ficticia123!']);
        $vet->forceFill(['account_role' => AccountRole::Veterinarian, 'role_selected_at' => now(), 'email_verified_at' => now()])->save();
        $empty = new User(['name' => 'Sin asignaciones', 'email' => 'empty@example.test', 'password' => 'Ficticia123!']);
        $empty->forceFill(['account_role' => AccountRole::Veterinarian, 'role_selected_at' => now(), 'email_verified_at' => now()])->save();
        $fa = $this->farm($a, 'COL-A'); $hidden = $this->farm($a, 'COL-OCULTA'); $fb = $this->farm($b, 'COL-B');
        $access = app(FarmAccess::class);
        $this->assertSame(0, $access->farms($empty)->count());
        $m = $access->grant($a, $vet, $fa->id);
        $this->assertSame($m->id, $access->grant($a, $vet, $fa->id)->id);
        $access->grant($b, $vet, $fb->id);
        $this->assertEqualsCanonicalizing([$fa->id, $fb->id], $access->farms($vet)->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$fa->id, $hidden->id], $access->farms($a)->pluck('id')->all());
        $this->assertFalse($access->owns($vet, $fa));
        $this->assertSame($a->id, $fa->fresh()->user_id);
        foreach ([$fa, $hidden, $fb] as $i => $farm) {
            Animal::create(['user_id' => $farm->user_id, 'finca_id' => $farm->id, 'codigo' => 'COL-ANI-'.$i,
                'tipo' => 'vaca', 'sexo' => 'hembra', 'estado' => 'activo']);
        }
        $this->assertSame(2, $access->records(Animal::query(), $vet)->count());
        $access->revoke($a, $fa->id, $vet->id, $m->version);
        $this->assertSame([$fb->id], $access->farms($vet)->pluck('id')->all());
        $this->assertSame(1, $access->records(Animal::query(), $vet)->count());
        $this->assertSame(4, $vet->fresh()->farm_access_revision);
        $this->assertDatabaseCount('farm_memberships', 2);
        $this->expectException(ModelNotFoundException::class);
        $access->authorize($vet, $fa->id);
    }

    public function test_owner_cannot_assign_someone_elses_farm_and_unverified_vet_cannot_be_granted(): void
    {
        $owner = User::factory()->create(); $other = User::factory()->create();
        $farm = $this->farm($owner, 'COL-PROPIA');
        $vet = new User(['name' => 'No verificada', 'email' => 'no-verificada@example.test', 'password' => 'Ficticia123!']);
        $vet->forceFill(['account_role' => AccountRole::Veterinarian])->save();
        $access = app(FarmAccess::class);
        try { $access->grant($other, $vet, $farm->id); $this->fail('Finca ajena'); }
        catch (ModelNotFoundException) { $this->assertDatabaseCount('farm_memberships', 0); }
        try { $access->grant($owner, $vet, $farm->id); $this->fail('Correo sin verificar'); }
        catch (ValidationException) { $this->assertDatabaseCount('farm_memberships', 0); }
    }

    public function test_postgres_tables_are_not_publicly_exposed(): void
    {
        if (DB::getDriverName() !== 'pgsql') $this->markTestSkipped('Solo PostgreSQL');
        $this->assertTrue((bool) DB::selectOne("SELECT relrowsecurity FROM pg_class WHERE oid='farm_memberships'::regclass")->relrowsecurity);
        $public = DB::select("SELECT 1 FROM pg_class c CROSS JOIN LATERAL aclexplode(coalesce(c.relacl, acldefault('r', c.relowner))) a WHERE c.oid='farm_memberships'::regclass AND a.grantee=0");
        $this->assertSame([], $public);
    }

    public function test_incremental_upgrade_preserves_existing_accounts_and_farms(): void
    {
        $owner = User::factory()->create(['legacy_email_access' => true, 'email_verified_at' => null]);
        $farm = $this->farm($owner, 'COL-ANTERIOR');
        $before = DB::table('users')->where('id', $owner->id)->first();
        $journal = DB::table('workspace_sync_changes')->count();
        $migration = require database_path('migrations/2026_12_10_000001_add_farm_collaboration.php');
        $migration->down();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('users', 'account_role'));
        $migration->up();
        $after = DB::table('users')->where('id', $owner->id)->first();
        foreach (['id', 'name', 'email', 'email_identity', 'password', 'legacy_email_access', 'email_verified_at', 'credentials_version', 'profile_photo_path', 'created_at', 'updated_at'] as $field) {
            $this->assertSame($before->$field, $after->$field, $field);
        }
        $this->assertSame('propietario', $after->account_role);
        $this->assertNotNull($after->role_selected_at);
        $this->assertSame($owner->id, $farm->fresh()->user_id);
        $this->assertSame($journal, DB::table('workspace_sync_changes')->count());
    }
}
