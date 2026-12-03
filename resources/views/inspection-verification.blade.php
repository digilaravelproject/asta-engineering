<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inspection Verification</title>
    <style>
        :root { color-scheme: light; font-family: Inter, Arial, sans-serif; color: #172033; background: #edf3f8; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px 14px 44px; }
        main { max-width: 920px; margin: auto; }
        .card { background: white; border: 1px solid #d7e1eb; border-radius: 18px; padding: 24px; margin-bottom: 18px; box-shadow: 0 10px 30px #20304a12; }
        .hero { background: linear-gradient(135deg, #0b4b82, #08783e); color: white; border: 0; }
        .verified { display: inline-flex; align-items: center; gap: 7px; color: #075b33; background: #dff7e9; border-radius: 999px; padding: 7px 12px; font-size: 13px; font-weight: 800; }
        h1, h2 { margin: 0 0 16px; }
        h1 { color: white; margin-top: 14px; font-size: clamp(25px, 6vw, 38px); }
        h2 { color: #123c64; font-size: 20px; }
        .subtitle { color: #d8eaf7; margin: -7px 0 20px; }
        .status { display: inline-block; border-radius: 999px; padding: 5px 10px; background: #eaf2ff; color: #12549a; font-weight: 700; text-transform: capitalize; }
        dl { display: grid; grid-template-columns: minmax(140px, 220px) 1fr; gap: 10px 18px; margin: 0; }
        dt { color: #687386; font-size: 14px; }
        dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }
        .hero dt { color: #c9dfef; }
        .hero a { color: white; font-weight: 800; }
        .section { border: 1px solid #e1e8f0; border-radius: 14px; margin-top: 14px; overflow: hidden; }
        .section h3 { margin: 0; padding: 12px 15px; background: #f4f8fc; color: #214d76; font-size: 16px; }
        .field { display: grid; grid-template-columns: minmax(210px, 1fr) minmax(160px, 1fr); gap: 16px; padding: 11px 15px; border-top: 1px solid #edf1f5; }
        .field-label { color: #677488; }
        .field-value { font-weight: 700; overflow-wrap: anywhere; }
        .field-value .meta { display: block; color: #5c6b7e; font-weight: 500; margin-top: 3px; }
        .history { border-top: 1px solid #e3e8ef; padding: 14px 0; }
        .history:first-of-type { border-top: 0; }
        a { color: #075ea8; }
        @media (max-width: 560px) {
            body { padding: 10px 9px 30px; }
            .card { padding: 17px; border-radius: 14px; }
            dl, .field { grid-template-columns: 1fr; gap: 4px; }
            dd { margin-bottom: 8px; }
            .field { padding: 11px 13px; }
        }
    </style>
</head>
<body>
<main>
    @php
        $inspection = $data['current_inspection'];
    @endphp
    <section class="card hero">
        <div class="verified">&#10003; VERIFIED INSPECTION RECORD</div>
        <h1>{{ $inspection->inspection_number }}</h1>
        <p class="subtitle">Authentic equipment inspection record</p>
        <dl>
            <dt>Equipment</dt><dd>{{ $inspection->equipment?->name ?? '-' }} ({{ $inspection->equipment?->equipment_code ?? '-' }})</dd>
            <dt>Customer</dt><dd>{{ $inspection->site?->customer?->company_name ?? '-' }}</dd>
            <dt>Site</dt><dd>{{ $inspection->site?->site_name ?? '-' }}</dd>
            <dt>Inspector</dt><dd>{{ $inspection->inspector?->full_name ?? '-' }}</dd>
            <dt>Status</dt><dd><span class="status">{{ str_replace('_', ' ', $inspection->status) }}</span></dd>
            <dt>Scheduled</dt><dd>{{ $inspection->scheduled_at?->format('d M Y, h:i A') ?? '-' }}</dd>
            <dt>Completed</dt><dd>{{ $inspection->completed_at?->format('d M Y, h:i A') ?? '-' }}</dd>
            <dt>Condition</dt><dd>{{ ucfirst((string) $inspection->condition_status) }}</dd>
            <dt>Compliance</dt><dd>{{ ucfirst(str_replace('_', ' ', (string) $inspection->compliance_status)) }}</dd>
            <dt>Report</dt><dd>@if($inspection->report_url)<a href="{{ $inspection->report_url }}">Download inspection PDF</a>@else - @endif</dd>
        </dl>
    </section>

    @php
        $submission = $inspection->inspection_data ?? [];
        $groups = [
            ['title' => 'Equipment identification', 'template' => 'identificationFields', 'data' => 'identification_fields'],
            ['title' => 'Inspection checkpoints', 'template' => 'checkpoints', 'data' => 'checkpoints'],
            ['title' => 'Tests performed', 'template' => 'tests', 'data' => 'tests'],
            ['title' => 'Additional information', 'template' => 'additionalInfo', 'data' => 'additional_info'],
        ];
        $displayValue = function ($value) {
            if (is_bool($value)) return $value ? 'Yes' : 'No';
            if ($value === null || $value === '') return '-';
            if (!is_array($value)) return (string) $value;
            return collect($value)->reject(fn ($item, $key) => $key === 'signature')
                ->map(fn ($item, $key) => ucwords(str_replace('_', ' ', $key)).': '.(is_scalar($item) ? $item : 'Provided'))
                ->implode(' | ') ?: 'Captured securely';
        };
    @endphp
    <section class="card">
        <h2>Inspection details</h2>
        @foreach($groups as $group)
            @php
                $values = $submission[$group['data']] ?? [];
                $fields = collect($template[$group['template']] ?? [])->keyBy('code');
            @endphp
            @if(!empty($values))
                <div class="section">
                    <h3>{{ $group['title'] }}</h3>
                    @foreach($values as $code => $value)
                        <div class="field">
                            <div class="field-label">{{ $fields[$code]['label'] ?? $fields[$code]['title'] ?? ucwords(str_replace('_', ' ', $code)) }}</div>
                            <div class="field-value">{{ $displayValue($value) }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
        @endforeach

        @if(!empty($submission['signatures']))
            <div class="section">
                <h3>Signatures</h3>
                @foreach($submission['signatures'] as $role => $signature)
                    <div class="field">
                        <div class="field-label">{{ ucfirst($role) }}</div>
                        <div class="field-value">{{ $signature['name'] ?? 'Signature captured' }}<span class="meta">{{ collect([$signature['designation'] ?? null, $signature['phone'] ?? null])->filter()->implode(' · ') }}</span></div>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="section">
            <h3>Inspection outcome</h3>
            <div class="field"><div class="field-label">Result</div><div class="field-value">{{ ucwords(strtolower(str_replace('_', ' ', $submission['result'] ?? 'Not specified'))) }}</div></div>
            <div class="field"><div class="field-label">Observations</div><div class="field-value">{{ $inspection->observations ?: '-' }}</div></div>
            <div class="field"><div class="field-label">Notes</div><div class="field-value">{{ $inspection->notes ?: '-' }}</div></div>
        </div>
    </section>

    <section class="card">
        <h2>Past and current inspections ({{ $data['history_count'] }})</h2>
        @foreach($data['inspection_history'] as $item)
            <div class="history">
                <strong>{{ $item->inspection_number }}</strong> — {{ ucfirst(str_replace('_', ' ', $item->status)) }}<br>
                <small>{{ $item->scheduled_at?->format('d M Y, h:i A') }} · {{ $item->inspector?->full_name ?? 'Inspector not assigned' }}</small>
                @if($item->report_url)<br><a href="{{ $item->report_url }}">View report</a>@endif
            </div>
        @endforeach
    </section>
</main>
</body>
</html>
