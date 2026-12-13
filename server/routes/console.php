<?php

use Illuminate\Support\Facades\Schedule;

// Efface les codes de connexion de plus d'un jour (App\Models\LoginCode::prunable)
Schedule::command('model:prune')->daily();
