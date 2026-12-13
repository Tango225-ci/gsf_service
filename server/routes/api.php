<?php

use App\Http\Controllers\Api\BeneficiaryController;
use App\Http\Controllers\Api\LoginController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\RegistrationController;
use App\Http\Middleware\EnsureAccountIsActive;
use Illuminate\Support\Facades\Route;

/*
| API de l'app mobile. Chemins et clés en français, comme dans l'app.
*/

// Connexion et inscription par code à 6 chiffres (SMS ou email)
Route::post('connexion/code', [LoginController::class, 'requestCode'])->middleware('throttle:login-codes')->name('api.login.code');
Route::post('connexion/verifier', [LoginController::class, 'verify'])->middleware('throttle:login-verify')->name('api.login.verify');
Route::post('inscription', [RegistrationController::class, 'store'])->middleware('throttle:login-codes')->name('api.register');
Route::post('inscription/confirmer', [RegistrationController::class, 'confirm'])->middleware('throttle:login-verify')->name('api.register.confirm');

Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function (): void {
    Route::post('deconnexion', [LoginController::class, 'logout'])->name('api.logout');

    Route::get('moi', [ProfileController::class, 'show'])->name('api.me');
    Route::patch('moi', [ProfileController::class, 'update'])->name('api.me.update');
    Route::delete('moi', [ProfileController::class, 'destroy'])->name('api.me.destroy');

    Route::apiResource('moi/proches', BeneficiaryController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['proches' => 'proche'])
        ->names('api.beneficiaries');
});
