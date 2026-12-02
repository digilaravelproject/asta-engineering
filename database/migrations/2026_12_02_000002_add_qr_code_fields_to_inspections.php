<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspections', function (Blueprint $table): void {
            $table->uuid('qr_token')->nullable()->unique()->after('documents');
            $table->string('qr_code_path')->nullable()->after('qr_token');
        });

        DB::table('inspections')->whereIn('audit_type', [
            'Tower Crane / Luffing Crane', 'TOWER_CRANE_LUFFING_CRANE',
        ])->update(['audit_type' => '1']);
        DB::table('inspections')->whereIn('audit_type', [
            'Passenger / Material Hoist', 'PASSENGER_MATERIAL_HOIST',
        ])->update(['audit_type' => '2']);
        DB::table('inspections')->whereIn('audit_type', [
            'Rope Suspended Platform (SRP) / Cradles',
            'Rope Suspended Platform / Cradles',
            'ROPE_SUSPENDED_PLATFORM_CRADLES',
        ])->update(['audit_type' => '3']);
    }

    public function down(): void
    {
        Schema::table('inspections', function (Blueprint $table): void {
            $table->dropUnique(['qr_token']);
            $table->dropColumn(['qr_token', 'qr_code_path']);
        });
    }
};
