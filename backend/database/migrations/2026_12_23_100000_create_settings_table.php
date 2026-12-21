<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Platform settings an administrator may change from the SPA.
     *
     * Deliberately a sparse override table: the authoritative list of keys, their
     * types and their defaults lives in `App\Services\SettingService`, and a row
     * exists here ONLY once someone has changed that setting. A key that was
     * never touched has no row, so the default can be moved in code without a
     * migration, and nothing has to be back-filled when a new setting is added.
     *
     * `value` is text and cast by the service, so one table carries booleans,
     * integers and decimals without a column per type.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 128)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
