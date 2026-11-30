<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGestionProData;
use Tests\TestCase;

class FactureApiTest extends TestCase
{
    use BuildsGestionProData;
    use RefreshDatabase;

    public function test_an_invoice_is_created_with_a_client_snapshot(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user, ['nom' => 'Martin', 'prenom' => 'Sophie']);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/factures', [
            'client_id' => $client->id,
            'date_emission' => '2026-03-01',
            'date_echeance' => '2026-03-31',
            'montant' => 999999,
            'details' => [
                ['nom' => 'Ordinateur', 'quantite' => 2, 'prix_unitaire' => 750.25],
                ['nom' => 'Livraison', 'quantite' => 1, 'prix_unitaire' => 49.50],
            ],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.montant', '1550.00')
            ->assertJsonPath('data.statut', 'En attente')
            ->assertJsonPath('data.client_snapshot.nom', 'Martin');

        $data = $response->json('data');
        $this->assertSame('Martin', $data['client_snapshot']['nom']);
        $this->assertSame('Sophie', $data['client_snapshot']['prenom']);
        $this->assertStringStartsWith('FAC-', $data['numero']);

        $this->assertDatabaseHas('factures', [
            'client_id' => $client->id,
            'client_nom' => 'Martin',
            'montant' => 1550.00,
        ]);
        $this->assertDatabaseCount('facture_details', 2);
    }

    public function test_invoice_validation_rules(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        Sanctum::actingAs($user);

        $this->postJson('/api/factures', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['client_id', 'date_emission', 'date_echeance', 'details']);

        $this->postJson('/api/factures', [
            'client_id' => $client->id,
            'date_emission' => '2026-03-31',
            'date_echeance' => '2026-03-01',
            'details' => [['nom' => 'Ligne', 'quantite' => 1, 'prix_unitaire' => 10]],
        ])->assertStatus(422)->assertJsonValidationErrors('date_echeance');
    }

    public function test_an_invoice_can_be_shown_with_details_and_balances(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        $facture = $this->makeFacture($user, $client, [
            ['nom' => 'Ligne', 'prix_catalogue' => 500, 'prix_unitaire' => 500, 'quantite' => 2],
        ]);
        $this->makePaiement($facture, 300);

        Sanctum::actingAs($user);

        $this->getJson("/api/factures/{$facture->id}")
            ->assertOk()
            ->assertJsonPath('data.montant', '1000.00')
            ->assertJsonPath('data.montant_paye', '300.00')
            ->assertJsonPath('data.montant_restant', '700.00')
            ->assertJsonCount(1, 'data.details')
            ->assertJsonCount(1, 'data.paiements')
            ->assertJsonPath('data.client.id', $client->id);
    }

    public function test_invoices_are_listed_only_for_the_owner_and_can_be_filtered(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $client = $this->makeClient($user, ['nom' => 'Filtre']);
        $this->makeFacture($user, $client, [], ['statut' => 'Payée']);
        $this->makeFacture($user, $client, [], ['statut' => 'En attente']);
        $this->makeFacture($other, $this->makeClient($other));

        Sanctum::actingAs($user);

        $this->getJson('/api/factures')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/factures?statut=Payée')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/factures?search=Filtre')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_a_pending_invoice_can_be_updated_with_recalculated_totals(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        $facture = $this->makeFacture($user, $client);

        Sanctum::actingAs($user);

        $this->putJson("/api/factures/{$facture->id}", [
            'details' => [['nom' => 'Ligne', 'quantite' => 3, 'prix_unitaire' => 100]],
        ])->assertOk()->assertJsonPath('data.montant', '300.00');

        $this->assertDatabaseHas('factures', ['id' => $facture->id, 'montant' => 300.00]);
    }

    public function test_a_paid_invoice_cannot_be_updated(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user), [], ['statut' => 'Payée']);
        Sanctum::actingAs($user);

        $this->putJson("/api/factures/{$facture->id}", ['date_echeance' => '2026-12-31'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('facture');
    }

    public function test_an_invoice_with_payments_cannot_be_updated(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));
        $this->makePaiement($facture, 100);

        Sanctum::actingAs($user);

        $this->putJson("/api/factures/{$facture->id}", ['date_echeance' => '2026-12-31'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('facture');
    }

    public function test_an_invoice_can_be_cancelled_and_reactivated(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));
        Sanctum::actingAs($user);

        $this->patchJson("/api/factures/{$facture->id}/status", ['statut' => 'Annulée'])
            ->assertOk()->assertJsonPath('data.statut', 'Annulée');

        $this->patchJson("/api/factures/{$facture->id}/status", ['statut' => 'En attente'])
            ->assertOk()->assertJsonPath('data.statut', 'En attente');
    }

    public function test_manual_payment_statuses_are_rejected(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));
        Sanctum::actingAs($user);

        $this->patchJson("/api/factures/{$facture->id}/status", ['statut' => 'Payée'])
            ->assertStatus(422);

        $this->patchJson("/api/factures/{$facture->id}/status", ['statut' => 'Partiellement payée'])
            ->assertStatus(422);
    }

    public function test_an_invoice_with_payments_cannot_be_cancelled(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));
        $this->makePaiement($facture, 100);

        Sanctum::actingAs($user);

        $this->patchJson("/api/factures/{$facture->id}/status", ['statut' => 'Annulée'])
            ->assertStatus(422);
    }

    public function test_a_user_cannot_access_another_users_invoice(): void
    {
        $owner = $this->makeUser();
        $facture = $this->makeFacture($owner, $this->makeClient($owner));

        Sanctum::actingAs($this->makeUser());

        $this->getJson("/api/factures/{$facture->id}")->assertStatus(403);
        $this->putJson("/api/factures/{$facture->id}", ['date_echeance' => '2026-12-31'])->assertStatus(403);
        $this->patchJson("/api/factures/{$facture->id}/status", ['statut' => 'Annulée'])->assertStatus(403);
    }

    public function test_an_invoice_can_be_created_from_an_accepted_quotation(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        $devis = $this->makeDevis($user, $client, [], ['statut' => 'Accepté']);

        Sanctum::actingAs($user);

        $this->postJson('/api/factures', [
            'devis_id' => $devis->id,
            'client_id' => $client->id,
        ])->assertStatus(201)
            ->assertJsonPath('data.devis_id', $devis->id)
            ->assertJsonPath('data.montant', '1000.00');

        $this->assertDatabaseHas('devis', ['id' => $devis->id, 'statut' => 'Converti']);
    }
}
