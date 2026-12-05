<dialog class="drawer" id="product-{{ $product->id ?? 'new' }}">
    <div class="drawer-inner">
        @include('drawer-head', ['heading' => $product ? 'Edit product' : 'Add product'])
        <form method="post" action="{{ route('products.save', $product?->id) }}" enctype="multipart/form-data" class="form-stack">@csrf
            <label>Product name<input name="name" maxlength="160" value="{{ $product->name ?? '' }}" required></label>
            <div class="form-grid">
                <label>Category<select name="category_id"><option value="">Uncategorised</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected(($product->category_id ?? null) == $category->id)>{{ $category->name }}</option>@endforeach</select></label>
                <label>Unit<input name="unit" maxlength="24" placeholder="pcs, kg, litre" value="{{ $product->unit ?? 'pcs' }}" required></label>
                <label>SKU<input name="sku" maxlength="100" value="{{ $product->sku ?? '' }}" required></label>
                <label>Barcode<input name="barcode" maxlength="100" value="{{ $product->barcode ?? '' }}"></label>
                <label>Purchase price (₹)<input type="number" name="purchase_price" min="0" max="1000000" step=".01" value="{{ $product ? $product->purchase_price / 100 : '' }}" required></label>
                <label>Selling price (₹)<input type="number" name="selling_price" min="0" max="1000000" step=".01" value="{{ $product ? $product->selling_price / 100 : '' }}" required></label>
                <label>GST (%)<input type="number" name="tax_rate" min="0" max="100" step=".01" value="{{ ($product->tax_rate ?? $defaultTax) / 100 }}" required></label>
                <label>Low-stock threshold<input type="number" name="minimum_stock" min="0" step=".001" value="{{ $product ? \App\Services\Workspace::quantity($product->minimum_stock) : 5 }}" required></label>
                @unless ($product)<label>Opening stock<input type="number" name="opening_stock" min="0" step=".001" value="0"></label>@endunless
                <label>Status<select name="active"><option value="1">Active</option><option value="0" @selected($product && !$product->active)>Inactive</option></select></label>
            </div>
            <label>Product image<input type="file" name="image" accept="image/png,image/jpeg,image/webp"></label>
            <div class="form-actions"><button type="button" class="button button-secondary" @click="$el.closest('dialog').close()">Cancel</button><button class="button button-primary">Save product</button></div>
        </form>
    </div>
</dialog>
