<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('correction_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // effectif | point_largage | axe | suppression | autre
            $table->string('type', 30);
            $table->foreignId('centre_ecrit_id')->nullable()->constrained('centre_ecrits')->nullOnDelete();
            // Libellé figé au moment de la demande (reste lisible si le centre est supprimé ensuite).
            $table->string('centre_label')->nullable();
            $table->string('annee', 20)->nullable();
            // Pas de clé étrangère : la salle peut disparaître après une suppression de centre.
            $table->unsignedBigInteger('repartition_salle_id')->nullable();
            $table->string('old_value')->nullable();
            $table->string('new_value')->nullable();
            $table->text('reason')->nullable();
            // pending | approved | rejected
            $table->string('status', 20)->default('pending');
            $table->text('admin_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('correction_requests');
    }
};
