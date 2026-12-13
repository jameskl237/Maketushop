<?php

namespace App\Console\Commands;

use App\Services\Fapshi\FapshiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Diagnostic de la configuration Fapshi, sans afficher de secret :
 *   php artisan fapshi:check
 */
class FapshiCheck extends Command
{
    protected $signature = 'fapshi:check';

    protected $description = 'Vérifie la configuration Fapshi (clés, environnement, webhook, base de données) et teste l\'authentification';

    public function handle(FapshiService $fapshi): int
    {
        $ok = true;

        $this->line('Environnement Fapshi : ' . ($fapshi->isSandbox() ? 'SANDBOX' : 'LIVE') . ' (' . $fapshi->baseUrl() . ')');
        $this->line('URL du webhook       : ' . route('fapshi.webhook') . '  (à déclarer sur le service Fapshi)');
        $this->line('URL de retour        : ' . url('/payments/callback'));

        $checks = [
            'FAPSHI_API_USER renseigné' => filled(config('services.fapshi.api_user')),
            'FAPSHI_API_KEY renseignée' => filled(config('services.fapshi.api_key')),
            'Colonne payments.provider_reference (migration)' => Schema::hasColumn('payments', 'provider_reference'),
        ];

        foreach ($checks as $label => $passed) {
            $this->line(($passed ? '  [OK]  ' : '  [KO]  ') . $label);
            $ok = $ok && $passed;
        }

        if (blank(config('services.fapshi.webhook_secret'))) {
            $this->warn('  [!]   FAPSHI_WEBHOOK_SECRET vide : recommandé (même valeur que sur le tableau de bord Fapshi).');
        }

        if (!str_starts_with(route('fapshi.webhook'), 'https://') && !$fapshi->isSandbox()) {
            $this->warn('  [!]   Le webhook n\'est pas en HTTPS (vérifiez APP_URL).');
        }

        if ($fapshi->isConfigured()) {
            try {
                $balance = $fapshi->balance();
                $this->info('  [OK]  Authentification Fapshi réussie (solde : ' . ($balance['balance'] ?? '?') . ' XAF)');
            } catch (\Throwable $e) {
                $this->error('  [KO]  Authentification Fapshi : ' . $e->getMessage());
                $ok = false;
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
