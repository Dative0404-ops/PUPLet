<?php

use App\Enums\SubjectCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The three parts of the LET a candidate reviews for: General Education,
     * Professional Education, and one Major area.
     *
     * `category` is a string column rather than a database enum type: Postgres
     * enum types cannot be altered inside a transaction and are painful to
     * migrate, and the allowed values are enforced by `Rule::enum()` at the edge
     * and by the `SubjectCategory` cast on the model.
     */
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            // Short stable handle — GENED, PROFED, MAJOR-ENG.
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->string('category', 32)->index()->default(SubjectCategory::Major->value);
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subjects');
    }
};
