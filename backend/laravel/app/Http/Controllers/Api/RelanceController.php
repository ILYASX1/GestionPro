<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesListing;
use App\Http\Controllers\Controller;
use App\Http\Requests\Relance\StoreRelanceRequest;
use App\Http\Requests\Relance\UpdateRelanceRequest;
use App\Http\Resources\RelanceResource;
use App\Models\Facture;
use App\Models\Relance;
use App\Services\PaiementService;
use App\Support\Money;
use App\Support\Statuts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RelanceController extends Controller
{
    use HandlesListing;

    public function __construct(private readonly PaiementService $paiementService) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $relances = Relance::query()
            ->when(
                $request->user()->role === 'gestionnaire',
                fn ($query) => $query->whereHas(
                    'facture',
                    fn ($facture) => $facture->where('user_id', $request->user()->id)
                )
            )
            ->when($request->filled('facture_id'), fn ($query) => $query->where('facture_id', (int) $request->query('facture_id')))
            ->when($request->filled('statut'), fn ($query) => $query->where('statut', $request->query('statut')))
            ->with('facture.client')
            ->orderByDesc('date_relance')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return RelanceResource::collection($relances);
    }

    public function store(StoreRelanceRequest $request): JsonResponse
    {
        $facture = Facture::query()
            ->where('user_id', $request->user()->id)
            ->find((int) $request->validated('facture_id'));

        if (! $facture) {
            throw ValidationException::withMessages([
                'facture_id' => ['La facture sélectionnée est introuvable ou ne vous appartient pas.'],
            ]);
        }

        if ($facture->statut === Statuts::FACTURE_ANNULEE) {
            throw ValidationException::withMessages([
                'facture_id' => ['Une facture annulée ne peut pas faire l\'objet d\'une relance.'],
            ]);
        }

        $restant = $this->paiementService->montantRestant($facture);

        if (! Money::gt($restant, '0.00')) {
            throw ValidationException::withMessages([
                'facture_id' => ['Cette facture est entièrement réglée : aucune relance n\'est nécessaire.'],
            ]);
        }

        $relance = Relance::create([
            'facture_id' => $facture->id,
            'date_relance' => $request->validated('date_relance'),
            'statut' => $request->validated('statut') ?? Statuts::RELANCE_EN_ATTENTE,
        ]);

        return (new RelanceResource($relance->load('facture.client')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Relance $relance): RelanceResource
    {
        if ($request->user()->role === 'gestionnaire') {
            $this->ensureOwner($request, $relance);
        }

        $relance->load('facture.client');

        return new RelanceResource($relance);
    }

    public function update(UpdateRelanceRequest $request, Relance $relance): RelanceResource
    {
        $data = $request->validated();

        $relance = DB::transaction(function () use ($relance, $data) {
            $facture = Facture::query()->whereKey($relance->facture_id)->lockForUpdate()->firstOrFail();
            $relance = Relance::query()->whereKey($relance->id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('statut', $data)) {
                $this->ensureStatutModifiable($facture, $relance, $data['statut']);
            }

            $relance->update($data);

            return $relance;
        });

        return new RelanceResource($relance->load('facture.client'));
    }

    public function destroy(Request $request, Relance $relance): JsonResponse
    {
        abort_unless(
            $request->user()?->role === 'gestionnaire',
            403,
            "Seul un gestionnaire peut supprimer une relance."
        );

        $this->ensureOwner($request, $relance);

        $relance->delete();

        return response()->json(null, 204);
    }

    private function ensureOwner(Request $request, Relance $relance): void
    {
        abort_unless(
            $relance->facture !== null
                && (int) $relance->facture->user_id === (int) $request->user()->id,
            403,
            "Vous n'avez pas accès à cette relance."
        );
    }

    private function ensureStatutModifiable(Facture $facture, Relance $relance, string $statut): void
    {
        if ($facture->statut === Statuts::FACTURE_ANNULEE) {
            throw ValidationException::withMessages([
                'facture_id' => ['Une relance liée à une facture annulée ne peut pas être réactivée.'],
            ]);
        }

        if (! Money::gt($this->paiementService->montantRestant($facture), '0.00')) {
            throw ValidationException::withMessages([
                'facture_id' => ['Une relance liée à une facture entièrement réglée ne peut pas être réactivée.'],
            ]);
        }

        $transitions = Statuts::transitionsRelance()[$relance->statut] ?? [];

        if (! in_array($statut, $transitions, true)) {
            throw ValidationException::withMessages([
                'statut' => ["Transition de statut invalide : de \"{$relance->statut}\" vers \"$statut\"."],
            ]);
        }
    }
}
