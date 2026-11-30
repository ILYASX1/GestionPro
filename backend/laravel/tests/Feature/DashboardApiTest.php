<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGestionProData;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use BuildsGestionProData;
    use RefreshDatabase;

    public function test_dashboard_statistics_reflect_the_authenticated_users_data(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        $client = $this->makeClient($user);
        $this->makeProduit($user);
        $this->makeProduit($user);
        $this->makeDevis($user, $client);
        $this->makeDevis($user, $client, [], ['statut' => 'Accepté']);

        $partielle = $this->makeFacture($user, $client, [], ['statut' => 'Partiellement payée']);
        $this->makePaiement($partielle, 300);
        $this->makeFacture($user, $client, [], ['statut' => 'Payée']);
        $this->makeFacture($user, $client, [], ['statut' => 'Annulée']);

        // Données d'un autre utilisateur : elles ne doivent jamais compter.
        $otherClient = $this->makeClient($other);
        $this->makeFacture($other, $otherClient);
        $this->makeProduit($other);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/dashboard/stats')->assertOk();

        $response->assertJsonPath('data.total_clients', 1)
            ->assertJsonPath('data.total_produits', 2)
            ->assertJsonPath('data.total_devis', 2)
            ->assertJsonPath('data.total_factures', 3)
            ->assertJsonPath('data.total_encaisse', '300.00')
            ->assertJsonPath('data.total_impaye', '700.00')
            ->assertJsonPath('data.factures_payees', 1)
            ->assertJsonPath('data.factures_non_payees', 0)
            ->assertJsonPath('data.factures_partiellement_payees', 1)
            ->assertJsonPath('data.factures_annulees', 1);

        $this->assertCount(3, $response->json('data.recent_factures'));
        $this->assertCount(1, $response->json('data.recent_paiements'));
    }

    public function test_dashboard_only_counts_owned_payments_as_revenue(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        $this->makePaiement($this->makeFacture($user, $this->makeClient($user)), 150);
        $this->makePaiement($this->makeFacture($other, $this->makeClient($other)), 900);

        Sanctum::actingAs($user);

        $this->getJson('/api/dashboard/stats')
            ->assertOk()
            ->assertJsonPath('data.total_encaisse', '150.00')
            ->assertJsonPath('data.total_impaye', '850.00');
    }

    public function test_dashboard_requires_authentication(): void
    {
        $this->getJson('/api/dashboard/stats')->assertStatus(401);
    }
}
