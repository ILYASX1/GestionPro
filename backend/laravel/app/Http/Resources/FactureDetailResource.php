<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\FactureDetail */
class FactureDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'produit_id' => $this->produit_id,
            'nom' => $this->nom,
            'reference' => $this->reference,
            'marque' => $this->marque,
            'processeur' => $this->processeur,
            'ram' => $this->ram,
            'stockage' => $this->stockage,
            'carte_graphique' => $this->carte_graphique,
            'taille_ecran' => $this->taille_ecran,
            'prix_catalogue' => $this->prix_catalogue,
            'prix_unitaire' => $this->prix_unitaire,
            'quantite' => $this->quantite,
            'total_ligne' => Money::mul(Money::of($this->prix_unitaire), (int) $this->quantite),
        ];
    }
}
