<?php

namespace App\Services;

use App\Models\Inspection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InspectionReportPdfService
{
    public static function generate(Inspection $inspection, string $reportNumber): array
    {
        $inspection->loadMissing(['equipment', 'site.customer', 'inspector']);
        $template = app(AuditTemplateService::class)->findOrFail($inspection->audit_type);
        $submission = $inspection->inspection_data ?? [];
        $date = ($inspection->completed_at ?? now())->format('Y-m-d');
        $equipment = Str::slug($inspection->equipment?->name ?: $template['name']);
        $folder = 'inspection-documents/'.now()->format('Y/m');
        $base = $equipment.'_'.$date.'_'.Str::slug($inspection->inspection_number ?: (string) $inspection->id);
        $documents = [];

        $checklist = self::checklistPdf($inspection, $template, $submission, $reportNumber);
        $checklistPath = $folder.'/'.$base.'_inspection-checklist.pdf';
        Storage::disk('public')->put($checklistPath, $checklist);
        $documents[] = self::document('inspection_checklist', $checklistPath, $checklist);

        if (($template['documentCode'] ?? null) === 'ASLE-CHK-MH-02') {
            $certificate = self::formElevenPdf($inspection, $template, $submission, $reportNumber);
            $certificatePath = $folder.'/'.$base.'_form-11-certificate.pdf';
            Storage::disk('public')->put($certificatePath, $certificate);
            $documents[] = self::document('form_11_certificate', $certificatePath, $certificate);
        }

        return ['path' => $checklistPath, 'size' => strlen($checklist), 'documents' => $documents];
    }

    private static function document(string $type, string $path, string $contents): array
    {
        return ['type' => $type, 'name' => basename($path), 'path' => $path, 'size' => strlen($contents)];
    }

    private static function checklistPdf(Inspection $inspection, array $template, array $submission, string $reportNumber): string
    {
        $sections = [];
        foreach ([
            'identificationFields' => ['Identification / Description', 'identification_fields'],
            'checkpoints' => ['Inspection Check Points', 'checkpoints'],
            'tests' => ['Tests', 'tests'],
            'additionalInfo' => ['Additional Information', 'additional_info'],
        ] as $templateKey => [$title, $submissionKey]) {
            $rows = [];
            foreach ($template[$templateKey] ?? [] as $field) {
                $rows[] = [
                    (string) ($field['code'] ?? ''),
                    (string) ($field['label'] ?? $field['title'] ?? ''),
                    self::value($submission[$submissionKey][$field['code']] ?? ''),
                ];
            }
            if ($rows) {
                $sections[] = [$title, $rows];
            }
        }

        $signatures = $submission['signatures'] ?? [];
        $sections[] = ['Result and Endorsement', [
            ['RESULT', 'Overall Inspection Result', self::resultLabel($template, $submission['result'] ?? null)],
            ['CUSTOMER', 'Customer / Site Witness', self::signer($signatures['customer'] ?? '')],
            ['INSPECTOR', 'Inspector / Auditor', self::signer($signatures['inspector'] ?? $inspection->inspector->full_name)],
        ]];

        return self::renderPdf(
            'AASTHA SAFE LINK ENGINEERING',
            strtoupper($template['subtitle'] ?? ('Inspection Checklist for '.$template['name'])),
            [
                ['Document Code', $template['documentCode'] ?? '-'],
                ['Certificate No.', $reportNumber],
                ['Date of Inspection', ($inspection->completed_at ?? now())->format('d M Y')],
                ['Inspected By', $inspection->inspector->full_name],
                ["Customer's Name", $inspection->site->customer->company_name],
                ['Site Address', $inspection->site->full_address ?: $inspection->site->site_name],
                ['Equipment', $inspection->equipment?->name ?: $template['name']],
            ],
            $sections,
        );
    }

    private static function formElevenPdf(Inspection $inspection, array $template, array $submission, string $reportNumber): string
    {
        $values = $submission['identification_fields'] ?? [];
        $checks = $submission['checkpoints'] ?? [];
        $notOk = [];
        foreach ($template['checkpoints'] ?? [] as $field) {
            if (($checks[$field['code']] ?? null) === 'Not Ok') {
                $notOk[] = $field['title'];
            }
        }
        $description = implode('; ', [
            'Passenger Cum Material Hoist',
            'Sr No: '.($values['1.2'] ?? '-'),
            'Make/Model: '.($values['1.1'] ?? '-').'/'.($values['1.3'] ?? '-'),
            'Safety Device: '.($values['1.4'] ?? '-'),
            'Max Capacity: '.($values['1.6'] ?? '-'),
            'Height: '.($values['1.9'] ?? '-'),
            'Location: '.($values['1.11'] ?? '-'),
        ]);

        return self::renderPdf(
            'FORM 11 (See Rules 62 and 64)',
            'REPORT OF EXAMINATION OF HOIST, LIFT, LIFTING MACHINE, CHAINS, ROPES & LIFTING TACKLES',
            [['Certificate No.', $reportNumber], ['Examination Date', ($inspection->completed_at ?? now())->format('d M Y')]],
            [
                ['Statutory Examination Details', [
                    ['1', 'Name of the Occupier', $inspection->site->customer->company_name],
                    ['2', 'Name and address of the factory', $inspection->site->full_address ?: $inspection->site->site_name],
                    ['3(A)', 'Identification and description of hoist/lift', $description],
                    ['3(B)', 'Construction / first-use date', self::value($values['2.1'] ?? '')],
                    ['4', 'Date of last examination and examiner', self::value($submission['last_examination'] ?? 'Not provided')],
                    ['5(A)', 'Maintenance and working condition', $notOk ? 'Defects noted: '.implode(', ', $notOk) : 'Checked and found satisfactory.'],
                    ['5(B)', 'Test and examination particulars', 'Inspected and load tested by '.$inspection->inspector->full_name.'.'],
                    ['5(C)', 'Heat treatment / defect particulars', $notOk ? implode(', ', $notOk) : 'Not applicable / NIL'],
                    ['6', 'Repairs, renewals or alterations required', self::value($submission['additional_info']['3.37'] ?? ($notOk ? 'Repairs required for noted defects.' : 'NIL. Equipment found satisfactory at the time of inspection.'))],
                ]],
                ['Certification', [
                    ['RESULT', 'Overall result', self::resultLabel($template, $submission['result'] ?? null)],
                    ['OFFICER', 'Competent inspection officer', $inspection->inspector->full_name],
                    ['DATE', 'Date of certification', ($inspection->completed_at ?? now())->format('d M Y')],
                ]],
            ],
        );
    }

    private static function renderPdf(string $heading, string $subtitle, array $meta, array $sections): string
    {
        $pages = [];
        $ops = '';
        $y = 802.0;
        $pageNumber = 0;
        $newPage = function () use (&$pages, &$ops, &$y, &$pageNumber, $heading, $subtitle): void {
            if ($ops !== '') {
                $ops .= self::line(36, 38, 559, 38);
                $ops .= self::text(36, 25, 'Aastha Safe Link Engineering | Automatically generated inspection record', 7);
                $ops .= self::text(559, 25, 'Page '.$pageNumber, 7, false, 'right');
                $pages[] = $ops;
            }
            $pageNumber++;
            $ops = self::text(297.5, 814, $heading, 14, true, 'center');
            $ops .= self::text(297.5, 794, $subtitle, 8, true, 'center');
            $ops .= self::line(36, 785, 559, 785);
            $y = 770;
        };
        $ensure = function (float $height) use (&$y, $newPage): void {
            if ($y - $height < 45) {
                $newPage();
            }
        };
        $newPage();

        foreach ($meta as [$label, $value]) {
            $ensure(17);
            $ops .= self::text(42, $y, $label.':', 8, true);
            $ops .= self::text(155, $y, self::value($value), 8);
            $y -= 15;
        }
        $y -= 5;

        foreach ($sections as [$title, $rows]) {
            $ensure(28);
            $ops .= self::rect(36, $y - 17, 523, 20, true);
            $ops .= self::text(42, $y - 11, $title, 9, true);
            $y -= 22;
            foreach ($rows as [$code, $label, $value]) {
                $labelLines = self::wrap((string) $label, 49);
                $valueLines = self::wrap(self::value($value), 27);
                $height = max(21, 10 * max(count($labelLines), count($valueLines)) + 7);
                $ensure($height);
                $ops .= self::rect(36, $y - $height, 523, $height);
                $ops .= self::line(83, $y, 83, $y - $height);
                $ops .= self::line(385, $y, 385, $y - $height);
                $ops .= self::text(41, $y - 14, (string) $code, 7, true);
                foreach ($labelLines as $index => $line) {
                    $ops .= self::text(89, $y - 14 - ($index * 10), $line, 7.5);
                }
                foreach ($valueLines as $index => $line) {
                    $ops .= self::text(391, $y - 14 - ($index * 10), $line, 7.5, true);
                }
                $y -= $height;
            }
            $y -= 8;
        }

        $ops .= self::line(36, 38, 559, 38);
        $ops .= self::text(36, 25, 'Aastha Safe Link Engineering | Automatically generated inspection record', 7);
        $ops .= self::text(559, 25, 'Page '.$pageNumber, 7, false, 'right');
        $pages[] = $ops;

        return self::assemblePdf($pages);
    }

    private static function assemblePdf(array $streams): string
    {
        $count = count($streams);
        $normalFont = 3 + ($count * 2);
        $boldFont = $normalFont + 1;
        $kids = [];
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
        for ($i = 0; $i < $count; $i++) {
            $pageId = 3 + ($i * 2);
            $contentId = $pageId + 1;
            $kids[] = $pageId.' 0 R';
            $stream = $streams[$i];
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 {$normalFont} 0 R /F2 {$boldFont} 0 R >> >> /Contents {$contentId} 0 R >>";
            $objects[$contentId] = '<< /Length '.strlen($stream).">>\nstream\n{$stream}\nendstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$count.' >>';
        $objects[$normalFont] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[$boldFont] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = count($objects) + 1;
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($id = 1; $id < $size; $id++) {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$id])."\n";
        }

        return $pdf."trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    private static function text(float $x, float $y, string $value, float $size, bool $bold = false, string $align = 'left'): string
    {
        $value = self::ascii($value);
        $estimatedWidth = strlen($value) * $size * .5;
        $x -= $align === 'center' ? $estimatedWidth / 2 : ($align === 'right' ? $estimatedWidth : 0);
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $value);

        return 'BT /F'.($bold ? '2' : '1')." {$size} Tf {$x} {$y} Td ({$escaped}) Tj ET\n";
    }

    private static function line(float $x1, float $y1, float $x2, float $y2): string
    {
        return "0.5 w {$x1} {$y1} m {$x2} {$y2} l S\n";
    }

    private static function rect(float $x, float $y, float $width, float $height, bool $filled = false): string
    {
        return $filled
            ? "0.92 g {$x} {$y} {$width} {$height} re f 0 g {$x} {$y} {$width} {$height} re S\n"
            : "{$x} {$y} {$width} {$height} re S\n";
    }

    private static function wrap(string $value, int $length): array
    {
        $value = trim(preg_replace('/\s+/', ' ', self::ascii($value)) ?? '');

        return $value === '' ? ['-'] : explode("\n", wordwrap($value, $length, "\n", true));
    }

    private static function value(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }

        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '-';
    }

    private static function resultLabel(array $template, ?string $id): string
    {
        foreach ($template['result']['options'] ?? [] as $option) {
            if (($option['id'] ?? null) === $id) {
                return $option['label'];
            }
        }

        return $id ?: 'Not specified';
    }

    private static function signer(mixed $value): string
    {
        if (! is_array($value)) {
            return self::value($value);
        }

        return implode(' - ', array_filter([
            $value['name'] ?? null,
            $value['designation'] ?? null,
            $value['phone'] ?? null,
        ])) ?: 'Digital signature captured';
    }

    private static function ascii(string $value): string
    {
        return iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
    }
}
