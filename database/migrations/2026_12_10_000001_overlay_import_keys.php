<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stable identity for GA sectors and site markers that came from the sitemap package
 * ("<file>#<name in that file>"), so sitemap:import still recognises a row after an admin
 * renames it. Existing rows start without a key; the next import adopts them by name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('map_sectors', function (Blueprint $table) {
            $table->string('import_key', 191)->nullable()->unique()->after('name');
        });

        Schema::table('landmarks', function (Blueprint $table) {
            $table->string('import_key', 191)->nullable()->unique()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('landmarks', function (Blueprint $table) {
            $table->dropUnique(['import_key']);
            $table->dropColumn('import_key');
        });

        Schema::table('map_sectors', function (Blueprint $table) {
            $table->dropUnique(['import_key']);
            $table->dropColumn('import_key');
        });
    }
};
