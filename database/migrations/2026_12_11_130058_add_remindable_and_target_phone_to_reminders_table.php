<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->string('target_phone', 30)->nullable()->after('channel');
            $table->nullableMorphs('remindable');
            $table->index(
                ['space_id', 'user_id', 'remindable_type', 'remindable_id'],
                'reminders_space_user_remindable_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->dropIndex('reminders_space_user_remindable_idx');
            $table->dropMorphs('remindable');
            $table->dropColumn('target_phone');
        });
    }
};
