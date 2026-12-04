<?php

namespace App\Http\Requests\Relance;

use App\Models\Relance;
use App\Support\Statuts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRelanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $relance = $this->route('relance');

        return $this->user()?->role === 'gestionnaire'
            && $relance instanceof Relance
            && $relance->facture !== null
            && (int) $relance->facture->user_id === (int) $this->user()->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date_relance' => ['sometimes', 'required', 'date'],
            'statut' => ['sometimes', 'required', Rule::in(Statuts::relances())],
        ];
    }
}
