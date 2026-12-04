<?php

namespace App\Http\Requests\Paiement;

use App\Support\Statuts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaiementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'gestionnaire';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'facture_id' => ['required', 'integer', 'min:1'],
            'montant' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'mode' => ['required', Rule::in(Statuts::MODES_PAIEMENT)],
        ];
    }
}
