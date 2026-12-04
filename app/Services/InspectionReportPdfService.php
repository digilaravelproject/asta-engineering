<?php

namespace App\Services;

use App\Models\Inspection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InspectionReportPdfService
{
    public static function generate(Inspection $inspection, string $reportNumber): array
    {
        $inspection->loadMissing(['equipment', 'site.customer', 'site.equipments', 'inspector']);
        if ($inspection->equipment === null && $inspection->site?->equipments?->count() === 1) {
            $inspection->setRelation('equipment', $inspection->site->equipments->first());
        }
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

        $certificate = self::formElevenPdf($inspection, $template, $submission, $reportNumber);
        $certificatePath = $folder.'/'.$base.'_form-11-certificate.pdf';
        Storage::disk('public')->put($certificatePath, $certificate);
        $documents[] = self::document('form_11_certificate', $certificatePath, $certificate);

        $primaryPath = $certificatePath;
        $primaryContents = $certificate;

        return ['path' => $primaryPath, 'size' => strlen($primaryContents), 'documents' => $documents];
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
        $completedAt = $inspection->completed_at ?? now();
        $signature = $submission['signatures']['inspector'] ?? [];
        $inspectorName = $signature['name'] ?? $inspection->inspector->full_name;
        $designation = $signature['designation'] ?? 'Competent Person';
        $status = fn (string ...$codes): string => collect($codes)->contains(fn (string $code) => ($checks[$code] ?? null) === 'Not Ok')
            ? 'Defect noted - see observations.'
            : 'Checked and found satisfactory.';
        $notOk = collect($template['checkpoints'] ?? [])->filter(fn (array $field) => ($checks[$field['code']] ?? null) === 'Not Ok')->pluck('title')->all();
        $repairText = $submission['additional_info']['3.37'] ?? $inspection->observations
            ?? ($notOk ? 'Repairs required: '.implode(', ', $notOk) : 'NIL. Equipment was inspected and found satisfactory at the time of inspection.');

        $ops = "q 0.88 g BT /F2 100 Tf 0.72 0.70 -0.70 0.72 145 245 Tm (ASLE) Tj ET Q\n";
        $ops .= self::text(297.5, 816, 'FORM 11 (See Rules 62 and 64)', 14, true, 'center');
        $ops .= self::text(297.5, 798, '(Report of Examination of Hoist, Lift, Lifting Machine, Chains, Ropes, & Lifting Tackles )', 8.6, false, 'center');
        $ops .= self::line(36, 790, 559, 790);
        $y = 777.0;
        $row = function (string $number, string $label, string|array $value, int $labelWidth = 40, int $valueWidth = 40) use (&$ops, &$y): void {
            $labelLines = self::wrap($label, $labelWidth);
            $valueLines = is_array($value) ? $value : self::wrap($value, $valueWidth);
            $lines = max(count($labelLines), count($valueLines));
            $lineHeight = 10.5;
            $ops .= self::text(34, $y, $number, 8.6);
            foreach ($labelLines as $index => $line) {
                $ops .= self::text(66, $y - ($index * $lineHeight), $line, 8.6);
            }
            $ops .= self::text(318, $y, ':', 8.6);
            foreach ($valueLines as $index => $line) {
                $ops .= self::text(329, $y - ($index * $lineHeight), $line, 8.6, $index === 0 && $number === '1.');
            }
            $y -= ($lines * $lineHeight) + 3;
        };

        $row('1.', 'Name of the Occupier', strtoupper($inspection->site->customer->company_name));
        $row('2.', 'Name and address of the factory', $inspection->site->full_address ?: $inspection->site->site_name);
        $row('3.', '(A) Type identification number and description of hoist, lift, lifting machine, chains, ropes and lifting tackles.', [
            strtoupper($inspection->equipment?->name ?: 'Passenger Cum Material Hoist'),
            'Sr No - '.self::value($values['1.2'] ?? $inspection->equipment?->serial_number),
            'Make / Model - '.self::value($values['1.1'] ?? $inspection->equipment?->manufacturer).'/'.self::value($values['1.3'] ?? $inspection->equipment?->model),
            'Safety Device No / Expiry - '.self::value($values['1.4'] ?? ''),
            'Maximum Capacity / SWL - '.self::value($values['1.6'] ?? $inspection->equipment?->rated_capacity),
            'Speed - '.self::value($values['1.10'] ?? '').' | Working Height - '.self::value($values['1.9'] ?? ''),
            'Location - '.self::value($values['1.11'] ?? $inspection->site->site_name),
        ]);
        $row('', '(B) Date of construction or reconstruction and the date when first taken into use in the factory.', self::value($values['2.1'] ?? 'Not provided'));
        $row('4.', 'Date of last examination and by whom it was carried out.', self::value($submission['last_examination'] ?? $completedAt->format('d.m.Y').' By '.$inspectorName));
        $row('5.', '(A) Maintenance: list of parts inaccessible, whether properly maintained and in good working order, and defects found.', $notOk ? 'Defects noted below.' : 'Hoist is in good working condition.');

        foreach ([
            ['a)', 'Enclosure of hoistway or lift way', $status('3.2')],
            ['b)', 'Landing gates and cage gate(s)', $status('3.3', '3.4')],
            ['c)', 'Interlocks on the landing gates and cage gate(s)', $status('3.5', '3.6')],
            ['d)', 'Other gates fastenings', $status('3.29', '3.30')],
            ['e)', 'Cage and platform and fittings, cage guides, buffers', $status('3.7')],
            ['f)', 'Overrunning devices', $status('3.26', '3.27', '3.28')],
            ['g)', 'Suspension ropes or chains and their attachment', $status('3.8')],
            ['h)', 'Safety gear preventing fall of platform or cage', $status('3.9')],
            ['i)', 'Brakes', $status('3.10')],
            ['j)', 'Work of spur gearing', $status('3.11', '3.16', '3.17')],
            ['k)', 'Other electrical equipment', $status('3.1', '3.12', '3.23', '3.24', '3.25', '3.34')],
            ['l)', 'Other parts', $status('3.13', '3.14', '3.15', '3.18', '3.19', '3.20', '3.21', '3.22')],
        ] as [$number, $label, $value]) {
            $row('', $number.'    '.$label, $value, 38, 38);
        }

        $dropTest = self::value($checks['3.35'] ?? 'Not specified');
        $row('', '(B) Date and number of certificate relating to test and examination under rule 64, with issuer name.', 'Inspected and load tested by '.$inspectorName.'. Drop test: '.$dropTest.'. Report: '.self::value($checks['3.36'] ?? $reportNumber));
        $row('', '(C) i) Date of annealing or heat treatment of chain and lifting tackle.', 'Not applicable');
        $row('', 'ii) Particulars of defects found affecting the safe working load and steps taken.', $notOk ? implode(', ', $notOk) : 'NIL');
        $row('6.', 'Repairs, renewals or alterations required and period within which they should be executed.', self::value($repairText));

        $certY = max(118, $y - 2);
        $certification = 'On '.$completedAt->format('d.m.Y').', I/We thoroughly examined the Hoist, Lift, Lifting Machine, Chains, Ropes and Lifting Tackles and certify that the above is a correct report of the result.';
        foreach (self::wrap($certification, 100) as $index => $line) {
            $ops .= self::text(36, $certY - ($index * 10), $line, 8.4);
        }
        $ops .= self::text(36, $certY - 31, 'Next Due Date: '.$completedAt->copy()->addMonthsNoOverflow(6)->format('d.m.Y').'. Certificate No. '.$reportNumber, 8.6, true);
        $ops .= self::image('Logo', 8, 5, 82, 67);
        $ops .= self::image('Stamp', 315, 7, 68, 67);
        $ops .= self::image('Signature', 401, 72, 88, 52);
        $ops .= self::text(86, 68, 'Office address -', 8);
        $ops .= self::text(86, 56, 'Aastha Safe Link Engineering', 8);
        $ops .= self::text(86, 44, 'Shop -7, Umiya Kiran, Plot-71, Sector-21', 7.5);
        $ops .= self::text(86, 32, 'Kamothe, Navi Mumbai', 7.5);
        $ops .= self::text(86, 20, 'Contact N0 - 9920904473', 7.5);
        $ops .= self::text(385, 55, 'Mr. A.K Sharma', 8);
        $ops .= self::text(385, 43, 'Competent Person, B.Tech (ELE), ADIS', 7.5);
        $ops .= self::text(385, 31, 'C.P.C. NO: MS/DISH/CPC/S-085/2025', 7.2);

        return self::assemblePdf([$ops], [
            'Logo' => resource_path('images/form11/aastha-logo.jpg'),
            'Stamp' => resource_path('images/form11/company-stamp.jpg'),
            'Signature' => resource_path('images/form11/authorized-signature.jpg'),
        ]);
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

    private static function assemblePdf(array $streams, array $images = []): string
    {
        $count = count($streams);
        $normalFont = 3 + ($count * 2);
        $boldFont = $normalFont + 1;
        $nextObjectId = $boldFont + 1;
        $imageObjects = [];
        foreach ($images as $name => $path) {
            $contents = file_get_contents($path);
            $size = $contents === false ? false : getimagesizefromstring($contents);
            if ($contents === false || $size === false || ($size['mime'] ?? null) !== 'image/jpeg') {
                throw new \RuntimeException("Unable to load Form 11 image asset: {$name}");
            }
            $imageObjects[$name] = [
                'id' => $nextObjectId++,
                'contents' => $contents,
                'width' => $size[0],
                'height' => $size[1],
            ];
        }
        $xObjects = $imageObjects === [] ? '' : ' /XObject << '.implode(' ', array_map(
            fn (string $name, array $image): string => '/'.$name.' '.$image['id'].' 0 R',
            array_keys($imageObjects),
            $imageObjects,
        )).' >>';
        $kids = [];
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
        for ($i = 0; $i < $count; $i++) {
            $pageId = 3 + ($i * 2);
            $contentId = $pageId + 1;
            $kids[] = $pageId.' 0 R';
            $stream = $streams[$i];
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 {$normalFont} 0 R /F2 {$boldFont} 0 R >>{$xObjects} >> /Contents {$contentId} 0 R >>";
            $objects[$contentId] = '<< /Length '.strlen($stream).">>\nstream\n{$stream}\nendstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$count.' >>';
        $objects[$normalFont] = '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Roman >>';
        $objects[$boldFont] = '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Bold >>';
        foreach ($imageObjects as $image) {
            $contents = $image['contents'];
            $objects[$image['id']] = '<< /Type /XObject /Subtype /Image /Width '.$image['width'].' /Height '.$image['height'].' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($contents).">>\nstream\n{$contents}\nendstream";
        }
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = max(array_keys($objects)) + 1;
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

    private static function image(string $name, float $x, float $y, float $width, float $height): string
    {
        return "q {$width} 0 0 {$height} {$x} {$y} cm /{$name} Do Q\n";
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
