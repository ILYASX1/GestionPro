<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Produit */
class ProduitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'nom' => $this->nom,
            'description' => $this->description,
            'marque' => $this->marque,
            'processeur' => $this->processeur,
            'ram' => $this->ram,
            'stockage' => $this->stockage,
            'carte_graphique' => $this->carte_graphique,
            'taille_ecran' => $this->taille_ecran,
            'prix_unitaire' => $this->prix_unitaire,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
