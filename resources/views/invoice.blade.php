<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $document->number }} · Munim360</title>
    <style>
        @page { margin: {{ $format === 'thermal' ? '4mm 3mm' : '16mm' }}; }
        * { box-sizing: border-box; }
        body { margin: 0 auto; padding: 20px; max-width: {{ $format === 'thermal' ? '80mm' : '210mm' }}; color: #17203b; font: {{ $format === 'thermal' ? '9px' : '12px' }} DejaVu Sans, sans-serif; }
        header { border-bottom: 2px solid #4f46e5; padding-bottom: 10px; margin-bottom: 14px; }
        h1, h2, p { margin: 0 0 5px; }
        h1 { font-size: {{ $format === 'thermal' ? '15px' : '23px' }}; }
        h2 { font-size: {{ $format === 'thermal' ? '11px' : '16px' }}; }
        .logo { max-width: 110px; max-height: 52px; margin-bottom: 8px; }
        .muted { color: #535d73; }
        .party { margin: 14px 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: {{ $format === 'thermal' ? '4px 1px' : '8px 4px' }}; text-align: left; border-bottom: 1px solid #e1e4ec; }
        th { background: #f1f2fa; }
        .num { text-align: right; white-space: nowrap; }
        .summary { margin: 14px 0 14px auto; width: {{ $format === 'thermal' ? '100%' : '45%' }}; }
        .summary td:first-child { font-weight: 700; }
        .total { background: #eeecff; }
        .print-controls { margin-bottom: 20px; }
        .print-controls button, .print-controls a { display: inline-block; background: #4f46e5; color: white; padding: 7px 10px; border: 0; border-radius: 5px; font: inherit; text-decoration: none; cursor: pointer; }
        @media print { .print-controls { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    @unless (request()->boolean('download'))
        <div class="print-controls"><button onclick="window.print()">Print</button> <a href="{{ route('invoices.print', [$document->id, $format, 'download' => 1]) }}">Download PDF</a></div>
    @endunless
    <header>
        @if ($logo)<img class="logo" src="{{ $logo }}" alt="Business logo">@endif
        <h1>{{ $document->business->business_name }}</h1>
        @if ($document->business->address)<p>{{ $document->business->address }}</p>@endif
        @if ($document->business->phone || $document->business->email)<p>{{ $document->business->phone }} {{ $document->business->email }}</p>@endif
        @if ($document->business->gstin)<p>GSTIN {{ $document->business->gstin }}</p>@endif
    </header>
    <h2>{{ $document->cancelled_at ? 'Cancelled invoice' : 'Invoice' }} {{ $document->number }}</h2><p class="muted">{{ \Carbon\Carbon::parse($document->date)->format('d F Y') }}</p>
    <div class="party"><strong>Billed to</strong><p>{{ $document->party?->name ?? 'Walk-in customer' }}</p>
        @if ($document->party?->address)<p>{{ $document->party->address }}</p>@endif
        @if ($document->party?->phone || $document->party?->email)<p>{{ $document->party->phone }} {{ $document->party->email }}</p>@endif
        @if ($document->party?->gstin)<p>GSTIN {{ $document->party->gstin }}</p>@endif
    </div>
    <table><thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Rate (₹)</th>@if($format === 'a4')<th class="num">Discount</th><th class="num">GST</th>@endif<th class="num">Amount (₹)</th></tr></thead>
    <tbody>@foreach ($document->items as $item)
        <tr><td>{{ $item->name }}<br><span class="muted">{{ $item->sku }}</span></td><td class="num">@qty($item->quantity) {{ $item->unit }}</td><td class="num">{{ \App\Services\Workspace::indian($item->unit_price) }}</td>
            @if($format === 'a4')<td class="num">@money($item->discount)</td><td class="num">@money($item->tax) ({{ $item->tax_rate / 100 }}%)</td>@endif
            <td class="num">{{ \App\Services\Workspace::indian($item->total) }}</td></tr>
    @endforeach</tbody></table>
    <table class="summary">
        <tr><td>Subtotal</td><td class="num">@money($document->subtotal)</td></tr>
        <tr><td>Discount</td><td class="num">@money(-$document->discount)</td></tr>
        <tr><td>GST</td><td class="num">@money($document->tax)</td></tr>
        <tr class="total"><td>Invoice total</td><td class="num">@money($document->total)</td></tr>
        @if ($document->credited)<tr><td>Returns</td><td class="num">@money($document->credited)</td></tr>@endif
        <tr><td>Amount paid</td><td class="num">@money($document->paid)</td></tr>
        <tr><td>Balance due</td><td class="num">@money($document->due)</td></tr>
    </table>
    @if ($document->business->invoice_note)<p class="muted">{{ $document->business->invoice_note }}</p>@endif
</body>
</html>
