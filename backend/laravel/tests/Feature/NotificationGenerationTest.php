<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Relance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGestionProData;
use Tests\TestCase;

class NotificationGenerationTest extends TestCase
{
    use BuildsGestionProData;
    use RefreshDatabase;

    public function test_payments_generate_notifications_and_cancel_pending_reminders_only_when_fully_paid(): void
    {
        $user = $this->makeUser();
        $facture = $this->makeFacture($user, $this->makeClient($user));
        $relance = Relance::create(['facture_id' => $facture->id, 'date_relance' => now()->toDateString(), 'statut' => 'En attente']);

        Sanctum::actingAs($user);

        $this->postJson('/api/paiements', ['facture_id' => $facture->id, 'montant' => '100.00', 'date' => now()->toDateString(), 'mode' => 'Virement'])->assertCreated();
        $this->assertDatabaseHas('relances', ['id' => $relance->id, 'statut' => 'En attente']);
        $this->assertDatabaseCount('notifications', 1);

        $this->postJson('/api/paiements', ['facture_id' => $facture->id, 'montant' => '900.00', 'date' => now()->toDateString(), 'mode' => 'Virement'])->assertCreated();

        $this->assertDatabaseHas('relances', ['id' => $relance->id, 'statut' => 'Annulée']);
        $this->assertDatabaseCount('notifications', 3);
        $this->assertDatabaseHas('notifications', ['facture_id' => $facture->id, 'type' => 'facture_payee']);
    }

    public function test_the_scheduled_generator_creates_due_and_overdue_notifications_once(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        $dueSoon = $this->makeFacture($user, $client, [], ['date_echeance' => now()->addDays(3)->toDateString()]);
        $overdue = $this->makeFacture($user, $client, [], ['date_echeance' => now()->subDay()->toDateString()]);

        Artisan::call('gestionpro:generate-invoice-notifications');
        Artisan::call('gestionpro:generate-invoice-notifications');

        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseHas('notifications', ['facture_id' => $dueSoon->id, 'type' => 'echeance_proche']);
        $this->assertDatabaseHas('notifications', ['facture_id' => $overdue->id, 'type' => 'facture_en_retard']);
        $this->assertSame(2, Notification::query()->where('user_id', $user->id)->where('lue', false)->count());
    }
}
