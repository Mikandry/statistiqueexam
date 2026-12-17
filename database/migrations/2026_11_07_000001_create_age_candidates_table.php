<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Candidats les plus jeunes / les plus âgés signalés par chaque CISCO (ou DREN), par examen et par année.
        Schema::create('age_candidates', function (Blueprint $table) {
            $table->id();
            $table->string('annee', 9);
            $table->string('type_examen', 10);
            $table->foreignId('dren_id')->constrained('drens')->cascadeOnDelete();
            $table->foreignId('cisco_id')->nullable()->constrained('ciscos')->nullOnDelete();
            $table->string('nom', 120);
            $table->string('prenom', 160)->nullable();
            $table->date('date_naissance');
            $table->string('genre', 1); // M | F
            $table->string('remarque', 500)->nullable();

            // Suivi : la source (acte de naissance, liste…) a-t-elle été vérifiée ? le candidat a-t-il été appelé ?
            $table->boolean('source_verifiee')->default(false);
            $table->string('source_verifiee_par', 120)->nullable();
            $table->timestamp('source_verifiee_le')->nullable();
            $table->boolean('appele')->default(false);
            $table->string('appele_par', 120)->nullable();
            $table->timestamp('appele_le')->nullable();

            $table->string('saisi_par', 120)->nullable();
            $table->timestamps();

            $table->index(['annee', 'type_examen']);
            $table->index('cisco_id');
            $table->index('date_naissance');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('age_candidates');
    }
};
