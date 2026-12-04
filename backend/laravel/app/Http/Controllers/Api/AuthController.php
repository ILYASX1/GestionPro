<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminRegistrationLock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;


class AuthController extends Controller
{
    public function __construct(private readonly AdminRegistrationLock $adminLock) {}

    // Administrator account initialization
    public function registerAdmin(Request $request)
    {
        $setupKey = config('gestionpro.admin_setup_key');

if (
    empty($setupKey) ||
    !hash_equals($setupKey, (string) $request->header('X-Admin-Setup-Key'))
) {
    return response()->json([
        'message' => 'Unauthorized administrator setup.'
    ], 403);
}
        if (User::where('role', 'administrateur')->exists()) {
            return response()->json([
                'message' => 'Administrator already exists.'
            ], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
        ]);

        // Verrou nommé MySQL : `SELECT ... FOR UPDATE` ne protège pas d'une
        // création concurrente puisque, sans administrateur existant, il ne
        // verrouille aucune ligne. GET_LOCK() est porté par la session MySQL,
        // donc partagé par tous les processus : les deux requêtes sont
        // strictement sérialisées.
        $connection = DB::connection();

        if (! $this->adminLock->acquire($connection)) {
            return response()->json([
                'message' => 'Administrator initialization is already in progress. Please retry.'
            ], 409);
        }

        try {
            // Contrôle refait sous verrou et création dans une transaction
            // exécutée sur la même connexion que le verrou.
            $user = $connection->transaction(function () use ($validated) {
                if (User::query()->where('role', 'administrateur')->exists()) {
                    return null;
                }

                return User::create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                    'role' => 'administrateur',
                ]);
            });
        } finally {
            // Libération systématique : succès, refus, validation ou erreur SQL.
            $this->adminLock->release($connection);
        }

        if (! $user) {
            return response()->json([
                'message' => 'Administrator already exists.'
            ], 403);
        }

        return response()->json([
            'message' => 'Administrator created successfully.',
            'user' => $user,
            'token' => $user->createToken('auth_token')->plainTextToken,
        ], 201);
    }

// Create a Gestionnaire account
    public function registerManager(Request $request)
    {
        if (! $request->user() || $request->user()->role !== 'administrateur') {
            return response()->json([
                'message' => 'Forbidden. Only administrators can create managers.'
            ], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'gestionnaire',
        ]);

        return response()->json([
            'message' => 'Gestionnaire created successfully.',
            'user' => $user,
        ], 201);
    }

        // Get all Gestionnaires
    public function indexManagers()
    {

    
        $managers = User::where('role', 'gestionnaire')
            ->select('id', 'name', 'email', 'role')
            ->orderBy('id', 'desc')
            ->get();

        return response()->json([
            'managers' => $managers,
        ]);
    }

    // Delete a Gestionnaire account
    public function destroyManager(Request $request, User $manager)
    {
        if ($manager->role !== 'gestionnaire') {
            return response()->json([
                'message' => 'Gestionnaire introuvable.',
            ], 404);
        }

        $destinationId = $request->input('destination_id');

        try {
            DB::transaction(function () use ($manager, $destinationId) {
                $clients = $manager->clients();

                if ($clients->exists()) {
                    $destination = User::where('id', $destinationId)
                        ->where('role', 'gestionnaire')
                        ->first();

                    if (!$destination || $destination->id === $manager->id) {
                        throw new \InvalidArgumentException(
                            'Veuillez choisir un autre gestionnaire valide.'
                        );
                    }

                    $clients->update([
                        'user_id' => $destination->id,
                    ]);
                }

                $manager->delete();
            });

            return response()->json([
                'message' => 'Gestionnaire supprimé avec succès.',
            ]);
        } catch (\InvalidArgumentException $error) {
            return response()->json([
                'message' => $error->getMessage(),
            ], 422);
        }
}
    // Update a Gestionnaire account
    public function updateManager(Request $request, User $manager)
    {
        if ($manager->role !== 'gestionnaire') {
            return response()->json([
                'message' => 'Gestionnaire introuvable.',
            ], 404);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $manager->id,
            'password' => 'nullable|string|min:8',
        ]);

        $manager->name = $validated['name'];
        $manager->email = $validated['email'];

        if (!empty($validated['password'])) {
            $manager->password = Hash::make($validated['password']);
        }

        $manager->save();

        return response()->json([
            'message' => 'Gestionnaire modifié avec succès.',
            'user' => $manager,
        ]);
    }


// Update authenticated user's personal account
public function updateProfile(Request $request)
{
    $user = $request->user();

    $validated = $request->validate([
        'name' => 'required|string|max:255',
        'email' => 'required|email|max:255|unique:users,email,' . $user->id,
        'current_password' => 'required_with:password|string',
        'password' => 'nullable|string|min:8',
    ]);

    // Verify current password when changing password
    if (!empty($validated['password'])) {
        if (
            empty($validated['current_password']) ||
            !Hash::check($validated['current_password'], $user->password)
        ) {
            return response()->json([
                'message' => 'Le mot de passe actuel est incorrect.',
            ], 422);
        }

        $user->password = Hash::make($validated['password']);
    }

    $user->name = $validated['name'];
    $user->email = $validated['email'];
    $user->save();

    return response()->json([
        'message' => 'Votre compte a été mis à jour avec succès.',
        'user' => $user->only(['id', 'name', 'email', 'role']),
    ]);
}


    // Login
    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid credentials.'],
            ]);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Login successful.',
            'user' => $user,
            'token' => $token,
        ]);
    }

    // Logout
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logout successful.'
        ]);
    }
}