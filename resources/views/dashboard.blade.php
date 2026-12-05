@extends('layout')
@section('title', 'Overview')
@section('content')
    <div class="page-head dashboard-head">
        <div><div class="date-line">@include('icon', ['name' => 'calendar-days']) {{ now()->format('l, d F Y') }}</div><h1>Business overview</h1><p>Here’s what’s happening with your inventory and sales.</p></div>
        <div class="page-actions">
            <form action="{{ route('dashboard') }}" method="get" class="date-filter">
                @include('icon', ['name' => 'calendar-days'])
                <select name="days" aria-label="Dashboard date range" onchange="this.form.submit()">
                    @foreach ([7, 30, 90] as $days)<option value="{{ $days }}" @selected($range === $days)>Last {{ $days }} days</option>@endforeach
                </select>
            </form>
            <a href="{{ route('sales.create') }}" class="button button-primary">@include('icon', ['name' => 'plus']) New sale</a>
        </div>
    </div>
    <div class="metrics">
        @foreach ([
            ['Total sales', 'banknote', 'violet', $totals['sales'], $prior['sales'], 'sales'],
            ['Purchases', 'shopping-cart', 'blue', $totals['purchases'], $prior['purchases'], 'purchases'],
            ['Stock value', 'layers', 'amber', $stockValue, null, 'inventory'],
            ['Gross profit', 'trending-up', 'green', $totals['profit'], $prior['profit'], 'reports']
        ] as [$label, $icon, $tone, $value, $previous, $target])
            <article class="panel metric">
                <div class="metric-top"><span class="metric-icon {{ $tone }}">@include('icon', ['name' => $icon])</span><a class="metric-link" href="{{ route($target) }}" aria-label="View {{ strtolower($label) }}" title="View {{ strtolower($label) }}">@include('icon', ['name' => 'arrow-up-right'])</a></div>
                <p>{{ $label }}</p><strong>@money($value)</strong>
                <div class="metric-foot">
                    @if ($previous === null)
                        <span>Current inventory at cost</span>
                    @elseif ($previous > 0)
                        @php($change = round(($value - $previous) / $previous * 100, 1))
                        <span class="change {{ $change < 0 ? 'change-down' : '' }}">{{ $change > 0 ? '+' : '' }}{{ $change }}%</span><span>vs. previous period</span>
                    @else
                        <span>Last {{ $range }} days</span>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
    <div class="dashboard-grid">
        <section class="panel chart-panel">
            <div class="panel-head"><div><h2>Sales overview</h2><p>Sales and purchases over time</p></div><div class="legend"><span><i></i> Sales</span><span><i></i> Purchases</span></div></div>
            @include('chart', ['chart' => $chart])
        </section>
        <section class="panel stock-panel">
            <div class="panel-head"><div><h2>Stock alerts</h2><p>{{ $lowCount ? $lowCount.' '.Str::plural('product', $lowCount).' need attention' : 'Stock is above alert levels' }}</p></div><span class="metric-icon amber">@include('icon', ['name' => 'triangle-alert'])</span></div>
            @forelse ($lowStock as $product)
                <a class="stock-row" href="{{ route('inventory', ['product' => $product->id, 'q' => $product->sku]) }}">
                    <span class="item-glyph">@include('icon', ['name' => 'package'])</span><span class="stock-name"><strong>{{ $product->name }}</strong><small>{{ $product->sku }}</small></span>
                    <span class="badge {{ $product->stock ? 'badge-warn' : 'badge-danger' }}">{{ $product->stock ? \App\Services\Workspace::quantity($product->stock).' left' : 'Out' }}</span>
                </a>
            @empty
                <div class="stock-empty"><span class="item-glyph">@include('icon', ['name' => 'package-check'])</span><p>No low-stock products</p></div>
            @endforelse
            <a class="panel-link" href="{{ route('inventory') }}">View inventory @include('icon', ['name' => 'chevron-right'])</a>
        </section>
    </div>
    <section class="panel recent-panel">
        <div class="panel-head"><div><h2>Recent transactions</h2><p>Latest sales and invoice payments</p></div><a class="button button-secondary button-small" href="{{ route('invoices') }}">All invoices</a></div>
        @include('document-table', ['documents' => $recent, 'table' => 'sales'])
    </section>
@endsection
