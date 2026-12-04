<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesListing;
use App\Http\Controllers\Controller;
use App\Http\Requests\Paiement\StorePaiementRequest;
use App\Http\Requests\Paiement\UpdatePaiementRequest;
use App\Http\Resources\PaiementResource;
use App\Models\Paiement;
use App\Services\PaiementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaiementController extends Controller
{
    use HandlesListing;

    public function __construct(private readonly PaiementService $paiementService) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $like = $this->like($request);

        $paiements = Paiement::query()
            ->when(
                $request->user()->role === 'gestionnaire',
                fn ($query) => $query->whereHas(
                    'facture',
                    fn ($facture) => $facture->where('user_id', $request->user()->id)
                )
            )
            ->when($like, fn ($query) => $query->whereHas('facture', fn ($facture) => $facture
                ->where('numero', 'like', $like)
                ->orWhere('client_nom', 'like', $like)
                ->orWhere('client_prenom', 'like', $like)))
            ->when($request->filled('facture_id'), fn ($query) => $query->where('facture_id', (int) $request->query('facture_id')))
            ->when($request->filled('mode'), fn ($query) => $query->where('mode', $request->query('mode')))
            ->when($request->filled('date_from'), fn ($query) => $query->whereDate('date', '>=', $request->query('date_from')))
            ->when($request->filled('date_to'), fn ($query) => $query->whereDate('date', '<=', $request->query('date_to')))
            ->with('facture')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return PaiementResource::collection($paiements);
    }

    public function store(StorePaiementRequest $request): JsonResponse
    {
        $paiement = $this->paiementService->create($request->user(), $request->validated());

        return (new PaiementResource($paiement))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Paiement $paiement): PaiementResource
    {
        if ($request->user()->role === 'gestionnaire') {
            $this->ensureOwner($request, $paiement);
        }

        $paiement->load('facture');

        return new PaiementResource($paiement);
    }

    public function update(UpdatePaiementRequest $request, Paiement $paiement): PaiementResource
    {
        $paiement = $this->paiementService->update($paiement, $request->validated());

        return new PaiementResource($paiement->load('facture'));
    }

    public function destroy(Request $request, Paiement $paiement): JsonResponse
    {
        abort_unless(
            $request->user()?->role === 'gestionnaire',
            403,
            "Seul un gestionnaire peut supprimer un paiement."
        );

        $this->ensureOwner($request, $paiement);

        $this->paiementService->delete($paiement);

        return response()->json(null, 204);
    }   

    private function ensureOwner(Request $request, Paiement $paiement): void
    {
        abort_unless(
            $paiement->facture !== null
                && (int) $paiement->facture->user_id === (int) $request->user()->id,
            403,
            "Vous n'avez pas accès à ce paiement."
        );
    }
}
