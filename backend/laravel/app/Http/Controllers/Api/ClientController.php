<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesListing;
use App\Http\Controllers\Controller;
use App\Http\Requests\Client\StoreClientRequest;
use App\Http\Requests\Client\UpdateClientRequest;
use App\Http\Resources\ClientResource;
use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ClientController extends Controller
{
    use HandlesListing;

    public function index(Request $request): AnonymousResourceCollection
    {
        $like = $this->like($request);
        $sort = in_array($request->query('sort'), ['nom', 'prenom', 'entreprise', 'created_at'], true)
            ? $request->query('sort')
            : 'nom';

        $clients = Client::query()
            ->when(
                $request->user()->role !== 'administrateur',
                fn ($query) => $query->where('user_id', $request->user()->id)
            )
            ->when($request->query('trashed') === 'with', fn ($query) => $query->withTrashed())
            ->when($request->query('trashed') === 'only', fn ($query) => $query->onlyTrashed())
            ->when($like, fn ($query) => $query->where(function ($query) use ($like) {
                $query->where('nom', 'like', $like)
                    ->orWhere('prenom', 'like', $like)
                    ->orWhere('entreprise', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('telephone', 'like', $like);
            }))
            ->withCount(['devis', 'factures'])
            ->orderBy($sort, $this->direction($request))
            ->orderBy('id', $this->direction($request))
            ->paginate($this->perPage($request));

        return ClientResource::collection($clients);
    }

    public function store(StoreClientRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $client = Client::create([
            ...$validated,
            'prenom' => $validated['prenom'] ?? '',
            'user_id' => $request->user()->id,
        ]);

        return (new ClientResource($client))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Client $client): ClientResource
    {
        $this->ensureOwner($request, $client);

        $client->loadCount(['devis', 'factures']);

        return new ClientResource($client);
    }

    public function update(UpdateClientRequest $request, Client $client): ClientResource
    {
        $client->update($request->validated());

        return new ClientResource($client->loadCount(['devis', 'factures']));
    }

    public function destroy(Request $request, Client $client): JsonResponse
    {
        $this->ensureOwner($request, $client);

        $client->delete();

        return response()->json(null, 204);
    }

    public function restore(Request $request, int $client): ClientResource
    {
        $client = Client::withTrashed()
            ->where('user_id', $request->user()->id)
            ->findOrFail($client);

        if (! $client->trashed()) {
            abort(422, "Ce client n'est pas supprimé.");
        }

        $client->restore();

        return new ClientResource($client->loadCount(['devis', 'factures']));
    }

    private function ensureOwner(Request $request, Client $client): void
    {
        abort_unless(
            (int) $client->user_id === (int) $request->user()->id,
            403,
            "Vous n'avez pas accès à ce client."
        );
    }
}
