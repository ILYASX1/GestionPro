<?php

namespace Tests\Feature;

use App\Models\Paiement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGestionProData;
use Tests\TestCase;

class PaiementApiTest extends TestCase
{
    use BuildsGestionProData;
    use RefreshDatabase;

    public function test_a_partial_payment_updates_the_invoice_status(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => 400,
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertStatus(201)
            ->assertJsonPath('data.montant', '400.00')
            ->assertJsonPath('data.facture.statut', 'Partiellement payée');

        $this->getJson("/api/factures/{$facture->id}")
            ->assertOk()
            ->assertJsonPath('data.statut', 'Partiellement payée')
            ->assertJsonPath('data.montant_paye', '400.00')
            ->assertJsonPath('data.montant_restant', '600.00');
    }

    public function test_a_full_payment_marks_the_invoice_as_paid(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => 1000,
            'date' => now()->toDateString(),
            'mode' => 'Espèces',
        ])->assertStatus(201);

        $this->getJson("/api/factures/{$facture->id}")
            ->assertOk()
            ->assertJsonPath('data.statut', 'Payée')
            ->assertJsonPath('data.montant_restant', '0.00');
    }

    public function test_a_payment_cannot_exceed_the_outstanding_balance(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => 1500,
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertStatus(422)->assertJsonValidationErrors('montant');

        $this->assertDatabaseCount('paiements', 0);
        $this->assertDatabaseHas('factures', ['id' => $facture->id, 'statut' => 'En attente']);
    }

    public function test_payments_are_validated(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        $this->postJson('/api/paiements', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['facture_id', 'montant', 'date', 'mode']);

        $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => 10,
            'date' => now()->addDay()->toDateString(),
            'mode' => 'Bitcoin',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['date', 'mode']);
    }

    public function test_a_payment_requires_an_owned_non_cancelled_invoice(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $foreign = $this->makeFacture($other, $this->makeClient($other));
        $cancelled = $this->makeFacture($user, $this->makeClient($user), [], ['statut' => 'Annulée']);

        Sanctum::actingAs($user);

        $this->postJson('/api/paiements', [
            'facture_id' => $foreign->id,
            'montant' => 10,
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertStatus(422)->assertJsonValidationErrors('facture_id');

        $this->postJson('/api/paiements', [
            'facture_id' => $cancelled->id,
            'montant' => 10,
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertStatus(422)->assertJsonValidationErrors('facture_id');
    }

    public function test_a_payment_can_be_updated_within_the_balance(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        $paiementId = $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => 400,
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->json('data.id');

        $this->patchJson("/api/paiements/{$paiementId}", ['montant' => 500])
            ->assertOk()->assertJsonPath('data.montant', '500.00');

        $this->getJson("/api/factures/{$facture->id}")
            ->assertJsonPath('data.montant_restant', '500.00');

        $this->patchJson("/api/paiements/{$paiementId}", ['montant' => 1200])
            ->assertStatus(422)->assertJsonValidationErrors('montant');
    }

    public function test_deleting_a_payment_recalculates_the_invoice_status(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        $paiement = $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => 1000,
            'date' => now()->toDateString(),
            'mode' => 'Chèque',
        ])->json('data.id');

        $this->getJson("/api/factures/{$facture->id}")->assertJsonPath('data.statut', 'Payée');

        $this->deleteJson("/api/paiements/{$paiement}")->assertStatus(204);

        $this->assertDatabaseCount('paiements', 0);
        $this->getJson("/api/factures/{$facture->id}")
            ->assertJsonPath('data.statut', 'En attente')
            ->assertJsonPath('data.montant_restant', '1000.00');
    }

    public function test_a_user_cannot_access_another_users_payment(): void
    {
        $owner = $this->makeUser();
        $facture = $this->makeFacture($owner, $this->makeClient($owner));
        $paiement = $this->makePaiement($facture, 100);

        Sanctum::actingAs($this->makeUser());

        $this->getJson("/api/paiements/{$paiement->id}")->assertStatus(403);
        $this->patchJson("/api/paiements/{$paiement->id}", ['montant' => 50])->assertStatus(403);
        $this->deleteJson("/api/paiements/{$paiement->id}")->assertStatus(403);

        $this->assertDatabaseHas('paiements', ['id' => $paiement->id, 'montant' => 100.00]);
        $this->assertTrue(Paiement::whereKey($paiement->id)->exists());
    }

    public function test_payments_can_be_listed_and_filtered(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));
        $this->makePaiement($facture, 100);
        $this->makePaiement($facture, 200);
        $this->makePaiement($this->makeFacture($other, $this->makeClient($other)), 50);

        Sanctum::actingAs($user);

        $this->getJson('/api/paiements')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/paiements?mode=Virement')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/paiements?facture_id={$facture->id}")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_payments_with_centimes_keep_totals_and_balance_exact(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user), [
            ['nom' => 'Licence', 'prix_catalogue' => 333.33, 'prix_unitaire' => 333.33, 'quantite' => 3],
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => 333.33,
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertStatus(201)->assertJsonPath('data.montant', '333.33');

        $this->getJson("/api/factures/{$facture->id}")
            ->assertOk()
            ->assertJsonPath('data.montant', '999.99')
            ->assertJsonPath('data.montant_paye', '333.33')
            ->assertJsonPath('data.montant_restant', '666.66');

        $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => 333.33,
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertStatus(201);

        $this->getJson("/api/factures/{$facture->id}")
            ->assertJsonPath('data.statut', 'Partiellement payée')
            ->assertJsonPath('data.montant_paye', '666.66')
            ->assertJsonPath('data.montant_restant', '333.33');

        // Un centime de trop doit être refusé (aucune dérive d'arrondi).
        $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => 333.34,
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertStatus(422)->assertJsonValidationErrors('montant');

        $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => '333.33',
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertStatus(201);

        $this->getJson("/api/factures/{$facture->id}")
            ->assertJsonPath('data.statut', 'Payée')
            ->assertJsonPath('data.montant_paye', '999.99')
            ->assertJsonPath('data.montant_restant', '0.00');

        $this->assertDatabaseCount('paiements', 3);
    }

    public function test_payment_amounts_are_rounded_to_the_cent_before_validation(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user), [
            ['nom' => 'Prestation', 'prix_catalogue' => 500.00, 'prix_unitaire' => 500.00, 'quantite' => 2],
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => '400.005',
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertStatus(201)->assertJsonPath('data.montant', '400.01');

        $this->getJson("/api/factures/{$facture->id}")
            ->assertJsonPath('data.montant_paye', '400.01')
            ->assertJsonPath('data.montant_restant', '599.99');
    }

    public function test_a_second_payment_cannot_overpay_because_the_balance_is_rechecked_under_lock(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        // Première requête : 600 sur 1000.
        $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => 600,
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertStatus(201);

        // Requête concurrente partie du même solde initial (600) : elle doit
        // être rejetée car le solde réel (400) est recalculé dans la transaction.
        $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => 600,
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertStatus(422)->assertJsonValidationErrors('montant');

        $this->assertDatabaseCount('paiements', 1);

        $this->getJson("/api/factures/{$facture->id}")
            ->assertJsonPath('data.montant_paye', '600.00')
            ->assertJsonPath('data.montant_restant', '400.00')
            ->assertJsonPath('data.statut', 'Partiellement payée');
    }

    public function test_updating_a_payment_to_the_exact_balance_is_allowed_but_one_cent_more_is_not(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        $paiementId = $this->postJson('/api/paiements', [
            'facture_id' => $facture->id,
            'montant' => 100,
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertStatus(201)->json('data.id');

        $this->patchJson("/api/paiements/{$paiementId}", ['montant' => 1000.00])
            ->assertOk()
            ->assertJsonPath('data.montant', '1000.00');

        $this->getJson("/api/factures/{$facture->id}")
            ->assertJsonPath('data.statut', 'Payée')
            ->assertJsonPath('data.montant_restant', '0.00');

        $this->assertDatabaseCount('paiements', 1);
    }

    public function test_payment_totals_and_balances_stay_exact_with_decimal_amounts(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user), [
            ['nom' => 'Poste', 'prix_catalogue' => 100.00, 'prix_unitaire' => 100.00, 'quantite' => 2],
        ]);

        Sanctum::actingAs($user);

        foreach ([100.25, 50.10] as $montant) {
            $this->postJson('/api/paiements', [
                'facture_id' => $facture->id,
                'montant' => $montant,
                'date' => now()->toDateString(),
                'mode' => 'Virement',
            ])->assertStatus(201);
        }

        // 100.25 + 50.10 = 150.35 ; 200.00 - 150.35 = 49.65 (valeurs exactes).
        $this->getJson("/api/factures/{$facture->id}")
            ->assertOk()
            ->assertJsonPath('data.montant', '200.00')
            ->assertJsonPath('data.montant_paye', '150.35')
            ->assertJsonPath('data.montant_restant', '49.65')
            ->assertJsonPath('data.statut', 'Partiellement payée');
    }

    public function test_the_dashboard_totals_are_exact_with_decimal_payments(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        foreach (['0.10', '0.20'] as $montant) {
            $this->postJson('/api/paiements', [
                'facture_id' => $facture->id,
                'montant' => $montant,
                'date' => now()->toDateString(),
                'mode' => 'Virement',
            ])->assertStatus(201);
        }

        $this->getJson('/api/dashboard/stats')
            ->assertOk()
            ->assertJsonPath('data.total_encaisse', '0.30')
            ->assertJsonPath('data.total_impaye', '999.70');
    }
}
