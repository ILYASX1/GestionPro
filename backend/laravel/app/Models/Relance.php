<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Relance extends Model
{
    protected $fillable = [
        'facture_id',
        'date_relance',
        'statut',
    ];

    protected function casts(): array
    {
        return [
            'date_relance' => 'date',
        ];
    }

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }
}
