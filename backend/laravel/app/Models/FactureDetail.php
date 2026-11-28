<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FactureDetail extends Model
{
    protected $fillable = [
        'facture_id',
        'produit_id',
        'nom',
        'reference',
        'marque',
        'processeur',
        'ram',
        'stockage',
        'carte_graphique',
        'taille_ecran',
        'prix_catalogue',
        'prix_unitaire',
        'quantite',
    ];

    protected function casts(): array
    {
        return [
            'prix_catalogue' => 'decimal:2',
            'prix_unitaire' => 'decimal:2',
            'quantite' => 'integer',
        ];
    }

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class);
    }
}
