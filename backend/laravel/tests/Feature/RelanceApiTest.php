<?php

namespace Tests\Feature;

use App\Models\Relance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGestionProData;
use Tests\TestCase;

class RelanceApiTest extends TestCase
{
    use BuildsGestionProData;
    use RefreshDatabase;

    public function test_a_reminder_can_be_created_for_an_unpaid_invoice(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));

        Sanctum::actingAs($user);

        $this->postJson('/api/relances', [
            'facture_id' => $facture->id,
            'date_relance' => now()->toDateString(),
        ])->assertStatus(201)
            ->assertJsonPath('data.statut', 'En attente')
            ->assertJsonPath('data.facture.id', $facture->id)
            ->assertJsonPath('data.facture.client.nom', 'Dupont');

        $this->assertDatabaseHas('relances', ['facture_id' => $facture->id, 'statut' => 'En attente']);
    }

    public function test_reminders_are_validated(): void
    {
        Sanctum::actingAs($this->makeUser());

        $this->postJson('/api/relances', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['facture_id', 'date_relance']);

        $this->postJson('/api/relances', [
            'facture_id' => 999999,
            'date_relance' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('facture_id');
    }

    public function test_a_reminder_requires_an_owned_invoice(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $foreign = $this->makeFacture($other, $this->makeClient($other));

        Sanctum::actingAs($user);

        $this->postJson('/api/relances', [
            'facture_id' => $foreign->id,
            'date_relance' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('facture_id');

        $this->assertDatabaseCount('relances', 0);
    }

    public function test_a_reminder_is_refused_for_a_paid_or_cancelled_invoice(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        $paid = $this->makeFacture($user, $client);
        $this->makePaiement($paid, 1000);
        $cancelled = $this->makeFacture($user, $client, [], ['statut' => 'Annulée']);

        Sanctum::actingAs($user);

        $this->postJson('/api/relances', [
            'facture_id' => $paid->id,
            'date_relance' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('facture_id');

        $this->postJson('/api/relances', [
            'facture_id' => $cancelled->id,
            'date_relance' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('facture_id');
    }

    public function test_a_reminder_can_be_updated_listed_and_deleted(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));
        $relance = Relance::create([
            'facture_id' => $facture->id,
            'date_relance' => now()->toDateString(),
            'statut' => 'En attente',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/relances')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/relances?statut=En attente')->assertOk()->assertJsonCount(1, 'data');

        $this->getJson("/api/relances/{$relance->id}")
            ->assertOk()
            ->assertJsonPath('data.facture_id', $facture->id);

        $this->patchJson("/api/relances/{$relance->id}", ['statut' => 'Envoyée'])
            ->assertOk()->assertJsonPath('data.statut', 'Envoyée');

        $this->deleteJson("/api/relances/{$relance->id}")->assertStatus(204);
        $this->assertDatabaseCount('relances', 0);
    }

    public function test_reminder_status_transitions_are_enforced(): void
    {
        $user = $this->makeUser();
        $relance = Relance::create([
            'facture_id' => $this->makeFacture($user, $this->makeClient($user))->id,
            'date_relance' => now()->toDateString(),
            'statut' => 'En attente',
        ]);

        Sanctum::actingAs($user);

        $this->patchJson("/api/relances/{$relance->id}", ['statut' => 'Envoyée'])
            ->assertOk()->assertJsonPath('data.statut', 'Envoyée');

        $this->patchJson("/api/relances/{$relance->id}", ['statut' => 'En attente'])
            ->assertStatus(422)->assertJsonValidationErrors('statut');
    }

    public function test_a_paid_or_cancelled_invoice_cannot_reactivate_a_reminder(): void
    {
        $user = $this->makeUser();
        $paid = $this->makeFacture($user, $this->makeClient($user));
        $paidRelance = Relance::create([
            'facture_id' => $paid->id,
            'date_relance' => now()->toDateString(),
            'statut' => 'Annulée',
        ]);
        $cancelled = $this->makeFacture($user, $this->makeClient($user), [], ['statut' => 'Annulée']);
        $cancelledRelance = Relance::create([
            'facture_id' => $cancelled->id,
            'date_relance' => now()->toDateString(),
            'statut' => 'Annulée',
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/paiements', [
            'facture_id' => $paid->id,
            'montant' => '1000.00',
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ])->assertCreated();

        $this->patchJson("/api/relances/{$paidRelance->id}", ['statut' => 'En attente'])
            ->assertStatus(422)->assertJsonValidationErrors('facture_id');
        $this->patchJson("/api/relances/{$cancelledRelance->id}", ['statut' => 'En attente'])
            ->assertStatus(422)->assertJsonValidationErrors('facture_id');
    }

    public function test_a_user_cannot_access_another_users_reminder(): void
    {
        $owner = $this->makeUser();
        $facture = $this->makeFacture($owner, $this->makeClient($owner));
        $relance = Relance::create([
            'facture_id' => $facture->id,
            'date_relance' => now()->toDateString(),
            'statut' => 'En attente',
        ]);

        Sanctum::actingAs($this->makeUser());

        $this->getJson("/api/relances/{$relance->id}")->assertStatus(403);
        $this->patchJson("/api/relances/{$relance->id}", ['statut' => 'Envoyée'])->assertStatus(403);
        $this->deleteJson("/api/relances/{$relance->id}")->assertStatus(403);
        $this->getJson('/api/relances')->assertOk()->assertJsonCount(0, 'data');
    }
}
