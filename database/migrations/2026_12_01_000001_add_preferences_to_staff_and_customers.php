<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['staff', 'customers'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->string('language', 10)->default('en-US');
                $table->boolean('push_notifications')->default(true);
                $table->boolean('biometric_lock')->default(false);
                $table->boolean('dark_mode')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['staff', 'customers'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn(['language', 'push_notifications', 'biometric_lock', 'dark_mode']);
            });
        }
    }
};
