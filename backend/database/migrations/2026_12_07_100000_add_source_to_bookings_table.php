<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Origine d'une réservation : « online » (réservée par le client sur le site) ou « walk_in » (saisie à la
 * réception par l'établissement pour un client déjà sur place, réglée par lien de paiement ou en espèces).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('bookings', 'source')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->string('source', 20)->default('online')->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bookings', 'source')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropColumn('source');
            });
        }
    }
};
