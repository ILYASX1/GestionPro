<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\AdminRegistrationLock;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class AdminRegistrationConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> */
    private array $entetes = ['X-Admin-Setup-Key' => 'setup-secret'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['gestionpro.admin_setup_key' => 'setup-secret']);
    }

    /**
     * @return array{name: string, email: string, password: string}
     */
    private function payload(string $email, string $nom = 'Admin'): array
    {
        return [
            'name' => $nom,
            'email' => $email,
            'password' => 'password123',
        ];
    }

    public function test_first_administrator_registration_succeeds(): void
    {
        $this->postJson('/api/register-admin', $this->payload('admin@example.com'), $this->entetes)
            ->assertStatus(201)
            ->assertJsonPath('message', 'Administrator created successfully.')
            ->assertJsonPath('user.role', 'administrateur')
            ->assertJsonPath('user.email', 'admin@example.com')
            ->assertJsonStructure(['message', 'user' => ['id', 'name', 'email', 'role'], 'token']);

        $this->assertSame(1, User::where('role', 'administrateur')->count());
    }

    public function test_a_second_registration_after_the_first_is_rejected(): void
    {
        $this->postJson('/api/register-admin', $this->payload('admin@example.com'), $this->entetes)
            ->assertStatus(201);

        $this->postJson('/api/register-admin', $this->payload('second@example.com'), $this->entetes)
            ->assertStatus(403)
            ->assertJsonPath('message', 'Administrator already exists.');

        $this->assertDatabaseMissing('users', ['email' => 'second@example.com']);
    }

    public function test_the_existing_administrator_is_never_duplicated(): void
    {
        $this->postJson('/api/register-admin', $this->payload('admin@example.com'), $this->entetes)
            ->assertStatus(201);

        foreach (['deux@example.com', 'trois@example.com', 'quatre@example.com'] as $email) {
            $this->postJson('/api/register-admin', $this->payload($email), $this->entetes)
                ->assertStatus(403);
        }

        $this->assertSame(1, User::where('role', 'administrateur')->count());
        $this->assertDatabaseCount('users', 1);
    }

    public function test_an_incorrect_setup_key_is_rejected(): void
    {
        $this->postJson('/api/register-admin', $this->payload('admin@example.com'), ['X-Admin-Setup-Key' => 'mauvais'])
            ->assertStatus(403)
            ->assertJsonPath('message', 'Unauthorized administrator setup.');

        // En-tête absent.
        $this->postJson('/api/register-admin', $this->payload('admin@example.com'))
            ->assertStatus(403);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_no_administrator_is_created_when_the_named_lock_cannot_be_acquired(): void
    {
        $this->mock(AdminRegistrationLock::class, function ($mock) {
            $mock->shouldReceive('acquire')->once()->andReturn(false);
            $mock->shouldReceive('release')->never();
        });

        $this->postJson('/api/register-admin', $this->payload('admin@example.com'), $this->entetes)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Administrator initialization is already in progress. Please retry.');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_the_named_lock_is_released_after_a_successful_registration(): void
    {
        $this->mock(AdminRegistrationLock::class, function ($mock) {
            $mock->shouldReceive('acquire')->once()->andReturn(true);
            $mock->shouldReceive('release')->once()->with(Mockery::on(
                fn ($connection) => $connection instanceof Connection
                    && $connection === DB::connection()
            ));
        });

        $this->postJson('/api/register-admin', $this->payload('admin@example.com'), $this->entetes)
            ->assertStatus(201);

        // Les attentes "once()" sont vérifiées par Mockery au tearDown.
        $this->assertSame(1, User::where('role', 'administrateur')->count());
    }

    public function test_the_named_lock_is_released_when_creation_throws(): void
    {
        $this->mock(AdminRegistrationLock::class, function ($mock) {
            $mock->shouldReceive('acquire')->once()->andReturn(true);
            $mock->shouldReceive('release')->once();
        });

        DB::listen(function ($query) {
            if (str_contains(strtolower($query->sql), 'insert into')) {
                throw new RuntimeException('Échec simulé pendant la création.');
            }
        });

        $this->postJson('/api/register-admin', $this->payload('admin@example.com'), $this->entetes)
            ->assertStatus(500);

        // La transaction a été annulée et le verrou libéré.
        $this->assertDatabaseCount('users', 0);
    }

    public function test_two_registration_attempts_create_only_one_administrator(): void
    {
        // Sur SQLite (base de test en mémoire), les écritures sont sérialisées
        // par le moteur : deux requêtes successives ne simulent pas un vrai
        // parallélisme MySQL. Ce test vérifie l'invariant (un seul compte).
        $premier = $this->postJson('/api/register-admin', $this->payload('admin-a@example.com', 'A'), $this->entetes);
        $second = $this->postJson('/api/register-admin', $this->payload('admin-b@example.com', 'B'), $this->entetes);

        $this->assertSame(201, $premier->getStatusCode());
        $this->assertSame(403, $second->getStatusCode());
        $this->assertSame(1, User::where('role', 'administrateur')->count());
        $this->assertSame(
            1,
            User::whereIn('email', ['admin-a@example.com', 'admin-b@example.com'])->count()
        );
    }

    public function test_the_mysql_lock_uses_get_lock_with_the_application_constant(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getDriverName')->andReturn('mysql');
        $connection->shouldReceive('selectOne')
            ->once()
            ->with('SELECT GET_LOCK(?, ?) AS verrou', [
                AdminRegistrationLock::NOM,
                AdminRegistrationLock::TIMEOUT_SECONDES,
            ])
            ->andReturn((object) ['verrou' => 1]);

        $this->assertTrue((new AdminRegistrationLock)->acquire($connection));
    }

    public function test_a_timed_out_or_failed_get_lock_is_reported_as_not_acquired(): void
    {
        foreach ([0, null] as $resultat) {
            $connection = Mockery::mock(Connection::class);
            $connection->shouldReceive('getDriverName')->andReturn('mysql');
            $connection->shouldReceive('selectOne')->once()->andReturn((object) ['verrou' => $resultat]);

            $this->assertFalse((new AdminRegistrationLock)->acquire($connection));
        }
    }

    public function test_release_calls_release_lock_on_mysql(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getDriverName')->andReturn('mysql');
        $connection->shouldReceive('selectOne')
            ->once()
            ->with('SELECT RELEASE_LOCK(?) AS libere', [AdminRegistrationLock::NOM])
            ->andReturn((object) ['libere' => 1]);

        (new AdminRegistrationLock)->release($connection);
    }

    public function test_release_never_masks_a_lost_connection(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getDriverName')->andReturn('mysql');
        $connection->shouldReceive('selectOne')->once()->andThrow(new RuntimeException('Connexion perdue.'));

        (new AdminRegistrationLock)->release($connection);

        $this->addToAssertionCount(1);
    }
}
