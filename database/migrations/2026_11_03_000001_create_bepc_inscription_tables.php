<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Détail du BEPC par salle : programme PS / PE, option A / B, langue.
        // Les totaux par salle restent dans repartition_salles (ligne TOTAL_BEPC = somme de ces catégories),
        // ce qui laisse intacts le dispatching, les statistiques et tous les rapports existants.
        Schema::create('repartition_salle_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('centre_ecrit_id')->constrained('centre_ecrits')->cascadeOnDelete();
            $table->string('annee', 9);
            $table->unsignedSmallInteger('numero_salle');
            // Code stable d'une catégorie définie dans la configuration (ex. PS_A_ALL, PE_SANS).
            $table->string('categorie', 60);
            $table->unsignedInteger('effectif')->default(0);
            $table->string('saisi_par')->nullable();
            $table->timestamps();

            $table->unique(['centre_ecrit_id', 'annee', 'numero_salle', 'categorie'], 'rsc_unique');
            $table->index(['annee', 'categorie']);
        });

        if (Schema::hasTable('global_settings') && ! Schema::hasColumn('global_settings', 'bepc_inscription_config')) {
            Schema::table('global_settings', function (Blueprint $table) {
                // JSON : activation, anglais obligatoire pour le PE, liste des catégories de saisie.
                $table->longText('bepc_inscription_config')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('repartition_salle_categories');

        if (Schema::hasTable('global_settings') && Schema::hasColumn('global_settings', 'bepc_inscription_config')) {
            Schema::table('global_settings', function (Blueprint $table) {
                $table->dropColumn('bepc_inscription_config');
            });
        }
    }
};
