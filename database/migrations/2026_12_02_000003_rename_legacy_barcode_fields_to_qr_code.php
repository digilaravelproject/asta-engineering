<?php

use App\Models\Inspection;
use App\Services\InspectionQrCodeService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        $legacyFieldsRenamed = false;
        if (Schema::hasColumn('inspections', 'barcode_value') && ! Schema::hasColumn('inspections', 'qr_token')) {
            Schema::table('inspections', fn (Blueprint $table) => $table->renameColumn('barcode_value', 'qr_token'));
            $legacyFieldsRenamed = true;
        }
        if (Schema::hasColumn('inspections', 'barcode_path') && ! Schema::hasColumn('inspections', 'qr_code_path')) {
            Schema::table('inspections', fn (Blueprint $table) => $table->renameColumn('barcode_path', 'qr_code_path'));
            $legacyFieldsRenamed = true;
        }

        if ($legacyFieldsRenamed) {
            Inspection::query()->whereNotNull('qr_token')->each(function (Inspection $inspection): void {
                $oldPath = $inspection->qr_code_path;
                $inspection->qr_code_path = null;
                $qrCode = app(InspectionQrCodeService::class)->generate($inspection);
                $inspection->update(['qr_code_path' => $qrCode['path']]);
                if ($oldPath && $oldPath !== $qrCode['path']) {
                    Storage::disk('public')->delete($oldPath);
                }
            });
        }
    }

    public function down(): void
    {
        // Compatibility-only migration. The originating migration removes the QR fields.
    }
};
