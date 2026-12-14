<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lieu et localisation d'une résidence proposée hors des biens des partenaires :
 * commune (ou ville), adresse ou repère, et lien de carte facultatif.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->foreignUuid('zone_id')->nullable()->after('vehicle_series')->constrained()->nullOnDelete();
            $table->string('address')->nullable()->after('zone_id');
            $table->string('map_url', 500)->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('zone_id');
            $table->dropColumn(['address', 'map_url']);
        });
    }
};
