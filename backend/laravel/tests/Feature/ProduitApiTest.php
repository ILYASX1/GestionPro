<?php

namespace Tests\Feature;

use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGestionProData;
use Tests\TestCase;

class ProduitApiTest extends TestCase
{
    use BuildsGestionProData;
    use RefreshDatabase;

    public function test_products_can_be_created_and_listed(): void
    {
        $user = $this->makeUser();
        Sanctum::actingAs($user);

        $this->postJson('/api/produits', [
            'reference' => 'PC-001',
            'nom' => 'Lenovo ThinkPad',
            'marque' => 'Lenovo',
            'prix_unitaire' => 1499.99,
        ])->assertStatus(201)
            ->assertJsonPath('data.reference', 'PC-001')
            ->assertJsonPath('data.prix_unitaire', '1499.99');

        $this->getJson('/api/produits?search=ThinkPad')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference', 'PC-001');
    }

    public function test_product_creation_is_validated(): void
    {
        Sanctum::actingAs($this->makeUser());

        $this->postJson('/api/produits', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reference', 'nom', 'prix_unitaire']);

        $this->postJson('/api/produits', [
            'reference' => 'PC-002',
            'nom' => 'Test',
            'prix_unitaire' => -10,
        ])->assertStatus(422)->assertJsonValidationErrors('prix_unitaire');
    }

    public function test_reference_is_unique_per_user_only(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        $this->makeProduit($user, ['reference' => 'SAME-REF']);
        $this->makeProduit($other, ['reference' => 'SAME-REF']);

        Sanctum::actingAs($user);

        $this->postJson('/api/produits', [
            'reference' => 'SAME-REF',
            'nom' => 'Doublon',
            'prix_unitaire' => 10,
        ])->assertStatus(422)->assertJsonValidationErrors('reference');
    }

    public function test_a_product_can_be_updated_by_its_owner(): void
    {
        $user = $this->makeUser();
        $produit = $this->makeProduit($user, ['reference' => 'PC-100']);
        Sanctum::actingAs($user);

        $this->putJson("/api/produits/{$produit->id}", [
            'nom' => 'Nouveau nom',
            'prix_unitaire' => 800,
        ])->assertOk()
            ->assertJsonPath('data.nom', 'Nouveau nom')
            ->assertJsonPath('data.prix_unitaire', '800.00');
    }

    public function test_a_user_cannot_access_another_users_product(): void
    {
        $owner = $this->makeUser();
        $intruder = $this->makeUser();
        $produit = $this->makeProduit($owner);

        Sanctum::actingAs($intruder);

        $this->getJson("/api/produits/{$produit->id}")->assertStatus(403);
        $this->deleteJson("/api/produits/{$produit->id}")->assertStatus(403);
    }

    public function test_a_product_is_soft_deleted_and_restored(): void
    {
        $user = $this->makeUser();
        $produit = $this->makeProduit($user, ['reference' => 'PC-DEL']);
        Sanctum::actingAs($user);

        $this->deleteJson("/api/produits/{$produit->id}")->assertStatus(204);
        $this->assertSoftDeleted('produits', ['id' => $produit->id]);

        $this->getJson('/api/produits')->assertOk()->assertJsonCount(0, 'data');

        $this->postJson("/api/produits/{$produit->id}/restore")->assertOk();
        $this->assertDatabaseHas('produits', ['id' => $produit->id, 'deleted_at' => null]);
    }

    public function test_products_listing_only_returns_owned_records(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $this->makeProduit($user);
        $this->makeProduit($other);
        // Un client lié à un autre utilisateur ne doit pas fuiter non plus.
        Client::create(['user_id' => $other->id, 'nom' => 'X', 'prenom' => 'Y']);

        Sanctum::actingAs($user);

        $this->getJson('/api/produits')->assertOk()->assertJsonPath('meta.total', 1);
    }
}
