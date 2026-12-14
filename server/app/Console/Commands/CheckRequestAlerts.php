<?php

namespace App\Console\Commands;

use App\Support\RequestAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('demandes:alertes')]
#[Description('Expire les propositions dépassées et envoie les alertes de retard (tâche 4.6)')]
class CheckRequestAlerts extends Command
{
    public function handle(RequestAlerts $alerts): int
    {
        $result = $alerts->run();
        $this->info("{$result['expired']} proposition(s) expirée(s), {$result['alerts']} alerte(s) envoyée(s).");

        return self::SUCCESS;
    }
}
