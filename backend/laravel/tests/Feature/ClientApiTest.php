<?php

namespace Tests\Feature;

use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGestionProData;
use Tests\TestCase;

class ClientApiTest extends TestCase
{
    use BuildsGestionProData;
    use RefreshDatabase;

    public function test_clients_index_is_scoped_to_the_authenticated_user(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $this->makeClient($owner, ['nom' => 'Proprietaire']);
        $this->makeClient($other, ['nom' => 'Autre']);

        Sanctum::actingAs($owner);

        $this->getJson('/api/clients')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nom', 'Proprietaire')
            ->assertJsonPath('meta.total', 1);
    }

    public function test_clients_can_be_searched_and_paginated(): void
    {
        $user = $this->makeUser();
        $this->makeClient($user, ['nom' => 'Martin', 'entreprise' => 'Alpha']);
        $this->makeClient($user, ['nom' => 'Bernard', 'entreprise' => 'Beta']);

        Sanctum::actingAs($user);

        $this->getJson('/api/clients?search=Alpha')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nom', 'Martin');

        $this->getJson('/api/clients?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.per_page', 1);
    }

    public function test_a_client_can_be_created(): void
    {
        Sanctum::actingAs($this->makeUser());

        $this->postJson('/api/clients', [
            'nom' => 'Durand',
            'prenom' => 'Alice',
            'entreprise' => 'ACME',
            'email' => 'alice@example.com',
            'telephone' => '0102030405',
            'adresse' => '2 avenue des Tests',
        ])->assertStatus(201)
            ->assertJsonPath('data.nom', 'Durand')
            ->assertJsonPath('data.nom_complet', 'Alice Durand');

        $this->assertDatabaseHas('clients', ['nom' => 'Durand', 'prenom' => 'Alice']);
    }

    public function test_client_creation_is_validated(): void
    {
        Sanctum::actingAs($this->makeUser());

        $this->postJson('/api/clients', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nom', 'prenom']);

        $this->postJson('/api/clients', [
            'nom' => 'Test',
            'prenom' => 'Test',
            'email' => 'not-an-email',
        ])->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_a_client_can_be_shown_and_updated_by_its_owner(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);

        Sanctum::actingAs($user);

        $this->getJson("/api/clients/{$client->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $client->id);

        $this->putJson("/api/clients/{$client->id}", ['prenom' => 'Pierre'])
            ->assertOk()
            ->assertJsonPath('data.prenom', 'Pierre');
    }

    public function test_a_user_cannot_access_another_users_client(): void
    {
        $owner = $this->makeUser();
        $intruder = $this->makeUser();
        $client = $this->makeClient($owner);

        Sanctum::actingAs($intruder);

        $this->getJson("/api/clients/{$client->id}")->assertStatus(403);
        $this->putJson("/api/clients/{$client->id}", ['nom' => 'Pirate'])->assertStatus(403);
        $this->deleteJson("/api/clients/{$client->id}")->assertStatus(403);

        $this->assertDatabaseHas('clients', ['id' => $client->id, 'nom' => 'Dupont', 'deleted_at' => null]);
    }

    public function test_a_client_is_soft_deleted_and_can_be_restored(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);

        Sanctum::actingAs($user);

        $this->deleteJson("/api/clients/{$client->id}")->assertStatus(204);

        $this->assertSoftDeleted('clients', ['id' => $client->id]);
        $this->getJson("/api/clients/{$client->id}")->assertStatus(404);

        $this->getJson('/api/clients?trashed=only')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->postJson("/api/clients/{$client->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.id', $client->id);

        $this->assertDatabaseHas('clients', ['id' => $client->id, 'deleted_at' => null]);
    }

    public function test_restoring_a_non_deleted_client_returns_422(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        Sanctum::actingAs($user);

        $this->postJson("/api/clients/{$client->id}/restore")->assertStatus(422);
    }

    public function test_missing_client_returns_404(): void
    {
        Sanctum::actingAs($this->makeUser());

        $this->getJson('/api/clients/999999')->assertStatus(404);

        $this->assertDatabaseCount('clients', 0);
        $this->assertTrue(Client::count() === 0);
    }
}
