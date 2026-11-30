<?php

namespace Tests\Feature;

use App\Models\Devis;
use App\Models\Facture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGestionProData;
use Tests\TestCase;

class DevisConversionTest extends TestCase
{
    use BuildsGestionProData;
    use RefreshDatabase;

    public function test_an_accepted_quotation_is_converted_into_an_invoice(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user, ['nom' => 'Converti', 'prenom' => 'Client']);
        $devis = $this->makeDevis($user, $client, [
            ['nom' => 'Ligne A', 'reference' => 'A-1', 'prix_catalogue' => 300, 'prix_unitaire' => 250, 'quantite' => 2],
            ['nom' => 'Ligne B', 'prix_catalogue' => 100, 'prix_unitaire' => 100, 'quantite' => 1],
        ], ['statut' => 'Accepté']);

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/devis/{$devis->id}/convert");

        $response->assertStatus(201)
            ->assertJsonPath('data.devis_id', $devis->id)
            ->assertJsonPath('data.client_id', $client->id)
            ->assertJsonPath('data.montant', '600.00')
            ->assertJsonPath('data.statut', 'En attente')
            ->assertJsonPath('data.client_snapshot.nom', 'Converti')
            ->assertJsonCount(2, 'data.details')
            ->assertJsonPath('data.details.0.prix_unitaire', '250.00');

        $this->assertDatabaseHas('factures', ['devis_id' => $devis->id, 'montant' => 600.00]);
        $this->assertDatabaseCount('facture_details', 2);
        $this->assertDatabaseHas('devis', ['id' => $devis->id, 'statut' => 'Converti']);

        $facture = Facture::where('devis_id', $devis->id)->firstOrFail();
        $this->assertStringStartsWith('FAC-', $facture->numero);
        $this->assertSame($client->nom, $facture->client_nom);
    }

    public function test_conversion_accepts_custom_dates(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        $devis = $this->makeDevis($user, $client, [], ['statut' => 'Accepté']);

        Sanctum::actingAs($user);

        $this->postJson("/api/devis/{$devis->id}/convert", [
            'date_emission' => '2026-01-10',
            'date_echeance' => '2026-02-10',
        ])->assertStatus(201)
            ->assertJsonPath('data.date_emission', '2026-01-10')
            ->assertJsonPath('data.date_echeance', '2026-02-10');
    }

    public function test_a_quotation_that_is_not_accepted_cannot_be_converted(): void
    {
        $user = $this->makeUser();
        $devis = $this->makeDevis($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        $this->postJson("/api/devis/{$devis->id}/convert")
            ->assertStatus(422)
            ->assertJsonValidationErrors('devis');

        $this->assertDatabaseCount('factures', 0);
    }

    public function test_a_quotation_cannot_be_converted_twice(): void
    {
        $user = $this->makeUser();
        $devis = $this->makeDevis($user, $this->makeClient($user), [], ['statut' => 'Accepté']);

        Sanctum::actingAs($user);

        $this->postJson("/api/devis/{$devis->id}/convert")->assertStatus(201);
        $this->postJson("/api/devis/{$devis->id}/convert")->assertStatus(422);

        $this->assertDatabaseCount('factures', 1);
    }

    public function test_a_converted_quotation_cannot_be_deleted(): void
    {
        $user = $this->makeUser();
        $devis = $this->makeDevis($user, $this->makeClient($user), [], ['statut' => 'Accepté']);

        Sanctum::actingAs($user);

        $this->postJson("/api/devis/{$devis->id}/convert")->assertStatus(201);
        $this->deleteJson("/api/devis/{$devis->id}")->assertStatus(422);

        $this->assertDatabaseHas('devis', ['id' => $devis->id]);
    }

    public function test_a_user_cannot_convert_another_users_quotation(): void
    {
        $owner = $this->makeUser();
        $devis = $this->makeDevis($owner, $this->makeClient($owner), [], ['statut' => 'Accepté']);

        Sanctum::actingAs($this->makeUser());

        $this->postJson("/api/devis/{$devis->id}/convert")->assertStatus(403);
        $this->assertDatabaseCount('factures', 0);
    }

    public function test_conversion_preserves_the_quotation_total(): void
    {
        $user = $this->makeUser();
        $devis = $this->makeDevis($user, $this->makeClient($user), [
            ['nom' => 'Ligne', 'prix_catalogue' => 99.99, 'prix_unitaire' => 99.99, 'quantite' => 3],
        ], ['statut' => 'Accepté']);

        Sanctum::actingAs($user);

        $this->postJson("/api/devis/{$devis->id}/convert")
            ->assertStatus(201)
            ->assertJsonPath('data.montant', '299.97');

        $this->assertDatabaseHas('devis', ['id' => $devis->id]);
        $this->assertSame('299.97', Devis::find($devis->id)->montant);
    }
}
