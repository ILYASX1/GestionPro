<?php

namespace App\Http\Resources;

use App\Models\Facture;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Facture */
class FactureResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $paye = $this->montantPaye();
        $restant = Money::sub(Money::of($this->montant), $paye);

        return [
            'id' => $this->id,
            'numero' => $this->numero,
            'date_emission' => $this->date_emission?->toDateString(),
            'date_echeance' => $this->date_echeance?->toDateString(),
            'montant' => $this->montant,
            'montant_paye' => $paye,
            'montant_restant' => Money::gt($restant, '0.00') ? $restant : '0.00',
            'statut' => $this->statut,
            'client_id' => $this->client_id,
            'devis_id' => $this->devis_id,
            'client' => new ClientResource($this->whenLoaded('client')),
            'client_snapshot' => [
                'nom' => $this->client_nom,
                'prenom' => $this->client_prenom,
                'entreprise' => $this->client_entreprise,
                'email' => $this->client_email,
                'telephone' => $this->client_telephone,
                'adresse' => $this->client_adresse,
            ],
            'details' => FactureDetailResource::collection($this->whenLoaded('details')),
            'paiements' => PaiementResource::collection($this->whenLoaded('paiements')),
            'relances' => RelanceResource::collection($this->whenLoaded('relances')),
            'devis' => $this->whenLoaded(
                'devis',
                fn () => $this->devis ? [
                    'id' => $this->devis->id,
                    'numero' => $this->devis->numero,
                    'statut' => $this->devis->statut,
                ] : null
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function montantPaye(): string
    {
        /** @var Facture $facture */
        $facture = $this->resource;

        if ($facture->paiements_sum_montant !== null) {
            return Money::of($facture->paiements_sum_montant);
        }

        if ($facture->relationLoaded('paiements')) {
            return Money::sum($facture->paiements->pluck('montant'));
        }

        return '0.00';
    }
}
