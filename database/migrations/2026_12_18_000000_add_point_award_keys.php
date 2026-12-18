<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['user_points', 'core_points'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                // Older rows can contain combined or duplicate credits.
                $table->string('award_key', 80)->nullable()->unique();
            });
        }
        Schema::table('general_settings', function (Blueprint $table) {
            $table->unsignedInteger('core_backtoback_attn_point')->default(5);
        });
    }

    public function down(): void
    {
        foreach (['user_points', 'core_points'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn('award_key'));
        }
        Schema::table('general_settings', fn (Blueprint $table) => $table->dropColumn('core_backtoback_attn_point'));
    }
};
