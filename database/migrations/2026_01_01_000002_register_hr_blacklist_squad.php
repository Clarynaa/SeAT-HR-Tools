<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Import the old Docker setting once. Runtime changes are managed in SeAT.
        $legacy = (int) env('SEAT_HR_BLACKLIST_SQUAD_ID', 0);
        $valid = $legacy > 0 && DB::table('squads')->where('id', $legacy)->where('type', 'hidden')->exists();
        DB::table('global_settings')->insert([
            'name' => 'hr_blacklist_squad_id',
            'value' => json_encode($valid ? $legacy : 0),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('global_settings')->where('name', 'hr_blacklist_squad_id')->delete();
    }
};
