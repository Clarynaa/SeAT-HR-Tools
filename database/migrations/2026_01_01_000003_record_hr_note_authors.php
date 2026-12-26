<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('hr_notes', function (Blueprint $table) {
            $table->string('author_name')->nullable();
            $table->unsignedBigInteger('author_character_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hr_notes', function (Blueprint $table) {
            $table->dropColumn(['author_name', 'author_character_id']);
        });
    }
};
