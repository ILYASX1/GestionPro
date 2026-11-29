<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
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

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'administrateur',
        ]);

        return response()->json([
            'message' => 'Administrator created successfully.',
            'user' => $user,
            'token' => $user->createToken('auth_token')->plainTextToken,
        ], 201);
    }

// Create a Gestionnaire account
public function registerManager(Request $request)
{
    if ($request->user()->role !== 'administrateur') {
    return response()->json([
        'message' => 'Forbidden. Only administrators can create managers.'
    ], 403);
}
    if ($request->user()->role !== 'administrateur') {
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