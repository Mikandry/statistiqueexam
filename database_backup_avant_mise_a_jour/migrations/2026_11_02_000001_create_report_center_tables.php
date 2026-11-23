<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Totaux nationaux de l'année précédente, saisis à la main d'après le rapport officiel.
        Schema::create('report_previous_totals', function (Blueprint $table) {
            $table->id();
            $table->string('annee', 9);
            $table->string('type_examen', 10);
            $table->unsignedInteger('total_candidats')->nullable();
            $table->unsignedInteger('total_salles')->nullable();
            $table->unsignedInteger('centres_correction')->nullable();
            $table->unsignedInteger('centres_ecrit')->nullable();
            $table->unsignedInteger('total_handicap')->nullable();
            $table->unsignedInteger('eps_inaptes')->nullable();
            $table->unsignedInteger('anglais')->nullable();
            $table->unsignedInteger('espagnol')->nullable();
            $table->unsignedInteger('allemand')->nullable();
            $table->unsignedInteger('option_b')->nullable();
            // {"Déficience visuelle": 12, "Déficience motrice": 5, ...}
            $table->json('handicap_types')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['annee', 'type_examen'], 'report_previous_totals_unique');
        });

        // Candidats par sexe (non saisis dans la répartition) : national ou par DREN.
        Schema::create('report_sex_stats', function (Blueprint $table) {
            $table->id();
            $table->string('annee', 9);
            $table->string('type_examen', 10);
            // Chaîne vide = total national.
            $table->string('dren', 160)->default('');
            $table->unsignedInteger('garcons')->default(0);
            $table->unsignedInteger('filles')->default(0);
            $table->timestamps();

            $table->unique(['annee', 'type_examen', 'dren'], 'report_sex_stats_unique');
        });

        // Modèles de rapport enregistrés (sections, graphiques, filtres, titres).
        Schema::create('report_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('config');
            $table->timestamps();
        });

        // L'import N-1 accepte désormais les langues du BEPC (facultatives).
        if (Schema::hasTable('repartition_stats_imports')) {
            Schema::table('repartition_stats_imports', function (Blueprint $table) {
                foreach (['anglais', 'espagnol', 'allemand', 'option_b'] as $column) {
                    if (! Schema::hasColumn('repartition_stats_imports', $column)) {
                        $table->unsignedInteger($column)->nullable();
                    }
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('report_templates');
        Schema::dropIfExists('report_sex_stats');
        Schema::dropIfExists('report_previous_totals');

        if (Schema::hasTable('repartition_stats_imports')) {
            Schema::table('repartition_stats_imports', function (Blueprint $table) {
                foreach (['anglais', 'espagnol', 'allemand', 'option_b'] as $column) {
                    if (Schema::hasColumn('repartition_stats_imports', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
