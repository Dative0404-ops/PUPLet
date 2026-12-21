<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A topic is a slice of one subject — "Algebra" inside Major in Mathematics,
     * "Assessment of Learning" inside Professional Education. Questions are
     * tagged with a topic so a practice set can be narrowed to one.
     */
    public function up(): void
    {
        Schema::create('topics', function (Blueprint $table) {
            $table->id();

            // A topic without its subject is meaningless, so the row goes with it.
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['subject_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topics');
    }
};
