<?php

namespace App\Http\Requests\Devis;

use App\Models\Devis;
use App\Support\Statuts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDevisStatutRequest extends FormRequest
{
    public function authorize(): bool
    {
        $devis = $this->route('devis');

        return $this->user()?->role === 'gestionnaire'
            && $devis instanceof Devis
            && (int) $devis->user_id === (int) $this->user()->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'statut' => ['required', Rule::in(Statuts::devis())],
        ];
    }
}
