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
            $table->json('inspection_data')->nullable()->after('notes');
            $table->json('documents')->nullable()->after('report_size');
            $table->dateTime('started_at')->nullable()->after('scheduled_at');
        });

        DB::table('inspections')->where('audit_type', 'Tower Crane / Luffing Crane')
            ->update(['audit_type' => 'TOWER_CRANE_LUFFING_CRANE']);
        DB::table('inspections')->where('audit_type', 'Passenger / Material Hoist')
            ->update(['audit_type' => 'PASSENGER_MATERIAL_HOIST']);
        DB::table('inspections')->whereIn('audit_type', [
            'Rope Suspended Platform (SRP) / Cradles',
            'Rope Suspended Platform / Cradles',
        ])->update(['audit_type' => 'ROPE_SUSPENDED_PLATFORM_CRADLES']);
    }

    public function down(): void
    {
        Schema::table('inspections', fn (Blueprint $table) => $table->dropColumn([
            'inspection_data', 'documents', 'started_at',
        ]));
    }
};
