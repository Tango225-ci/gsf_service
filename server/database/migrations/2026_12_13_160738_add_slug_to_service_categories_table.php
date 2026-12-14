<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Identifiant stable d'une catégorie (« sejour », « foncier »…), utilisé par l'app mobile.
     */
    public function up(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->string('slug')->nullable()->after('id');
        });

        $known = [
            'Séjour et mobilité' => 'sejour',
            'Démarches administratives' => 'demarches',
            'Foncier' => 'foncier',
            'Autre demande' => 'autre',
        ];
        foreach (DB::table('service_categories')->get(['id', 'name']) as $category) {
            DB::table('service_categories')->where('id', $category->id)
                ->update(['slug' => $known[$category->name] ?? Str::slug($category->name)]);
        }

        Schema::table('service_categories', function (Blueprint $table) {
            $table->unique('slug');
        });
    }

    public function down(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
