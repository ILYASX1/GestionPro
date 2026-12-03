<?php

namespace App\Http\Requests\Devis;

use App\Http\Requests\Concerns\DocumentLigneRules;
use App\Models\Devis;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDevisRequest extends FormRequest
{
    use DocumentLigneRules;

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
            'client_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'date' => ['sometimes', 'required', 'date'],
            ...$this->documentLigneRules('sometimes'),
        ];
    }
}

