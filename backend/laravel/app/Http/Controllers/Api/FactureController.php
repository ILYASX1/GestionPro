<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesListing;
use App\Http\Controllers\Controller;
use App\Http\Requests\Facture\StoreFactureRequest;
use App\Http\Requests\Facture\UpdateFactureRequest;
use App\Http\Requests\Facture\UpdateFactureStatutRequest;
use App\Http\Resources\FactureResource;
use App\Models\Facture;
use App\Services\FactureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FactureController extends Controller
{
    use HandlesListing;

    public function __construct(private readonly FactureService $factureService) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $like = $this->like($request);

        $factures = Facture::query()
            ->when(
                $request->user()->role === 'gestionnaire',
                fn ($query) => $query->where('user_id', $request->user()->id)
            )
            ->when($like, fn ($query) => $query->where(function ($query) use ($like) {
                $query->where('numero', 'like', $like)
                    ->orWhere('client_nom', 'like', $like)
                    ->orWhere('client_prenom', 'like', $like)
                    ->orWhere('client_entreprise', 'like', $like);
            }))
            ->when($request->filled('statut'), fn ($query) => $query->where('statut', $request->query('statut')))
            ->when($request->filled('client_id'), fn ($query) => $query->where('client_id', (int) $request->query('client_id')))
            ->when($request->filled('date_from'), fn ($query) => $query->whereDate('date_emission', '>=', $request->query('date_from')))
            ->when($request->filled('date_to'), fn ($query) => $query->whereDate('date_emission', '<=', $request->query('date_to')))
            ->with(['client', 'details', 'devis'])
            ->withSum('paiements', 'montant')
            ->orderByDesc('date_emission')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return FactureResource::collection($factures);
    }

    public function store(StoreFactureRequest $request): JsonResponse
    {
        $facture = $this->factureService->create($request->user(), $request->validated());

        return (new FactureResource($facture))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Facture $facture): FactureResource
    {
        if ($request->user()->role === 'gestionnaire') {
            $this->ensureOwner($request, $facture);
        }

        $facture->load(['client', 'details', 'paiements', 'relances.facture.client', 'devis'])
            ->loadSum('paiements', 'montant');

        return new FactureResource($facture);
    }

    public function update(UpdateFactureRequest $request, Facture $facture): FactureResource
    {
        $facture = $this->factureService->update($facture, $request->user(), $request->validated());

        return new FactureResource($facture);
    }

    public function updateStatut(UpdateFactureStatutRequest $request, Facture $facture): FactureResource
    {
        $facture = $this->factureService->changerStatut($facture, $request->validated('statut'));

        return new FactureResource($facture);
    }

    private function ensureOwner(Request $request, Facture $facture): void
    {
        abort_unless(
            (int) $facture->user_id === (int) $request->user()->id,
            403,
            "Vous n'avez pas accès à cette facture."
        );
    }
}
