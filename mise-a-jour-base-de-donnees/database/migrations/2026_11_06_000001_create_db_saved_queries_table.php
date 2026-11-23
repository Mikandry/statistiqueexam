<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Requêtes construites dans « Base de données » et enregistrées par l'administrateur.
        Schema::create('db_saved_queries', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->longText('config');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('db_saved_queries');
    }
};
