<?php

namespace Tests\Feature;

use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGestionProData;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use BuildsGestionProData;
    use RefreshDatabase;

    private function makeNotification($user, array $attributes = []): Notification
    {
        return Notification::create([
            'user_id' => $user->id,
            'titre' => 'Facture en retard',
            'message' => 'La facture FAC-2026-00001 est en retard.',
            'lue' => false,
            ...$attributes,
        ]);
    }

    public function test_only_the_authenticated_users_notifications_are_listed(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $this->makeNotification($user);
        $this->makeNotification($user, ['lue' => true, 'titre' => 'Ancienne']);
        $this->makeNotification($other);

        Sanctum::actingAs($user);

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('non_lues', 1);

        $this->getJson('/api/notifications?lue=0')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/notifications?non_lues=1')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_a_single_notification_can_be_shown(): void
    {
        $user = $this->makeUser();
        $notification = $this->makeNotification($user);

        Sanctum::actingAs($user);

        $this->getJson("/api/notifications/{$notification->id}")
            ->assertOk()
            ->assertJsonPath('data.titre', 'Facture en retard');
    }

    public function test_a_notification_can_be_marked_as_read(): void
    {
        $user = $this->makeUser();
        $notification = $this->makeNotification($user);

        Sanctum::actingAs($user);

        $this->patchJson("/api/notifications/{$notification->id}/read")
            ->assertOk()
            ->assertJsonPath('data.lue', true);

        $this->assertDatabaseHas('notifications', ['id' => $notification->id, 'lue' => true]);
    }

    public function test_all_notifications_can_be_marked_as_read(): void
    {
        $user = $this->makeUser();
        $this->makeNotification($user);
        $this->makeNotification($user);

        Sanctum::actingAs($user);

        $this->postJson('/api/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('non_lues', 0);

        $this->assertSame(0, Notification::where('user_id', $user->id)->where('lue', false)->count());
    }

    public function test_a_notification_can_be_deleted_by_its_owner(): void
    {
        $user = $this->makeUser();
        $notification = $this->makeNotification($user);

        Sanctum::actingAs($user);

        $this->deleteJson("/api/notifications/{$notification->id}")->assertStatus(204);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_a_user_cannot_access_another_users_notifications(): void
    {
        $owner = $this->makeUser();
        $notification = $this->makeNotification($owner);

        Sanctum::actingAs($this->makeUser());

        $this->getJson("/api/notifications/{$notification->id}")->assertStatus(403);
        $this->patchJson("/api/notifications/{$notification->id}/read")->assertStatus(403);
        $this->deleteJson("/api/notifications/{$notification->id}")->assertStatus(403);

        $this->assertDatabaseHas('notifications', ['id' => $notification->id, 'lue' => false]);
    }
}
