<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Codes à 6 chiffres envoyés par SMS ou par email, pour se connecter ou confirmer une inscription
     * (docs/SCHEMA-BDD.md § 1 « LoginCode »). Le code n'est jamais stocké en clair.
     */
    public function up(): void
    {
        Schema::create('login_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('channel', 10);
            $table->string('destination')->index();
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('registration')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_codes');
    }
};
