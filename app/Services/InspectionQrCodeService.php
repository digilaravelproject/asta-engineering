<?php

namespace App\Services;

use App\Models\Inspection;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InspectionQrCodeService
{
    public function generate(Inspection $inspection): array
    {
        $token = $inspection->qr_token ?: (string) Str::uuid();
        $verificationUrl = url('/api/inspection-verification/'.$token);
        $path = $inspection->qr_code_path
            ?: 'inspection-qr-codes/'.now()->format('Y/m').'/'.Str::slug($inspection->inspection_number ?: (string) $inspection->id).'-'.$token.'.png';

        if (! Storage::disk('public')->exists($path)) {
            $qrCode = new QrCode(
                data: $verificationUrl,
                errorCorrectionLevel: ErrorCorrectionLevel::Medium,
                size: 420,
                margin: 20,
            );
            Storage::disk('public')->put($path, (new PngWriter)->write($qrCode)->getString());
        }

        return [
            'token' => $token,
            'path' => $path,
            'verification_url' => $verificationUrl,
        ];
    }
}
