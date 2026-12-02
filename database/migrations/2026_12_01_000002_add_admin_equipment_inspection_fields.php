<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipments', function (Blueprint $table): void {
            $table->date('installed_at')->nullable()->after('next_inspection_at');
            $table->string('condition_status', 30)->default('operational')->after('installed_at');
        });

        Schema::table('inspections', function (Blueprint $table): void {
            $table->string('inspection_number', 50)->nullable()->unique()->after('id');
            $table->string('audit_type')->nullable()->after('equipment_id');
            $table->string('condition_status', 30)->nullable()->after('status');
            $table->text('observations')->nullable()->after('notes');
            $table->string('compliance_status', 50)->nullable()->after('observations');
            $table->string('report_number', 50)->nullable()->unique()->after('compliance_status');
            $table->string('report_path')->nullable()->after('report_number');
            $table->unsignedBigInteger('report_size')->nullable()->after('report_path');
            $table->text('reschedule_reason')->nullable()->after('report_size');
            $table->text('reschedule_remarks')->nullable()->after('reschedule_reason');
            $table->dateTime('rescheduled_at')->nullable()->after('reschedule_remarks');
        });
    }

    public function down(): void
    {
        Schema::table('inspections', function (Blueprint $table): void {
            $table->dropColumn([
                'inspection_number', 'audit_type', 'condition_status', 'observations',
                'compliance_status', 'report_number', 'report_path', 'report_size',
                'reschedule_reason', 'reschedule_remarks', 'rescheduled_at',
            ]);
        });

        Schema::table('equipments', fn (Blueprint $table) => $table->dropColumn(['installed_at', 'condition_status']));
    }
};
