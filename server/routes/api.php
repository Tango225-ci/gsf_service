<?php

use App\Http\Controllers\Api\BeneficiaryController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ClientAssetController;
use App\Http\Controllers\Api\FileController;
use App\Http\Controllers\Api\LoginController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\RegistrationController;
use App\Http\Controllers\Api\ServiceRequestController;
use App\Http\Controllers\Api\TeamAgentController;
use App\Http\Controllers\Api\TeamPartnerController;
use App\Http\Controllers\Api\TeamPhotoController;
use App\Http\Controllers\Api\TeamProposalController;
use App\Http\Controllers\Api\TeamRequestController;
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

    Route::get('catalogue', [CatalogController::class, 'index'])->name('api.catalog');
    Route::get('services/{slug}', [CatalogController::class, 'show'])->name('api.services.show');

    Route::get('demandes', [ServiceRequestController::class, 'index'])->name('api.requests.index');
    Route::post('demandes', [ServiceRequestController::class, 'store'])->middleware('throttle:20,60')->name('api.requests.store');
    Route::get('demandes/{demande}', [ServiceRequestController::class, 'show'])->whereUuid('demande')->name('api.requests.show');
    Route::post('demandes/{demande}/acceptation', [ServiceRequestController::class, 'accept'])->whereUuid('demande')->middleware('throttle:30,60')->name('api.requests.accept');

    // Équipe GSF : le coordinateur voit et affecte toutes les demandes, l'agent voit les siennes
    Route::prefix('equipe')->name('api.team.')->group(function (): void {
        Route::get('demandes', [TeamRequestController::class, 'index'])->name('requests.index');
        Route::get('demandes/{demande}', [TeamRequestController::class, 'show'])->whereUuid('demande')->name('requests.show');
        Route::post('demandes/{demande}/affectation', [TeamRequestController::class, 'assign'])->whereUuid('demande')->name('requests.assign');
        Route::get('agents', [TeamAgentController::class, 'index'])->name('agents.index');
        Route::get('partenaires', [TeamPartnerController::class, 'index'])->name('partners.index');
        Route::post('photos', [TeamPhotoController::class, 'store'])->middleware('throttle:120,60')->name('photos.store');
        Route::post('demandes/{demande}/propositions', [TeamProposalController::class, 'store'])->whereUuid('demande')->middleware('throttle:60,60')->name('proposals.store');
        Route::delete('propositions/{proposition}', [TeamProposalController::class, 'destroy'])->whereUuid('proposition')->name('proposals.destroy');
    });

    Route::apiResource('moi/biens', ClientAssetController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['biens' => 'bien'])
        ->names('api.assets');

    // Messagerie : un fil par demande, entre le client et l'équipe
    Route::get('conversations', [MessageController::class, 'index'])->name('api.conversations.index');
    Route::get('conversations/{demande}', [MessageController::class, 'show'])->name('api.conversations.show');
    Route::post('conversations/{demande}', [MessageController::class, 'store'])->middleware('throttle:120,60')->name('api.conversations.store');

    // Notifications dans l'app
    Route::get('notifications', [NotificationController::class, 'index'])->name('api.notifications.index');
    Route::get('notifications/non-lues', [NotificationController::class, 'unreadCount'])->name('api.notifications.unread');
    Route::post('notifications/lues', [NotificationController::class, 'markAllAsRead'])->name('api.notifications.read-all');
    Route::post('notifications/{notification}/lue', [NotificationController::class, 'markAsRead'])->whereUuid('notification')->name('api.notifications.read');

    // Fichiers (photos…), servis seulement aux personnes concernées
    Route::get('fichiers/{attachment}', [FileController::class, 'show'])->whereUuid('attachment')->name('api.files.show');

    Route::get('moi', [ProfileController::class, 'show'])->name('api.me');
    Route::patch('moi', [ProfileController::class, 'update'])->name('api.me.update');
    Route::delete('moi', [ProfileController::class, 'destroy'])->name('api.me.destroy');

    Route::apiResource('moi/proches', BeneficiaryController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['proches' => 'proche'])
        ->names('api.beneficiaries');
});
