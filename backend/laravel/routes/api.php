<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DevisController;
use App\Http\Controllers\Api\FactureController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaiementController;
use App\Http\Controllers\Api\ProduitController;
use App\Http\Controllers\Api\RelanceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Routes publiques
Route::post('/register-admin', [AuthController::class, 'registerAdmin'])->middleware('throttle:auth');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth');

// Routes protégées (Laravel Sanctum)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/user', fn (Request $request) => $request->user());
    Route::put('/user/profile', [AuthController::class, 'updateProfile']);

    // Réservé aux administrateurs
    Route::middleware('role:administrateur')->group(function () {
        Route::post('/register-manager', [AuthController::class, 'registerManager']);
        Route::delete('/managers/{manager}', [AuthController::class, 'destroyManager'])
    ->whereNumber('manager');
    Route::put('/managers/{manager}', [AuthController::class, 'updateManager'])
    ->whereNumber('manager');
        Route::get('/managers', [AuthController::class, 'indexManagers']);
    });

    // Tableau de bord
    Route::get('dashboard/stats', [DashboardController::class, 'stats']);

    // Clients
    Route::apiResource('clients', ClientController::class);
    Route::post('clients/{client}/restore', [ClientController::class, 'restore'])->whereNumber('client');

    // Produits
    Route::apiResource('produits', ProduitController::class);
    Route::post('produits/{produit}/restore', [ProduitController::class, 'restore'])->whereNumber('produit');

    // Devis
    Route::get('devis', [DevisController::class, 'index']);
    Route::post('devis', [DevisController::class, 'store']);
    Route::get('devis/{devis}', [DevisController::class, 'show'])->whereNumber('devis');
    Route::match(['put', 'patch'], 'devis/{devis}', [DevisController::class, 'update'])->whereNumber('devis');
    Route::delete('devis/{devis}', [DevisController::class, 'destroy'])->whereNumber('devis');
    Route::patch('devis/{devis}/status', [DevisController::class, 'updateStatut'])->whereNumber('devis');
    Route::post('devis/{devis}/convert', [DevisController::class, 'convert'])->whereNumber('devis');

    // Factures
    Route::get('factures', [FactureController::class, 'index']);
    Route::post('factures', [FactureController::class, 'store']);
    Route::get('factures/{facture}', [FactureController::class, 'show'])->whereNumber('facture');
    Route::match(['put', 'patch'], 'factures/{facture}', [FactureController::class, 'update'])->whereNumber('facture');
    Route::patch('factures/{facture}/status', [FactureController::class, 'updateStatut'])->whereNumber('facture');

    // Paiements
    Route::apiResource('paiements', PaiementController::class);

    // Relances
    Route::apiResource('relances', RelanceController::class);

    // Notifications (toujours limitées à l'utilisateur authentifié)
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::get('notifications/{notification}', [NotificationController::class, 'show'])->whereNumber('notification');
    Route::patch('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->whereNumber('notification');
    Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])->whereNumber('notification');
});
