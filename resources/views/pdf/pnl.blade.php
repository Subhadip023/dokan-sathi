<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Profit &amp; Loss - {{ $dokan?->name }}</title>
    @php
        $inr = fn ($n) => ((float) $n < 0 ? '-' : '') . '&#8377; ' . number_format(abs((float) $n), 2);
        $chg = function ($c, $costLike = false) {
            if ($c === null) return '<span class="muted">–</span>';
            $good = $c == 0 ? null : ($costLike ? $c < 0 : $c > 0);
            $cls = $good === null ? 'muted' : ($good ? 'good' : 'bad');
            return '<span class="' . $cls . '">' . ($c > 0 ? '+' : '') . $c . '%</span>';
        };
        $s = $summary;
        $prev = $comparison['summary'];
        $ch = $comparison['changes'];
    @endphp
    <style>
        @page { margin: 26px 28px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1e293b; margin: 0; line-height: 1.4; }
        h1 { font-size: 18px; margin: 0; text-transform: uppercase; }
        h2 { font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #cbd5e1; }
        .header { border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 10px; }
        .meta { color: #475569; font-size: 9px; }
        table { width: 100%; border-collapse: collapse; }
        tr { page-break-inside: avoid; }
        th, td { padding: 4px 6px; border-bottom: 1px solid #e2e8f0; }
        th { background: #f1f5f9; text-align: left; font-size: 9px; text-transform: uppercase; }
        .r { text-align: right; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; }
        .total td { font-weight: bold; background: #f8fafc; border-top: 1.5px solid #334155; }
        .good { color: #047857; }
        .bad { color: #b91c1c; }
        .muted { color: #94a3b8; }
        .indent { padding-left: 18px; }
        .small { font-size: 8px; }
        .monthly th, .monthly td { padding: 3px 3px; font-size: 7.5px; }
        .footer { margin-top: 18px; font-size: 8px; color: #64748b; border-top: 1px solid #cbd5e1; padding-top: 6px; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td style="border:none; padding:0;">
                    <h1>{{ $dokan?->name ?? 'Dokan' }}</h1>
                    <div class="meta">
                        @if($dokan?->location) {{ $dokan->location }}<br>@endif
                        @if($dokan?->phone) Phone: {{ $dokan->phone }} @endif
                        @if($dokan?->email) &nbsp; Email: {{ $dokan->email }} @endif
                    </div>
                </td>
                <td class="r" style="border:none; padding:0; vertical-align:top;">
                    <strong style="font-size:13px;">PROFIT &amp; LOSS STATEMENT</strong><br>
                    <span class="meta">
                        Period: {{ \Carbon\Carbon::parse($filters['start_date'])->format('d M Y') }}
                        to {{ \Carbon\Carbon::parse($filters['end_date'])->format('d M Y') }}
                    </span>
                </td>
            </tr>
        </table>
    </div>

    <h2>Income Statement</h2>
    <table>
        <tr><th>Line Item</th><th class="r">This Period</th><th class="r">Previous Period</th><th class="r">Change</th></tr>
        <tr><td>Sales Revenue</td><td class="r mono">{!! $inr($s['totalRevenue']) !!}</td><td class="r mono">{!! $inr($prev['totalRevenue']) !!}</td><td class="r">{!! $chg($ch['totalRevenue']) !!}</td></tr>
        <tr><td class="indent">Less: Cost of Goods Sold</td><td class="r mono">({!! $inr($s['totalCogs']) !!})</td><td class="r mono">({!! $inr($prev['totalCogs']) !!})</td><td class="r">{!! $chg($ch['totalCogs'], true) !!}</td></tr>
        <tr class="total"><td>Gross Profit <span class="small">({{ $s['grossMargin'] }}%)</span></td><td class="r mono">{!! $inr($s['grossProfit']) !!}</td><td class="r mono">{!! $inr($prev['grossProfit']) !!}</td><td class="r">{!! $chg($ch['grossProfit']) !!}</td></tr>
        <tr><td class="indent">Less: Overhead &amp; Operating Costs</td><td class="r mono">({!! $inr($s['totalOverhead']) !!})</td><td class="r mono">({!! $inr($prev['totalOverhead']) !!})</td><td class="r">{!! $chg($ch['totalOverhead'], true) !!}</td></tr>
        <tr><td class="indent">Less: Damaged, Expired &amp; Lost Stock</td><td class="r mono">({!! $inr($s['damagedStockLoss']) !!})</td><td class="r mono">({!! $inr($prev['damagedStockLoss']) !!})</td><td class="r">{!! $chg($ch['damagedStockLoss'], true) !!}</td></tr>
        <tr class="total"><td>NET PROFIT / (LOSS) <span class="small">({{ $s['netMargin'] }}%)</span></td>
            <td class="r mono {{ $s['netProfit'] >= 0 ? 'good' : 'bad' }}">{!! $inr($s['netProfit']) !!}</td>
            <td class="r mono">{!! $inr($prev['netProfit']) !!}</td><td class="r">{!! $chg($ch['netProfit']) !!}</td></tr>
    </table>
    <div class="meta small" style="margin-top:3px;">
        Previous period: {{ \Carbon\Carbon::parse($comparison['start_date'])->format('d M Y') }} to {{ \Carbon\Carbon::parse($comparison['end_date'])->format('d M Y') }}
    </div>

    <h2>Cash Position (sales of this period)</h2>
    <table>
        <tr><td>Collected from customers</td><td class="r mono">{!! $inr($s['collected']) !!}</td><td class="r">{{ $s['collectedPercent'] }}% of sales</td></tr>
        <tr><td>Still due from customers</td><td class="r mono bad">{!! $inr($s['due']) !!}</td><td></td></tr>
        <tr class="total"><td>Net profit if dues are never collected</td><td class="r mono">{!! $inr($s['cashNetProfit']) !!}</td><td></td></tr>
    </table>

    <h2>Month by Month (12 months)</h2>
    <table class="monthly">
        <tr>
            <th></th>
            @foreach($monthly as $m)<th class="r">{{ $m['label'] }}</th>@endforeach
            <th class="r">Total</th>
        </tr>
        @foreach(['Revenue' => 'totalRevenue', 'Gross Profit' => 'grossProfit', 'Overheads' => 'totalOverhead', 'Net Profit' => 'netProfit', 'Due' => 'due'] as $label => $key)
            <tr @if($key === 'netProfit') class="total" @endif>
                <td>{{ $label }}</td>
                @foreach($monthly as $m)
                    <td class="r mono {{ $key === 'netProfit' ? ($m[$key] >= 0 ? 'good' : 'bad') : '' }}">{{ $m[$key] == 0 ? '–' : number_format($m[$key], 0) }}</td>
                @endforeach
                <td class="r mono">{{ number_format(collect($monthly)->sum($key), 0) }}</td>
            </tr>
        @endforeach
    </table>
    <div class="meta small" style="margin-top:3px;">Amounts in &#8377;, rounded to the nearest rupee.</div>

    @if(count($productPerformance))
        <h2>Product Profitability</h2>
        <table>
            <tr><th>#</th><th>Product</th><th class="r">Qty Sold</th><th class="r">Revenue</th><th class="r">Cost</th><th class="r">Profit</th><th class="r">Margin</th></tr>
            @foreach($productPerformance as $i => $p)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>
                        {{ $p['product_name'] }}
                        <div class="small" style="color: #475569;">
                            @if($p['size'])<strong>Size: {{ $p['size'] }}</strong> &middot; @endif{{ \App\Models\Product::unitIsLoose($p['unit']) ? 'Loose ('.$p['unit'].')' : 'Pack of '.$p['packet_size'].' pcs' }}
                            @if($p['product_description'])<br>{{ $p['product_description'] }}@endif
                        </div>
                    </td>
                    <td class="r mono">{{ rtrim(rtrim(number_format($p['packets_sold'], 3, '.', ''), '0'), '.') }}</td>
                    <td class="r mono">{{ number_format($p['revenue'], 2) }}</td>
                    <td class="r mono">{{ number_format($p['cost'], 2) }}</td>
                    <td class="r mono">{{ number_format($p['profit'], 2) }}</td>
                    <td class="r {{ $p['margin'] >= 0 ? 'good' : 'bad' }}">{{ $p['margin'] }}%</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if(count($overheadCosts))
        <h2>Overhead Costs</h2>
        <table>
            <tr><th>Date</th><th>Description</th><th class="r">Amount</th></tr>
            @foreach($overheadCosts as $cost)
                <tr><td>{{ \Carbon\Carbon::parse($cost->cost_date)->format('d M Y') }}</td><td>{{ $cost->description }}</td><td class="r mono">{{ number_format($cost->amount, 2) }}</td></tr>
            @endforeach
            <tr class="total"><td colspan="2">Total</td><td class="r mono">{!! $inr($s['totalOverhead']) !!}</td></tr>
        </table>
    @endif

    <div class="footer">
        Generated by Dokan Sathi on {{ $generatedAt }}. Figures are from the shop's own records and are not audited.
    </div>
</body>
</html>
