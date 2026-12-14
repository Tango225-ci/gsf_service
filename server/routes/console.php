<?php

use Illuminate\Support\Facades\Schedule;

// Efface les codes de connexion de plus d'un jour (App\Models\LoginCode::prunable)
Schedule::command('model:prune')->daily();

// Tâche 4.6 : propositions expirées et alertes de retard (App\Support\RequestAlerts)
Schedule::command('demandes:alertes')->everyFifteenMinutes()->withoutOverlapping();
