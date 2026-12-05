@extends('layout')
@section('title', $sale ? 'New sale' : 'Record purchase')
@section('content')
<div class="page-head billing-head">
    <div><a href="{{ route($table) }}" class="back-link">@include('icon', ['name' => 'chevron-left']) {{ ucfirst($table) }}</a><h1>@yield('title')</h1><p>{{ $sale ? 'Add products and take payment in a single screen.' : 'Add the items on your supplier bill to receive stock.' }}</p></div>
</div>
<form method="post" action="{{ route($table.'.store') }}" class="billing-grid" x-data="billing" data-products="{{ json_encode($products, JSON_THROW_ON_ERROR) }}" data-sale="{{ $sale ? '1' : '0' }}" @submit.prevent="submit($el)" @keydown.f2.window.prevent="$refs.productSearch.focus()" @keydown.f9.window.prevent="$el.requestSubmit()">
    @csrf
    <input type="hidden" name="request_id" value="{{ $key }}">
    <section class="panel catalogue-panel">
        <div class="panel-head"><div><h2>Product catalogue</h2><p>Search by name, SKU or barcode</p></div><kbd class="keyboard-hint">F2</kbd></div>
        <div class="catalogue-filters">
            <label class="search-field">@include('icon', ['name' => 'search'])<input x-ref="productSearch" type="search" x-model="search" @keydown.enter.prevent="scan" placeholder="Find a product…" aria-label="Find a product"></label>
            @if ($categories->isNotEmpty())
                <select x-model="category" aria-label="Category"><option value="">All categories</option>@foreach ($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select>
            @endif
        </div>
        <div class="catalogue-grid">
            <template x-for="product in results" :key="product.id">
                <button class="catalogue-card" type="button" @click="add(product)" :disabled="sale && Number(product.stock) === 0">
                    <span class="catalogue-art" :class="'art-' + (product.id % 5)">
                        <template x-if="product.image"><img :src="product.image" loading="lazy" alt=""></template>
                        <template x-if="!product.image"><span>@include('icon', ['name' => 'package'])</span></template>
                        <span class="catalogue-plus">@include('icon', ['name' => 'plus'])</span>
                    </span>
                    <span class="catalogue-name" x-text="product.name"></span>
                    <span class="catalogue-meta"><strong x-text="money(sale ? product.selling_price : product.purchase_price)"></strong><small x-text="quantity(product.stock) + ' in stock'"></small></span>
                </button>
            </template>
        </div>
        <div x-show="results.length === 0" x-cloak>@include('empty', ['icon' => 'search', 'message' => 'No matching products'])</div>
        <noscript><p class="muted">Enable JavaScript to use the billing screen.</p></noscript>
    </section>
    <section class="panel bill-panel" id="bill">
        <div class="panel-head"><div><h2>{{ $sale ? 'Current bill' : 'Purchase bill' }}</h2><p><span x-text="cart.length">0</span> <span x-text="cart.length === 1 ? 'item' : 'items'">items</span></p></div>
            <button type="button" class="icon-button" @click="openDialog('clear-bill')" :disabled="!cart.length" aria-label="Clear current bill" title="Clear current bill">@include('icon', ['name' => 'trash-2'])</button>
        </div>
        <div class="bill-body form-stack">
            <label>{{ $sale ? 'Customer' : 'Supplier' }}<select name="{{ $sale ? 'customer_id' : 'supplier_id' }}" @required(!$sale)><option value="">{{ $sale ? 'Walk-in customer' : 'Select supplier' }}</option>@foreach ($parties as $party)<option value="{{ $party->id }}">{{ $party->name }}</option>@endforeach</select></label>
            @unless ($sale)
                <div class="form-grid"><label>Bill date<input type="date" name="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label><label>Supplier reference<input name="reference" maxlength="100" placeholder="Optional"></label></div>
            @else
                <input type="hidden" name="date" value="{{ today()->toDateString() }}">
            @endunless
            <div class="cart-lines">
                <div class="cart-empty" x-show="!cart.length">@include('icon', ['name' => 'shopping-bag']) <p>Select a product to start your bill.</p></div>
                <template x-for="(line, index) in cart" :key="line.product.id">
                    <div class="cart-line">
                        <input type="hidden" :name="'items[' + index + '][product_id]'" :value="line.product.id">
                        <div class="cart-name"><strong x-text="line.product.name"></strong><small x-text="line.product.sku"></small></div>
                        <button type="button" class="icon-button cart-remove" @click="cart.splice(index, 1)" :aria-label="'Remove ' + line.product.name">@include('icon', ['name' => 'x'])</button>
                        <div class="cart-quantity">
                            <button type="button" @click="change(line, -1)" :aria-label="'Decrease quantity for ' + line.product.name">@include('icon', ['name' => 'minus'])</button>
                            <input type="number" step=".001" min=".001" :max="sale ? line.product.stock / 1000 : 1000000" x-model.number="line.quantity" :name="'items[' + index + '][quantity]'" :aria-label="'Quantity for ' + line.product.name" required>
                            <button type="button" @click="change(line, 1)" :aria-label="'Increase quantity for ' + line.product.name">@include('icon', ['name' => 'plus'])</button>
                        </div>
                        <div class="cart-price">
                            @if ($sale)<small x-text="money(line.product.selling_price) + ' / ' + line.product.unit"></small>
                            @else<input class="cost-input" :name="'items[' + index + '][unit_price]'" type="number" min="0" max="1000000" step=".01" x-model.number="line.price" :aria-label="'Unit cost for ' + line.product.name" required>@endif
                            <strong x-text="money(lineSubtotal(line))"></strong>
                        </div>
                    </div>
                </template>
            </div>
            <div class="form-grid">
                <label>Discount (₹)<input name="discount" type="number" min="0" step=".01" placeholder="0.00" x-model.number="discount"></label>
                <label>GST override (%)<input name="tax_override" type="number" min="0" max="100" step=".01" placeholder="Product rates" x-model.number="taxOverride"></label>
            </div>
            <dl class="bill-totals">
                <div><dt>Subtotal</dt><dd x-text="money(subtotal)">₹0.00</dd></div>
                <div><dt>Discount</dt><dd x-text="money(-validDiscount)">₹0.00</dd></div>
                <div><dt>GST</dt><dd x-text="money(tax)">₹0.00</dd></div>
                <div class="bill-total"><dt>Total amount</dt><dd x-text="money(total)">₹0.00</dd></div>
            </dl>
            <fieldset class="payment-methods">
                <legend>Payment method</legend>
                <div>@foreach (\App\Services\Workspace::MODES as $mode => $label)
                    <label><input type="radio" name="mode" value="{{ $mode }}" x-model="mode" @checked($mode === 'cash')><span>{{ $label }}</span></label>
                @endforeach</div>
            </fieldset>
            <label x-show="mode !== 'credit'">Amount paid (₹)<input type="number" name="paid" x-model.number="paid" :disabled="mode === 'credit'" :placeholder="(total / 100).toFixed(2)" min="0" :max="total / 100" step=".01"></label>
            <p class="due-line" x-cloak x-show="due > 0">Balance due <strong x-text="money(due)"></strong></p>
            <p class="error-text" role="alert" x-show="error" x-cloak x-text="error"></p>
            <button class="button button-primary bill-submit" :disabled="busy || !cart.length || !online">
                @include('icon', ['name' => 'receipt-text']) <span x-text="busy ? 'Saving…' : '{{ $sale ? 'Generate invoice' : 'Record purchase' }}'">{{ $sale ? 'Generate invoice' : 'Record purchase' }}</span><kbd class="keyboard-hint">F9</kbd>
            </button>
            <p class="error-text" x-show="!online" x-cloak>A connection is required to save the bill.</p>
        </div>
    </section>
    <a class="mobile-bill button button-primary" href="#bill" x-show="cart.length" x-cloak>@include('icon', ['name' => 'shopping-bag']) View bill <span x-text="money(total)"></span></a>
    <dialog class="modal" id="clear-bill"><div class="modal-content">
        @include('drawer-head', ['heading' => 'Clear this bill?'])
        <p class="muted">This will remove the selected products and reset the bill totals.</p>
        <div class="form-actions"><button type="button" class="button button-secondary" @click="$el.closest('dialog').close()">Keep bill</button><button type="button" class="button button-danger" @click="clear(); $el.closest('dialog').close()">Clear bill</button></div>
    </div></dialog>
</form>
@endsection
