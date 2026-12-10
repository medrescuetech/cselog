<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The sitemap importer title-cases names ("GA8 NORTH" -> "Ga8 North"). GA sector
 * names keep the capital A: normalise the stored rows and match the importer fix.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('map_sectors')) {
            return;
        }
        $this->renamePrefix('GA');
    }

    public function down(): void
    {
        if (! Schema::hasTable('map_sectors')) {
            return;
        }
        $this->renamePrefix('Ga');
    }

    /** Portable across MySQL, MariaDB and SQLite (no REGEXP/CONCAT). */
    private function renamePrefix(string $prefix): void
    {
        foreach (DB::table('map_sectors')->get(['id', 'name']) as $row) {
            if (preg_match('/^ga(?=\d)/i', $row->name) && ! str_starts_with($row->name, $prefix)) {
                DB::table('map_sectors')->where('id', $row->id)
                    ->update(['name' => $prefix.substr($row->name, 2)]);
            }
        }
    }
};
