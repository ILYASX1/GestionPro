<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGestionProData;
use Tests\TestCase;

class NumeroServiceTest extends TestCase
{
    use BuildsGestionProData;
    use RefreshDatabase;

    public function test_invoice_and_quotation_numbers_are_unique_and_keep_the_existing_format(): void
    {
        $user = $this->makeUser();
        $client = $this->makeClient($user);
        Sanctum::actingAs($user);

        $devisNumbers = [];
        $factureNumbers = [];

        foreach ([1, 2] as $ignored) {
            $devisNumbers[] = $this->postJson('/api/devis', [
                'client_id' => $client->id,
                'date' => now()->toDateString(),
                'details' => [['nom' => 'Prestation', 'quantite' => 1, 'prix_unitaire' => '10.00']],
            ])->assertCreated()->json('data.numero');

            $factureNumbers[] = $this->postJson('/api/factures', [
                'client_id' => $client->id,
                'date_emission' => now()->toDateString(),
                'date_echeance' => now()->addDays(30)->toDateString(),
                'details' => [['nom' => 'Prestation', 'quantite' => 1, 'prix_unitaire' => '10.00']],
            ])->assertCreated()->json('data.numero');
        }

        $this->assertCount(2, array_unique($devisNumbers));
        $this->assertCount(2, array_unique($factureNumbers));
        $this->assertMatchesRegularExpression('/^DEV-'.now()->format('Y').'-\\d{5}$/', $devisNumbers[0]);
        $this->assertMatchesRegularExpression('/^FAC-'.now()->format('Y').'-\\d{5}$/', $factureNumbers[0]);
    }
}
