<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Paiement */
class PaiementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'facture_id' => $this->facture_id,
            'montant' => $this->montant,
            'date' => $this->date?->toDateString(),
            'mode' => $this->mode,
            'facture' => $this->whenLoaded(
                'facture',
                fn () => $this->facture ? [
                    'id' => $this->facture->id,
                    'numero' => $this->facture->numero,
                    'montant' => $this->facture->montant,
                    'statut' => $this->facture->statut,
                    'client_id' => $this->facture->client_id,
                ] : null
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
