@extends('layout')
@section('title', 'Reports')
@section('content')
<div class="page-head"><div><h1>Reports</h1><p>Review sales, purchases, inventory value and profitability.</p></div></div>
<section class="panel report-filters">
    <form class="filters">
        <label>From <input name="from" type="date" value="{{ $start->toDateString() }}"></label><label>To <input name="to" type="date" value="{{ $end->toDateString() }}"></label>
        <button class="button button-secondary">@include('icon', ['name' => 'calendar-days']) Apply dates</button>
    </form>
</section>
<div class="metrics section-gap">
    @foreach ([
        ['Sales', 'banknote', 'violet', $totals['sales']],
        ['Purchases', 'shopping-cart', 'blue', $totals['purchases']],
        ['Gross profit', 'trending-up', 'green', $totals['profit']],
        ['Expenses', 'wallet', 'amber', $totals['expenses']],
        ['Net profit', 'chart-no-axes-combined', 'green', $totals['net']],
        ['Stock value today', 'boxes', 'violet', $stock->value]
    ] as [$label, $icon, $tone, $value])
        <article class="panel metric"><div class="metric-top"><span class="metric-icon {{ $tone }}">@include('icon', ['name' => $icon])</span></div><p>{{ $label }}</p><strong>@money($value)</strong></article>
    @endforeach
</div>
<div class="dashboard-grid">
    <section class="panel"><div class="panel-head"><div><h2>Sales and purchases</h2><p>Totals after returns, including GST</p></div><div class="legend"><span><i></i> Sales</span><span><i></i> Purchases</span></div></div>
        @include('chart')
    </section>
    <section class="panel"><div class="panel-head"><div><h2>Expenses by category</h2><p>{{ $start->format('d M Y') }} to {{ $end->format('d M Y') }}</p></div></div>
        @forelse ($expenses as $expense)<div class="simple-row"><span>{{ $expense->name }}</span><strong>@money($expense->total)</strong></div>
        @empty @include('empty', ['icon' => 'wallet', 'message' => 'No expenses in this period']) @endforelse
    </section>
</div>
@endsection
