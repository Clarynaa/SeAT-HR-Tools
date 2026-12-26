<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hr_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('section', 16);
            $table->string('kind', 16);
            $table->unsignedBigInteger('entity_id');
            $table->string('name');
            $table->string('subject', 160);
            $table->boolean('opsec')->default(false);
            $table->boolean('closed')->default(false);
            $table->unsignedBigInteger('author');
            $table->timestamps();
            $table->index(['section', 'updated_at']);
        });

        Schema::create('hr_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('hr_tickets');
            $table->unsignedBigInteger('author');
            $table->text('body');
            $table->boolean('opsec')->default(false);
            $table->timestamp('created_at');
        });

        Schema::create('hr_blacklist', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->unsignedBigInteger('entity_id');
            $table->string('name');
            $table->foreignId('ticket_id')->nullable()->constrained('hr_tickets');
            $table->unsignedBigInteger('added_by');
            $table->text('reason');
            $table->timestamp('added_at');
            $table->unsignedBigInteger('removed_by')->nullable();
            $table->text('removal_reason')->nullable();
            $table->timestamp('removed_at')->nullable();
            // NULL allows multiple historical entries for the same target.
            $table->boolean('active')->nullable();
            $table->unique(['kind', 'entity_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_blacklist');
        Schema::dropIfExists('hr_notes');
        Schema::dropIfExists('hr_tickets');
    }
};
