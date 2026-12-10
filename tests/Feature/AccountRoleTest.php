<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\User;
use App\Models\WorkspaceProfile;
use App\Services\WorkspaceRecords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\FincasTestCase;

class AccountRoleTest extends FincasTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
    }

    public function test_registration_requires_an_explicit_valid_role_and_preserves_verification(): void
    {
        $base = ['name' => 'Prueba de registro', 'email' => 'rol@example.test', 'password' => 'Ficticia123!', 'password_confirmation' => 'Ficticia123!'];
        $this->postJson('/register', $base)->assertUnprocessable()->assertJsonValidationErrors('account_role');
        $this->postJson('/register', $base + ['account_role' => 'administrador'])->assertUnprocessable();
        $this->post('/register', $base + ['account_role' => 'veterinario'])->assertRedirect();
        $vet = User::where('email', $base['email'])->firstOrFail();
        $this->assertSame(AccountRole::Veterinarian, $vet->account_role);
        $this->assertNotNull($vet->role_selected_at);
        $this->assertNull($vet->email_verified_at);
        $this->assertFalse($vet->canAccessRecords());
        Notification::assertSentTo($vet, \App\Notifications\AccountVerification::class);
        $this->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->postJson('/api/offline/v1/workspace/snapshots')->assertForbidden();
        $this->assertDatabaseCount('fincas', 0);
    }

    public function test_google_role_selection_is_online_single_use_and_bound_to_the_session(): void
    {
        $pending = new User(['name' => 'Google ficticio', 'email' => 'rol-google@example.test', 'password' => 'NoUtilizable123!']);
        $pending->forceFill(['account_role' => null, 'google_id' => 'google-sub-ficticio', 'email_verified_at' => now(), 'password_login_enabled' => false])->save();
        $this->actingAs($pending, 'web');
        $this->get('/dashboard')->assertRedirect('/cuenta/tipo');
        $this->get('/perfil')->assertRedirect('/cuenta/tipo');
        $this->postJson('/api/offline/v1/workspace/snapshots')->assertForbidden()->assertJsonPath('error', 'account_role_required');
        $this->getJson('/offline/session')->assertOk()->assertJsonPath('workspace_enabled', false)->assertJsonPath('fincas', []);
        $this->get('/cuenta/tipo')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('Veterinario');
        $this->postJson('/cuenta/tipo', ['account_role' => 'propietario', 'user_id' => 999])->assertUnprocessable();
        $this->assertNull($pending->fresh()->account_role);
        $this->post('/cuenta/tipo', ['account_role' => 'veterinario'])->assertRedirect('/dashboard');
        $this->assertSame(AccountRole::Veterinarian, $pending->fresh()->account_role);
        $this->postJson('/cuenta/tipo', ['account_role' => 'propietario'])->assertUnprocessable();
        $this->assertSame($pending->id, Auth::id());
        $this->assertSame(1, $pending->fresh()->credentials_version);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('fincas', 0);
    }

    public function test_profile_routes_and_workspace_cannot_change_role_and_vet_cannot_create_farms(): void
    {
        $vet = new User(['name' => 'Veterinario', 'email' => 'rol-perfil@example.test', 'password' => 'Ficticia123!']);
        $vet->forceFill(['account_role' => AccountRole::Veterinarian, 'role_selected_at' => now(), 'email_verified_at' => now()])->save();
        $this->actingAs($vet, 'web');
        $this->get('/fincas/create')->assertNotFound();
        $this->postJson('/fincas', ['nombre' => 'No permitida', 'latitud' => 1, 'longitud' => 1])->assertNotFound();
        $this->get('/cuenta/tipo')->assertRedirect('/dashboard');
        $this->putJson('/user/profile-information', ['name' => $vet->name, 'email' => $vet->email, 'account_role' => 'propietario'])->assertUnprocessable();
        $this->assertSame(AccountRole::Veterinarian, $vet->fresh()->account_role);
        $profile = WorkspaceProfile::firstOrCreate(['user_id' => $vet->id], ['name' => $vet->name]);
        $before = $profile->version;
        try {
            app(WorkspaceRecords::class)->write($vet, 'perfil', 'update', ['name' => 'Manipulado', 'base_version' => $before, 'account_role' => 'propietario'], $profile);
            $this->fail('El perfil aceptó un cambio de rol');
        } catch (ValidationException) {
            $this->assertSame($before, $profile->fresh()->version);
            $this->assertSame('Veterinario', $vet->fresh()->name);
        }
        $this->assertDatabaseCount('fincas', 0);
    }
}
