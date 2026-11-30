<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesListing;
use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationController extends Controller
{
    use HandlesListing;

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Notification::query()
            ->where('user_id', $request->user()->id)
            ->when($request->query('lue') === '1' || $request->query('lue') === 'true', fn ($q) => $q->where('lue', true))
            ->when($request->query('lue') === '0' || $request->query('lue') === 'false', fn ($q) => $q->where('lue', false))
            ->when($request->boolean('non_lues'), fn ($q) => $q->where('lue', false))
            ->with('client')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $notifications = $query->paginate($this->perPage($request));

        $nonLues = Notification::query()
            ->where('user_id', $request->user()->id)
            ->where('lue', false)
            ->count();

        return NotificationResource::collection($notifications)
            ->additional(['non_lues' => $nonLues]);
    }

    public function show(Request $request, Notification $notification): NotificationResource
    {
        $this->ensureOwner($request, $notification);

        $notification->load('client');

        return new NotificationResource($notification);
    }

    public function markAsRead(Request $request, Notification $notification): NotificationResource
    {
        $this->ensureOwner($request, $notification);

        if (! $notification->lue) {
            $notification->update(['lue' => true]);
        }

        return new NotificationResource($notification->load('client'));
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $updated = Notification::query()
            ->where('user_id', $request->user()->id)
            ->where('lue', false)
            ->update(['lue' => true]);

        return response()->json([
            'message' => 'Toutes les notifications ont été marquées comme lues.',
            'marquees' => $updated,
            'non_lues' => 0,
        ]);
    }

    public function destroy(Request $request, Notification $notification): JsonResponse
    {
        $this->ensureOwner($request, $notification);

        $notification->delete();

        return response()->json(null, 204);
    }

    private function ensureOwner(Request $request, Notification $notification): void
    {
        abort_unless(
            (int) $notification->user_id === (int) $request->user()->id,
            403,
            "Vous n'avez pas accès à cette notification."
        );
    }
}
