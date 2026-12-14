<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Véhicule proposé hors des véhicules des partenaires : marque (liste App\Support\VehicleBrands) et série.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->string('vehicle_brand')->nullable()->after('partner_vehicle_id');
            $table->string('vehicle_series')->nullable()->after('vehicle_brand');
        });
    }

    public function down(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->dropColumn(['vehicle_brand', 'vehicle_series']);
        });
    }
};
