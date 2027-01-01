<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hr_diplomacy_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->string('normalized_name', 120)->unique();
            $table->string('color', 16);
        });

        Schema::create('hr_ticket_tags', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained('hr_tickets')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('hr_diplomacy_tags')->restrictOnDelete();
            $table->primary(['ticket_id', 'tag_id']);
            $table->index(['tag_id', 'ticket_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_ticket_tags');
        Schema::dropIfExists('hr_diplomacy_tags');
    }
};
