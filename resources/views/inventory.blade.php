@extends('layout')
@section('title', 'Inventory')
@section('content')
<div class="page-head"><div><h1>Inventory</h1><p>Review stock levels and trace stock movements.</p></div>
    @can('admin')<div class="page-actions"><button class="button button-primary" type="button" @click="openDialog('stock-adjust')">@include('icon', ['name' => 'sliders-horizontal']) Adjust stock</button></div>@endcan
</div>
<section class="panel">
    <form action="{{ route('inventory') }}" class="filters">
        @include('search-field', ['placeholder' => 'Search products'])
        <select name="stock" aria-label="Stock status"><option value="">All stock levels</option>@foreach (['ok' => 'In stock', 'low' => 'Low stock', 'out' => 'Out of stock', 'attention' => 'Needs attention'] as $value => $label)<option value="{{ $value }}" @selected(request('stock') === $value)>{{ $label }}</option>@endforeach</select>
        <button class="button button-secondary">Filter</button>
    </form>
    <div class="table-wrap" tabindex="0" aria-label="Current inventory"><table class="data-table">
        <thead><tr><th>Product</th><th>SKU</th><th>Purchased</th><th>Sold</th><th>Available</th><th>Stock value</th><th>Status</th></tr></thead>
        <tbody>
        @forelse ($products as $product)
            <tr><td class="table-primary">{{ $product->name }}</td><td>{{ $product->sku }}</td><td>@qty($product->purchased)</td><td>@qty($product->sold)</td>
                <td class="table-primary">@qty($product->stock) {{ $product->unit }}</td><td>@money(\App\Services\Workspace::proportion($product->purchase_price, $product->stock, 1000))</td>
                <td>@include('status', ['status' => \App\Services\Workspace::stockStatus($product)])</td></tr>
        @empty <tr><td colspan="7">@include('empty', ['icon' => 'boxes', 'message' => 'No stock records found'])</td></tr> @endforelse
        </tbody>
    </table></div>
    {{ $products->links() }}
</section>
<section class="panel section-gap">
    <div class="panel-head"><div><h2>Stock history</h2><p>Purchases, sales, returns and adjustments</p></div>
        <form action="{{ route('inventory') }}" method="get"><input type="hidden" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}"><select name="product" aria-label="Filter movements by product" onchange="this.form.submit()"><option value="">All products</option>@foreach ($options as $option)<option value="{{ $option->id }}" @selected(request('product') == $option->id)>{{ $option->name }}</option>@endforeach</select></form>
    </div>
    <div class="table-wrap" tabindex="0" aria-label="Stock history"><table class="data-table"><thead><tr><th>Product</th><th>Movement</th><th>Change</th><th>Balance</th><th>Reference</th><th>Recorded</th></tr></thead><tbody>
        @forelse ($history as $row)
            <tr><td class="table-primary">{{ $row->name }}</td><td>{{ ucfirst($row->kind) }}</td><td>{{ $row->quantity > 0 ? '+' : '' }}@qty($row->quantity)</td><td>@qty($row->balance) {{ $row->unit }}</td><td title="{{ $row->notes }}">{{ $row->reference ?? $row->notes ?? '—' }}</td><td>{{ \Carbon\Carbon::parse($row->created_at)->format('d M, H:i') }}</td></tr>
        @empty <tr><td colspan="6">@include('empty', ['icon' => 'history', 'message' => 'No stock movements found'])</td></tr> @endforelse
    </tbody></table></div>{{ $history->links() }}
</section>
@can('admin')
    @push('dialogs')
        <dialog class="drawer" id="stock-adjust"><div class="drawer-inner">
            @include('drawer-head', ['heading' => 'Adjust stock'])
            <form method="post" action="{{ route('inventory.adjust') }}" class="form-stack">@csrf
                <label>Product<select name="product_id" required><option value="">Select a product</option>@foreach ($options as $option)<option value="{{ $option->id }}">{{ $option->name }} ({{ $option->sku }})</option>@endforeach</select></label>
                <label>Movement<select name="kind"><option value="inward">Stock inward</option><option value="outward">Stock outward</option><option value="adjustment">Signed adjustment</option></select></label>
                <label>Quantity<input type="number" name="quantity" step=".001" required></label>
                <label>Reason<textarea name="notes" rows="3" maxlength="1000" required></textarea></label>
                <button class="button button-primary">Record adjustment</button>
            </form>
        </div></dialog>
    @endpush
@endcan
@endsection
