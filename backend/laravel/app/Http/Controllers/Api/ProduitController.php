<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesListing;
use App\Http\Controllers\Controller;
use App\Http\Requests\Produit\StoreProduitRequest;
use App\Http\Requests\Produit\UpdateProduitRequest;
use App\Http\Resources\ProduitResource;
use App\Models\Produit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProduitController extends Controller
{
    use HandlesListing;

    public function index(Request $request): AnonymousResourceCollection
    {
        $like = $this->like($request);
        $sort = in_array($request->query('sort'), ['nom', 'reference', 'prix_unitaire', 'created_at'], true)
            ? $request->query('sort')
            : 'nom';

        $produits = Produit::query()
            ->when($request->query('trashed') === 'with', fn ($query) => $query->withTrashed())
            ->when($request->query('trashed') === 'only', fn ($query) => $query->onlyTrashed())
            ->when($like, fn ($query) => $query->where(function ($query) use ($like) {
                $query->where('nom', 'like', $like)
                    ->orWhere('reference', 'like', $like)
                    ->orWhere('marque', 'like', $like)
                    ->orWhere('description', 'like', $like);
            }))
            ->orderBy($sort, $this->direction($request))
            ->orderBy('id', $this->direction($request))
            ->paginate($this->perPage($request));

        return ProduitResource::collection($produits);
    }

    public function store(StoreProduitRequest $request): JsonResponse
    {
        $produit = Produit::create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
        ]);

        return (new ProduitResource($produit))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Produit $produit): ProduitResource
    {
        return new ProduitResource($produit);
    }

    public function update(UpdateProduitRequest $request, Produit $produit): ProduitResource
    {
        $produit->update($request->validated());

        return new ProduitResource($produit);
    }

    public function destroy(Request $request, Produit $produit): JsonResponse
    {
        abort_unless(
            $request->user()->role === 'administrateur',
            403,
            "Vous n'avez pas l'autorisation de supprimer ce produit."
        );

        $produit->delete();

        return response()->json(null, 204);
    }

    public function restore(Request $request, int $produit): ProduitResource
    {
        abort_unless(
            $request->user()->role === 'administrateur',
            403,
            "Vous n'avez pas l'autorisation de restaurer ce produit."
        );
        $produit = Produit::withTrashed()
            ->where('user_id', $request->user()->id)
            ->findOrFail($produit);

        if (! $produit->trashed()) {
            abort(422, "Ce produit n'est pas supprimé.");
        }

        $produit->restore();

        return new ProduitResource($produit);
    }

    private function ensureOwner(Request $request, Produit $produit): void
    {
        abort_unless(
            (int) $produit->user_id === (int) $request->user()->id,
            403,
            "Vous n'avez pas accès à ce produit."
        );
    }
}
