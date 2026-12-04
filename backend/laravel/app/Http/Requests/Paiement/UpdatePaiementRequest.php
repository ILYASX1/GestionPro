<?php

namespace App\Http\Requests\Paiement;

use App\Models\Paiement;
use App\Support\Statuts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePaiementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $paiement = $this->route('paiement');

        return $this->user()?->role === 'gestionnaire'
            && $paiement instanceof Paiement
            && $paiement->facture !== null
            && (int) $paiement->facture->user_id === (int) $this->user()->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'montant' => ['sometimes', 'required', 'numeric', 'min:0.01', 'max:9999999999'],
            'date' => ['sometimes', 'required', 'date', 'before_or_equal:today'],
            'mode' => ['sometimes', 'required', Rule::in(Statuts::MODES_PAIEMENT)],
        ];
    }
}
