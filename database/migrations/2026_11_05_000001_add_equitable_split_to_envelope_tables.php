<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('envelope_plans', function (Blueprint $table) {
            // auto = les groupes sont formés automatiquement ; manual = DREN choisies à la main pour chaque groupe.
            $table->string('group_mode', 10)->default('auto');
            // Où peut s'arrêter un groupe : DREN | CISCO | CENTRE | PE.
            $table->string('group_level', 10)->default('DREN');
            // Comment diviser entre les agents d'un groupe : PE | CENTRE | CISCO | DREN.
            $table->string('agent_level', 10)->default('PE');
        });

        Schema::table('envelope_tasks', function (Blueprint $table) {
            // Une tâche couvre une tranche de PE (comptage) ou de grandes enveloppes (GE) d'un centre.
            $table->unsignedInteger('pe_from')->nullable();
            $table->unsignedInteger('pe_to')->nullable();
            $table->unsignedInteger('ge_from')->nullable();
            $table->unsignedInteger('ge_to')->nullable();
            // Détail ligne à ligne pour la fiche : PE n° / salle / candidats, ou GE n° / PE incluses.
            $table->longText('detail')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('envelope_tasks', function (Blueprint $table) {
            $table->dropColumn(['pe_from', 'pe_to', 'ge_from', 'ge_to', 'detail']);
        });
        Schema::table('envelope_plans', function (Blueprint $table) {
            $table->dropColumn(['group_mode', 'group_level', 'agent_level']);
        });
    }
};
