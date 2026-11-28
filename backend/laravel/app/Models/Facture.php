<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Facture extends Model
{
    protected $fillable = [
        'user_id',
        'client_id',
        'devis_id',
        'numero',
        'date_emission',
        'date_echeance',
        'montant',
        'statut',
        'client_nom',
        'client_prenom',
        'client_entreprise',
        'client_email',
        'client_telephone',
        'client_adresse',
    ];

    protected function casts(): array
    {
        return [
            'date_emission' => 'date',
            'date_echeance' => 'date',
            'montant' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function devis(): BelongsTo
    {
        return $this->belongsTo(Devis::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(FactureDetail::class);
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    public function relances(): HasMany
    {
        return $this->hasMany(Relance::class);
    }
}
