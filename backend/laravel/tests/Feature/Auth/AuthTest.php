<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGestionProData;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use BuildsGestionProData;
    use RefreshDatabase;

    public function test_login_returns_a_token(): void
    {
        $user = $this->makeUser('gestionnaire', [
            'email' => 'user@example.com',
            'password' => 'secret-pass',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'user@example.com',
            'password' => 'secret-pass',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonStructure(['message', 'user', 'token']);
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        $this->makeUser('gestionnaire', ['email' => 'user@example.com']);

        $this->postJson('/api/login', [
            'email' => 'user@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_unauthenticated_requests_are_rejected_with_401(): void
    {
        $this->getJson('/api/clients')->assertStatus(401);
        $this->getJson('/api/factures')->assertStatus(401);
        $this->getJson('/api/dashboard/stats')->assertStatus(401);
        $this->getJson('/api/notifications')->assertStatus(401);
        $this->postJson('/api/devis')->assertStatus(401);
    }

    public function test_authenticated_user_endpoint_returns_current_user(): void
    {
        $user = $this->makeUser('administrateur');
        Sanctum::actingAs($user);

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', $user->email);
    }

    public function test_administrator_can_register_a_manager(): void
    {
        Sanctum::actingAs($this->makeUser('administrateur'));

        $this->postJson('/api/register-manager', [
            'name' => 'Manager Test',
            'email' => 'manager@example.com',
            'password' => 'password123',
        ])->assertStatus(201)->assertJsonPath('user.role', 'gestionnaire');
    }

    public function test_manager_cannot_register_another_manager(): void
    {
        Sanctum::actingAs($this->makeUser('gestionnaire'));

        $this->postJson('/api/register-manager', [
            'name' => 'Autre Manager',
            'email' => 'autre@example.com',
            'password' => 'password123',
        ])->assertStatus(403);
    }

    public function test_register_admin_requires_the_setup_key(): void
    {
        config(['gestionpro.admin_setup_key' => 'setup-secret']);

        $payload = [
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
        ];

        $this->postJson('/api/register-admin', $payload)->assertStatus(403);

        $this->postJson('/api/register-admin', $payload, ['X-Admin-Setup-Key' => 'setup-secret'])
            ->assertStatus(201)
            ->assertJsonPath('user.role', 'administrateur');

        // Un seul administrateur peut être créé via ce endpoint.
        $this->postJson('/api/register-admin', [
            'name' => 'Admin 2',
            'email' => 'admin2@example.com',
            'password' => 'password123',
        ], ['X-Admin-Setup-Key' => 'setup-secret'])->assertStatus(403);
    }

    public function test_logout_deletes_the_current_access_token(): void
    {
        $user = User::create([
            'name' => 'User',
            'email' => 'logout@example.com',
            'password' => 'password123',
            'role' => 'gestionnaire',
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_repeated_administrator_registration_creates_exactly_one_administrator(): void
    {
        config(['gestionpro.admin_setup_key' => 'setup-secret']);

        $headers = ['X-Admin-Setup-Key' => 'setup-secret'];

        $this->postJson('/api/register-admin', [
            'name' => 'Admin un',
            'email' => 'admin-un@example.com',
            'password' => 'password123',
        ], $headers)->assertStatus(201);

        // Deuxième tentative (équivalent d'une requête simultanée) : refusée,
        // même message et même code HTTP qu'avant.
        $this->postJson('/api/register-admin', [
            'name' => 'Admin deux',
            'email' => 'admin-deux@example.com',
            'password' => 'password123',
        ], $headers)
            ->assertStatus(403)
            ->assertJsonPath('message', 'Administrator already exists.');

        $this->assertSame(1, User::where('role', 'administrateur')->count());
        $this->assertDatabaseMissing('users', ['email' => 'admin-deux@example.com']);
        // Une seule connexion créée : la tentative refusée n'émet pas de token.
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_existing_managers_do_not_block_administrator_initialization(): void
    {
        config(['gestionpro.admin_setup_key' => 'setup-secret']);

        $this->makeUser('gestionnaire', ['email' => 'gestionnaire@example.com']);

        $this->postJson('/api/register-admin', [
            'name' => 'Admin',
            'email' => 'admin-initial@example.com',
            'password' => 'password123',
        ], ['X-Admin-Setup-Key' => 'setup-secret'])
            ->assertStatus(201)
            ->assertJsonPath('user.role', 'administrateur');

        $this->assertSame(1, User::where('role', 'administrateur')->count());
        $this->assertSame(1, User::where('role', 'gestionnaire')->count());
    }
}
