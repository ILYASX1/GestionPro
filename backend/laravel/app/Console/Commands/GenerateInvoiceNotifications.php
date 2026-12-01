<?php

namespace App\Console\Commands;

use App\Services\NotificationGenerationService;
use Illuminate\Console\Command;

class GenerateInvoiceNotifications extends Command
{
    protected $signature = 'gestionpro:generate-invoice-notifications';

    protected $description = 'Génère les notifications idempotentes d’échéance et de retard de facture';

    /**
     * Execute the console command.
     */
    public function handle(NotificationGenerationService $notifications): int
    {
        $created = $notifications->genererEcheances();

        $this->info($created.' notification(s) créée(s).');

        return self::SUCCESS;
    }
}
