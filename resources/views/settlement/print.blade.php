<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sao kê {{ $statement->month() }} - {{ $statement->owner->name }}</title>
    <style>
        body { font: 15px/1.5 system-ui, "Segoe UI", Arial, sans-serif; color: #18181b; max-width: 720px; margin: 2rem auto; padding: 0 1rem; }
        h1 { font-size: 1.4rem; margin: 0 0 .25rem; } h2 { font-size: 1rem; margin: 1.5rem 0 .25rem; }
        table { width: 100%; border-collapse: collapse; } td { padding: .4rem 0; border-top: 1px solid #d4d4d8; vertical-align: top; }
        td:last-child { text-align: right; white-space: nowrap; padding-left: 1rem; font-variant-numeric: tabular-nums; }
        .total td { font-weight: 600; } .muted { color: #52525b; }
        button { font: inherit; padding: .5rem 1rem; margin-bottom: 1.5rem; cursor: pointer; }
        tr { break-inside: avoid; }
        @media print { button { display: none; } body { margin: 0; max-width: none; } }
    </style>
</head>
<body>
    <button type="button" onclick="window.print()">In hoặc lưu PDF</button>
    <h1>Sao kê tháng {{ $statement->month() }}</h1>
    <div>{{ $statement->owner->name }}</div>
    <div class="muted">{{ $statement->status === \App\Enums\StatementStatus::DaChot ? 'Chốt ngày '.$statement->closed_at->format('d/m/Y') : 'Bản chưa chốt, số liệu còn thay đổi' }}</div>

    @if ($payout = \App\Filament\Support\StatementView::payout($statement))
        <h2>Chuyển cho chủ nhà</h2>
        <div>{{ $payout }}</div>
    @endif

    @foreach ($sections as $section)
        <h2>{{ $section['title'] }}</h2>
        <table>
            @foreach ($section['rows'] as [$name, $amount, $strong])
                <tr @class(['total' => $strong])><td>{{ $name }}</td><td>{{ $amount }}</td></tr>
            @endforeach
        </table>
    @endforeach

    @if ($entries->isNotEmpty())
        <h2>Chi tiết từng khoản</h2>
        <table>
            @foreach ($entries as $entry)
                <tr><td>{{ \App\Filament\Support\StatementView::line($entry) }}</td><td>{{ \App\Settlement\StatementService::money($entry->signed(), sign: true) }}</td></tr>
            @endforeach
        </table>
    @endif
</body>
</html>
