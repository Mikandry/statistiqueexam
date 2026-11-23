<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un plan par session (année + examen) : groupes, agents de comptage et de grandes enveloppes.
        Schema::create('envelope_plans', function (Blueprint $table) {
            $table->id();
            $table->string('annee', 9);
            $table->string('type_examen', 10);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->unique(['annee', 'type_examen'], 'envelope_plans_unique');
        });

        Schema::create('envelope_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('envelope_plans')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 80);
            $table->timestamps();

            $table->unique(['plan_id', 'position'], 'envelope_groups_unique');
        });

        // DREN confiées à chaque groupe.
        Schema::create('envelope_group_drens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('envelope_plans')->cascadeOnDelete();
            $table->foreignId('group_id')->constrained('envelope_groups')->cascadeOnDelete();
            $table->string('dren', 160);
            $table->timestamps();

            $table->unique(['plan_id', 'dren'], 'envelope_group_drens_unique');
        });

        // COMPTAGE = agents qui comptent les sujets et préparent les petites enveloppes (PE) ;
        // GE = agents qui rangent les PE dans les grandes enveloppes.
        Schema::create('envelope_agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('envelope_plans')->cascadeOnDelete();
            $table->foreignId('group_id')->constrained('envelope_groups')->cascadeOnDelete();
            $table->string('stage', 10);
            $table->string('name', 120);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['plan_id', 'group_id', 'stage']);
        });

        // Une tâche = un centre confié à un agent pour une étape. Les noms sont copiés (photo à la date de répartition)
        // pour que la fiche reste lisible même si les référentiels changent ensuite.
        Schema::create('envelope_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('envelope_plans')->cascadeOnDelete();
            $table->foreignId('group_id')->constrained('envelope_groups')->cascadeOnDelete();
            $table->string('stage', 10);
            $table->foreignId('agent_id')->nullable()->constrained('envelope_agents')->nullOnDelete();
            $table->unsignedBigInteger('centre_ecrit_id')->nullable();
            $table->string('province', 160)->nullable();
            $table->string('dren', 160);
            $table->string('cisco', 160);
            $table->string('centre_correction', 200)->nullable();
            $table->string('centre_ecrit', 200);
            $table->unsignedInteger('salles')->default(0);
            $table->unsignedInteger('candidats')->default(0);
            $table->unsignedInteger('pe')->default(0);          // petites enveloppes à traiter
            $table->unsignedInteger('ge')->default(0);          // grandes enveloppes à constituer
            $table->unsignedInteger('sujets_ps')->default(0);   // candidats du programme PS
            $table->unsignedInteger('sujets_pe')->default(0);   // candidats du programme PE
            $table->string('status', 10)->default('pending');   // pending | done
            $table->unsignedInteger('done_pe')->nullable();      // PE réellement comptées / rangées
            $table->unsignedInteger('done_ge')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->string('done_by', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['plan_id', 'stage', 'agent_id']);
            $table->index(['plan_id', 'stage', 'centre_ecrit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('envelope_tasks');
        Schema::dropIfExists('envelope_agents');
        Schema::dropIfExists('envelope_group_drens');
        Schema::dropIfExists('envelope_groups');
        Schema::dropIfExists('envelope_plans');
    }
};
