<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Expense report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        .muted { color: #6b7280; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #3730a3; color: #ffffff; text-align: left; padding: 6px 5px; font-size: 9px; }
        td { padding: 5px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .num { text-align: right; }
        tr.total td { font-weight: bold; background: #f3f4f6; border-top: 2px solid #9ca3af; }
    </style>
</head>
<body>
    <h1>Expense report{{ $company ? ' - '.$company : '' }}</h1>
    <div class="muted">
        Generated {{ $generated }}@if ($filters) &nbsp;|&nbsp; {{ $filters }}@endif
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Employee</th>
                <th>Category</th>
                <th>Title</th>
                <th>Expense date</th>
                <th>Status</th>
                <th class="num">Claimed</th>
                <th class="num">Approved</th>
                <th>Paid on</th>
                <th>Method</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($claims as $c)
                <tr>
                    <td>{{ $c['id'] }}</td>
                    <td>{{ $c['employee'] }}</td>
                    <td>{{ $c['category'] ?: '-' }}</td>
                    <td>{{ $c['title'] }}</td>
                    <td>{{ $c['date'] }}</td>
                    <td>{{ $c['status'] }}</td>
                    <td class="num">{{ $c['claimed'] }}</td>
                    <td class="num">{{ $c['approved'] }}</td>
                    <td>{{ $c['paid_on'] }}</td>
                    <td>{{ $c['method'] }}</td>
                </tr>
            @empty
                <tr><td colspan="10">No claims match these filters.</td></tr>
            @endforelse
            <tr class="total">
                <td colspan="6">Total</td>
                <td class="num">{{ $total_claimed }}</td>
                <td class="num">{{ $total_payable }}</td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>
</body>
</html>
