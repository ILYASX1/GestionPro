<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Produit extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'reference',
        'nom',
        'description',
        'marque',
        'processeur',
        'ram',
        'stockage',
        'carte_graphique',
        'taille_ecran',
        'prix_unitaire',
    ];

    protected function casts(): array
    {
        return [
            'prix_unitaire' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function devisDetails(): HasMany
    {
        return $this->hasMany(DevisDetail::class);
    }

    public function factureDetails(): HasMany
    {
        return $this->hasMany(FactureDetail::class);
    }
}

