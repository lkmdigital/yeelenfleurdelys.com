<?php

namespace App\Console\Commands;

use App\Models\Accommodation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Installation et mise à jour sur un hébergement sans SSH (lancée par une tâche Cron hPanel).
 *
 *   php artisan site:installer >> storage/logs/installation.log 2>&1
 *
 * À la première installation : tables, établissements et comptes (mots de passe affichés dans le
 * journal). Ensuite, la même commande sert aux mises à jour : elle n'applique que les nouvelles
 * migrations et ne réécrit jamais les établissements ni les comptes déjà créés.
 */
class InstallSite extends Command
{
    protected $signature = 'site:installer';

    protected $description = 'Installe ou met à jour le site (migrations, données de départ, lien des photos, caches)';

    public function handle(): int
    {
        $this->line('=== ' . now()->format('d/m/Y H:i') . ' — installation / mise à jour ===');

        if (blank(config('app.key'))) {
            $this->error('APP_KEY est vide dans le fichier .env : renseignez-la avant de relancer.');
            return self::FAILURE;
        }
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->error('Connexion à la base impossible : vérifiez DB_DATABASE, DB_USERNAME et DB_PASSWORD dans .env.');
            $this->line($e->getMessage());
            return self::FAILURE;
        }

        // Pas « optimize:clear » : il vide aussi le cache en base, absent avant la première migration.
        $this->call('config:clear');
        $this->call('route:clear');
        $this->call('view:clear');
        $this->call('migrate', ['--force' => true]);

        if (Accommodation::withoutGlobalScopes()->doesntExist()) {
            $this->info('Première installation : création des établissements et des comptes.');
            $this->call('db:seed', ['--force' => true]);
        } else {
            $this->info('Établissements déjà présents : données de départ non modifiées.');
        }

        if (!file_exists(public_path('storage'))) {
            $this->call('storage:link');
        }

        $this->call('config:cache');
        $this->call('route:cache');
        $this->call('view:cache');

        $this->info('Terminé. Le site est à jour.');
        return self::SUCCESS;
    }
}
