<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesListing;
use App\Http\Controllers\Controller;
use App\Http\Requests\Devis\ConvertDevisRequest;
use App\Http\Requests\Devis\StoreDevisRequest;
use App\Http\Requests\Devis\UpdateDevisRequest;
use App\Http\Requests\Devis\UpdateDevisStatutRequest;
use App\Http\Resources\DevisResource;
use App\Http\Resources\FactureResource;
use App\Models\Devis;
use App\Services\DevisService;
use App\Services\FactureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DevisController extends Controller
{
    use HandlesListing;

    public function __construct(
        private readonly DevisService $devisService,
        private readonly FactureService $factureService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $like = $this->like($request);

        $devis = Devis::query()
            ->when(
        $request->user()->role === 'gestionnaire',
        fn ($query) => $query->where('user_id', $request->user()->id)
    )
            ->when($like, fn ($query) => $query->where(function ($query) use ($like) {
                $query->where('numero', 'like', $like)
                    ->orWhereHas('client', fn ($client) => $client
                        ->where('nom', 'like', $like)
                        ->orWhere('prenom', 'like', $like)
                        ->orWhere('entreprise', 'like', $like));
            }))
            ->when($request->filled('statut'), fn ($query) => $query->where('statut', $request->query('statut')))
            ->when($request->filled('client_id'), fn ($query) => $query->where('client_id', (int) $request->query('client_id')))
            ->when($request->filled('date_from'), fn ($query) => $query->whereDate('date', '>=', $request->query('date_from')))
            ->when($request->filled('date_to'), fn ($query) => $query->whereDate('date', '<=', $request->query('date_to')))
            ->with(['client', 'details', 'facture.paiements'])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return DevisResource::collection($devis);
    }

    public function store(StoreDevisRequest $request): JsonResponse
    {
        $devis = $this->devisService->create($request->user(), $request->validated());

        return (new DevisResource($devis))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Devis $devis): DevisResource
    {
        if ($request->user()->role === 'gestionnaire') {
            $this->ensureOwner($request, $devis);
        }

        $devis->load(['client', 'details', 'facture.paiements']);

        return new DevisResource($devis);
    }

    public function update(UpdateDevisRequest $request, Devis $devis): DevisResource
    {
        $devis = $this->devisService->update($devis, $request->user(), $request->validated());

        return new DevisResource($devis);
    }

    public function destroy(Request $request, Devis $devis): JsonResponse
    {
        abort_unless($request->user()?->role === 'gestionnaire', 403);

        $this->ensureOwner($request, $devis);

        $this->devisService->delete($devis);

        return response()->json(null, 204);
    }

    public function updateStatut(UpdateDevisStatutRequest $request, Devis $devis): DevisResource
    {
        $devis = $this->devisService->changerStatut($devis, $request->validated('statut'));

        return new DevisResource($devis);
    }

    public function convert(ConvertDevisRequest $request, Devis $devis): JsonResponse
    {
        $facture = $this->factureService->convertir($devis, $request->user(), $request->validated());

        return (new FactureResource($facture))
            ->response()
            ->setStatusCode(201);
    }

    private function ensureOwner(Request $request, Devis $devis): void
    {
        abort_unless(
            (int) $devis->user_id === (int) $request->user()->id,
            403,
            "Vous n'avez pas accès à ce devis."
        );
    }
}

