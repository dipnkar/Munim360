@extends('layout')
@section('title', 'Products')
@section('content')
<div class="page-head">
    <div><h1>Products</h1><p>Manage your catalogue, pricing and stock thresholds.</p></div>
    <div class="page-actions">
        <a class="button button-secondary" href="{{ route('products.export', request()->only('q', 'category', 'stock')) }}">@include('icon', ['name' => 'download']) Export</a>
        @can('admin')
            <button class="button button-secondary" type="button" @click="openDialog('product-import')">@include('icon', ['name' => 'upload']) Import</button>
            <button class="button button-primary" type="button" @click="openDialog('product-new')">@include('icon', ['name' => 'plus']) Add product</button>
        @endcan
    </div>
</div>
<section class="panel">
    <form action="{{ route('products') }}" class="filters">
        @include('search-field', ['placeholder' => 'Search name, SKU or barcode'])
        <select name="category" aria-label="Category"><option value="">All categories</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>@endforeach</select>
        <select name="stock" aria-label="Stock status"><option value="">All stock levels</option>@foreach (['ok' => 'In stock', 'low' => 'Low stock', 'out' => 'Out of stock'] as $value => $label)<option value="{{ $value }}" @selected(request('stock') === $value)>{{ $label }}</option>@endforeach</select>
        <button class="button button-secondary">Filter</button>
        @can('admin')<button type="button" class="button button-quiet" @click="openDialog('category-new')">Add category</button>@endcan
    </form>
    <div class="table-wrap" tabindex="0" aria-label="Product catalogue"><table class="data-table">
        <thead><tr><th>Product</th><th>Category</th><th>Cost</th><th>Selling price</th><th>Available</th><th>Status</th>@can('admin')<th><span class="sr-only">Edit</span></th>@endcan</tr></thead>
        <tbody>
        @forelse ($products as $product)
            <tr>
                <td><div class="inline-item"><span class="item-glyph">
                    @if ($product->image)<img src="{{ route('products.image', $product->id) }}" loading="lazy" alt="">@else @include('icon', ['name' => 'package']) @endif
                </span><span><strong class="table-primary">{{ $product->name }}</strong><small>{{ $product->sku }}</small></span></div></td>
                <td>{{ $product->category ?? 'Uncategorised' }}</td><td>@money($product->purchase_price)</td><td class="table-primary">@money($product->selling_price)</td>
                <td>@qty($product->stock) {{ $product->unit }}</td><td>@include('status', ['status' => $product->active ? \App\Services\Workspace::stockStatus($product) : 'Inactive'])</td>
                @can('admin')<td><button type="button" class="icon-button" @click="openDialog('product-{{ $product->id }}')" aria-label="Edit {{ $product->name }}">@include('icon', ['name' => 'pencil'])</button></td>@endcan
            </tr>
        @empty
            <tr><td colspan="7">@include('empty', ['icon' => 'package', 'message' => 'No products found', 'detail' => request('q') ? 'Try another search.' : 'Add a product to start tracking stock.'])</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $products->links() }}
</section>
@can('admin')
    @push('dialogs')
        @include('product-form', ['product' => null])
        @foreach ($products as $product) @include('product-form', ['product' => $product]) @endforeach
        <dialog class="modal" id="product-import"><div class="modal-content">
            @include('drawer-head', ['heading' => 'Import products'])
            <p class="muted">Use the Excel template to add up to 1,000 new products. Each SKU must be unique.</p>
            <a class="button button-quiet" href="{{ route('products.export', ['template' => 1]) }}">@include('icon', ['name' => 'download']) Download template</a>
            <form method="post" action="{{ route('products.import') }}" enctype="multipart/form-data" class="form-stack">@csrf
                <label>Excel workbook<input type="file" name="file" accept=".xlsx" required></label><button class="button button-primary">Import products</button>
            </form>
        </div></dialog>
        <dialog class="modal" id="category-new"><div class="modal-content">
            @include('drawer-head', ['heading' => 'Add category'])
            <form method="post" action="{{ route('categories.store') }}" class="form-stack">@csrf
                <label>Category name<input name="name" maxlength="120" required></label><button class="button button-primary">Save category</button>
            </form>
        </div></dialog>
    @endpush
@endcan
@endsection
