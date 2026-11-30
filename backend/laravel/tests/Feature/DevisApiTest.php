<?php

namespace Tests\Feature;

use App\Models\Devis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGestionProData;
use Tests\TestCase;

class DevisApiTest extends TestCase
{
    use BuildsGestionProData;
    use RefreshDatabase;

    public function test_a_quotation_is_created_with_server_side_totals(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        $produit = $this->makeProduit($user, ['reference' => 'PC-900', 'prix_unitaire' => 1200.50]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/devis', [
            'client_id' => $client->id,
            'date' => now()->toDateString(),
            // Montant volontairement faux : le serveur doit l'ignorer.
            'montant' => 1,
            'details' => [
                ['produit_id' => $produit->id, 'quantite' => 2],
                ['nom' => 'Installation', 'quantite' => 1, 'prix_unitaire' => 50],
            ],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.montant', '2451.00')
            ->assertJsonPath('data.statut', 'En attente')
            ->assertJsonPath('data.details.0.prix_catalogue', '1200.50')
            ->assertJsonPath('data.details.0.total_ligne', '2401.00')
            ->assertJsonPath('data.details.1.total_ligne', '50.00');

        $this->assertDatabaseHas('devis', ['client_id' => $client->id, 'montant' => 2451.00]);
        $this->assertDatabaseCount('devis_details', 2);
        $this->assertStringStartsWith('DEV-', Devis::first()->numero);
    }

    public function test_quotation_creation_is_validated(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        Sanctum::actingAs($user);

        $this->postJson('/api/devis', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['client_id', 'date', 'details']);

        $this->postJson('/api/devis', [
            'client_id' => $client->id,
            'date' => now()->toDateString(),
            'details' => [['nom' => 'Ligne invalide', 'quantite' => 0, 'prix_unitaire' => 10]],
        ])->assertStatus(422)->assertJsonValidationErrors('details.0.quantite');
    }

    public function test_a_client_from_another_user_is_rejected(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $client = $this->makeClient($other);

        Sanctum::actingAs($user);

        $this->postJson('/api/devis', [
            'client_id' => $client->id,
            'date' => now()->toDateString(),
            'details' => [['nom' => 'Ligne', 'quantite' => 1, 'prix_unitaire' => 10]],
        ])->assertStatus(422)->assertJsonValidationErrors('client_id');
    }

    public function test_a_product_from_another_user_is_rejected(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $client = $this->makeClient($user);
        $produit = $this->makeProduit($other);

        Sanctum::actingAs($user);

        $this->postJson('/api/devis', [
            'client_id' => $client->id,
            'date' => now()->toDateString(),
            'details' => [['produit_id' => $produit->id, 'quantite' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('details.0.produit_id');
    }

    public function test_a_quotation_can_be_shown_with_client_and_details(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        $devis = $this->makeDevis($user, $client);

        Sanctum::actingAs($user);

        $this->getJson("/api/devis/{$devis->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $devis->id)
            ->assertJsonPath('data.client.id', $client->id)
            ->assertJsonCount(1, 'data.details')
            ->assertJsonPath('data.montant', '1000.00');
    }

    public function test_a_pending_quotation_can_be_updated_and_totals_are_recalculated(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        $devis = $this->makeDevis($user, $client);

        Sanctum::actingAs($user);

        $this->putJson("/api/devis/{$devis->id}", [
            'details' => [['nom' => 'Nouvelle ligne', 'quantite' => 3, 'prix_unitaire' => 200]],
        ])->assertOk()
            ->assertJsonPath('data.montant', '600.00')
            ->assertJsonCount(1, 'data.details');

        $this->assertDatabaseHas('devis', ['id' => $devis->id, 'montant' => 600.00]);
    }

    public function test_a_non_pending_quotation_cannot_be_updated(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        $devis = $this->makeDevis($user, $client, [], ['statut' => 'Envoyé']);

        Sanctum::actingAs($user);

        $this->putJson("/api/devis/{$devis->id}", ['date' => now()->toDateString()])
            ->assertStatus(422)
            ->assertJsonValidationErrors('devis');
    }

    public function test_quotation_status_follows_the_allowed_transitions(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        $devis = $this->makeDevis($user, $client);

        Sanctum::actingAs($user);

        $this->patchJson("/api/devis/{$devis->id}/status", ['statut' => 'Envoyé'])
            ->assertOk()->assertJsonPath('data.statut', 'Envoyé');

        // Retour arrière interdit.
        $this->patchJson("/api/devis/{$devis->id}/status", ['statut' => 'En attente'])
            ->assertStatus(422);

        $this->patchJson("/api/devis/{$devis->id}/status", ['statut' => 'Accepté'])
            ->assertOk()->assertJsonPath('data.statut', 'Accepté');

        // "Converti" est réservé à la conversion.
        $this->patchJson("/api/devis/{$devis->id}/status", ['statut' => 'Converti'])
            ->assertStatus(422);

        $this->patchJson("/api/devis/{$devis->id}/status", ['statut' => 'Inconnu'])
            ->assertStatus(422);
    }

    public function test_a_quotation_without_invoice_can_be_deleted(): void
    {
        $user = $this->makeUser();
        $devis = $this->makeDevis($user, $this->makeClient($user));
        Sanctum::actingAs($user);

        $this->deleteJson("/api/devis/{$devis->id}")->assertStatus(204);

        $this->assertDatabaseMissing('devis', ['id' => $devis->id]);
        $this->assertDatabaseCount('devis_details', 0);
    }

    public function test_a_user_cannot_access_another_users_quotation(): void
    {
        $owner = $this->makeUser();
        $devis = $this->makeDevis($owner, $this->makeClient($owner));

        Sanctum::actingAs($this->makeUser());

        $this->getJson("/api/devis/{$devis->id}")->assertStatus(403);
        $this->deleteJson("/api/devis/{$devis->id}")->assertStatus(403);
        $this->patchJson("/api/devis/{$devis->id}/status", ['statut' => 'Envoyé'])->assertStatus(403);
    }

    public function test_quotations_can_be_filtered_by_status_and_searched(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user, ['nom' => 'Recherche']);
        $this->makeDevis($user, $client);
        $this->makeDevis($user, $client, [], ['statut' => 'Accepté']);
        $this->makeDevis($user, $this->makeClient($user), [], ['statut' => 'Envoyé']);

        Sanctum::actingAs($user);

        $this->getJson('/api/devis?statut=Accepté')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/devis?search=Recherche')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_a_quotation_can_be_updated_without_resending_its_details(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        $autre = $this->makeClient($user, ['nom' => 'Martin', 'email' => 'martin@example.com']);
        $devis = $this->makeDevis($user, $client, [
            ['nom' => 'Ligne A', 'prix_catalogue' => 500.00, 'prix_unitaire' => 500.00, 'quantite' => 2],
        ]);

        Sanctum::actingAs($user);

        // Aucun "details" dans la requête : les lignes existantes sont conservées.
        $this->putJson("/api/devis/{$devis->id}", ['client_id' => $autre->id])
            ->assertOk()
            ->assertJsonPath('data.montant', '1000.00')
            ->assertJsonPath('data.client.id', $autre->id)
            ->assertJsonCount(1, 'data.details')
            ->assertJsonPath('data.details.0.nom', 'Ligne A');

        $devis->refresh();

        $this->assertSame('1000.00', $devis->montant);
        $this->assertSame(1, $devis->details()->count());
        $this->assertSame('Ligne A', $devis->details()->first()->nom);
    }

    public function test_a_quotation_date_can_be_updated_alone(): void
    {
        $user = $this->makeUser();
        $devis = $this->makeDevis($user, $this->makeClient($user));
        $nouvelleDate = now()->addDays(10)->toDateString();

        Sanctum::actingAs($user);

        $this->putJson("/api/devis/{$devis->id}", ['date' => $nouvelleDate])
            ->assertOk()
            ->assertJsonPath('data.date', $nouvelleDate)
            ->assertJsonCount(1, 'data.details');

        $devis->refresh();

        $this->assertSame($nouvelleDate, $devis->date->toDateString());
        $this->assertSame(1, $devis->details()->count());
    }

    public function test_quotation_details_are_replaced_and_totals_recalculated_when_provided(): void
    {
        $user = $this->makeUser();
        $devis = $this->makeDevis($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        $this->putJson("/api/devis/{$devis->id}", [
            'details' => [
                ['nom' => 'Ligne 1', 'quantite' => 2, 'prix_unitaire' => 100.25],
                ['nom' => 'Ligne 2', 'quantite' => 1, 'prix_unitaire' => 499.50],
            ],
        ])->assertOk()
            ->assertJsonPath('data.montant', '700.00')
            ->assertJsonCount(2, 'data.details');

        $this->assertDatabaseCount('devis_details', 2);
        $this->assertDatabaseMissing('devis_details', ['nom' => 'Prestation']);
        $this->assertDatabaseHas('devis', ['id' => $devis->id, 'montant' => 700.00]);
    }

    public function test_replacement_details_are_validated_and_leave_the_quotation_untouched(): void
    {
        $user = $this->makeUser();
        $devis = $this->makeDevis($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        // Liste vide : refusée.
        $this->putJson("/api/devis/{$devis->id}", ['details' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('details');

        // Quantité invalide : refusée.
        $this->putJson("/api/devis/{$devis->id}", [
            'details' => [['nom' => 'Ligne invalide', 'quantite' => 0, 'prix_unitaire' => 10]],
        ])->assertStatus(422)->assertJsonValidationErrors('details.0.quantite');

        // Produit d'un autre utilisateur : refusé.
        $this->putJson("/api/devis/{$devis->id}", [
            'details' => [['produit_id' => $this->makeProduit($this->makeUser())->id, 'quantite' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('details.0.produit_id');

        $devis->refresh();

        $this->assertSame('1000.00', $devis->montant);
        $this->assertSame(1, $devis->details()->count());
    }
}
