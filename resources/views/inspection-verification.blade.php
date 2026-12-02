<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inspection Verification</title>
    <style>
        :root { color-scheme: light; font-family: Arial, sans-serif; color: #172033; background: #f3f6fa; }
        body { margin: 0; padding: 24px 14px; }
        main { max-width: 920px; margin: auto; }
        .card { background: white; border: 1px solid #d7dee8; border-radius: 14px; padding: 22px; margin-bottom: 18px; box-shadow: 0 4px 18px #20304a12; }
        .verified { color: #08783e; font-weight: 700; }
        h1, h2 { margin: 0 0 16px; }
        h1 { color: #114f8e; }
        dl { display: grid; grid-template-columns: minmax(140px, 220px) 1fr; gap: 10px 18px; margin: 0; }
        dt { color: #687386; }
        dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }
        .history { border-top: 1px solid #e3e8ef; padding: 14px 0; }
        .history:first-of-type { border-top: 0; }
        pre { white-space: pre-wrap; overflow-wrap: anywhere; background: #f7f9fc; border-radius: 8px; padding: 14px; font-size: 12px; }
        a { color: #075ea8; }
        @media (max-width: 560px) { dl { grid-template-columns: 1fr; gap: 4px; } dd { margin-bottom: 8px; } }
    </style>
</head>
<body>
<main>
    @php($inspection = $data['current_inspection'])
    <section class="card">
        <div class="verified">✓ VERIFIED INSPECTION RECORD</div>
        <h1>{{ $inspection->inspection_number }}</h1>
        <dl>
            <dt>Equipment</dt><dd>{{ $inspection->equipment?->name ?? '-' }} ({{ $inspection->equipment?->equipment_code ?? '-' }})</dd>
            <dt>Customer</dt><dd>{{ $inspection->site?->customer?->company_name ?? '-' }}</dd>
            <dt>Site</dt><dd>{{ $inspection->site?->site_name ?? '-' }}</dd>
            <dt>Inspector</dt><dd>{{ $inspection->inspector?->full_name ?? '-' }}</dd>
            <dt>Status</dt><dd>{{ ucfirst(str_replace('_', ' ', $inspection->status)) }}</dd>
            <dt>Scheduled</dt><dd>{{ $inspection->scheduled_at?->format('d M Y, h:i A') ?? '-' }}</dd>
            <dt>Completed</dt><dd>{{ $inspection->completed_at?->format('d M Y, h:i A') ?? '-' }}</dd>
            <dt>Condition</dt><dd>{{ ucfirst((string) $inspection->condition_status) }}</dd>
            <dt>Compliance</dt><dd>{{ ucfirst(str_replace('_', ' ', (string) $inspection->compliance_status)) }}</dd>
            <dt>Report</dt><dd>@if($inspection->report_url)<a href="{{ $inspection->report_url }}">Download inspection PDF</a>@else - @endif</dd>
        </dl>
        <h2 style="margin-top:22px">Submitted inspection data</h2>
        <pre>{{ json_encode($inspection->inspection_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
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
