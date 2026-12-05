@extends('layout')
@section('title', $document->number)
@section('content')
@php
    $sale = $table === 'sales';
    $returnable = !$document->cancelled_at && $document->items->contains(fn ($item) => $item->quantity > ($document->returnedItems->get($item->id)->quantity ?? 0));
@endphp
<div class="page-head">
    <div><a href="{{ route($sale ? 'invoices' : 'purchases') }}" class="back-link">@include('icon', ['name' => 'chevron-left']) {{ $sale ? 'Invoices' : 'Purchases' }}</a>
        <h1>{{ $document->number }}</h1><p>{{ \Carbon\Carbon::parse($document->date)->format('d F Y') }} · {{ $document->party?->name ?? 'Walk-in customer' }}</p></div>
    <div class="page-actions">
        @if ($sale)
            <a class="button button-secondary" href="{{ route('invoices.print', [$document->id, 'a4']) }}" target="_blank" rel="noopener">@include('icon', ['name' => 'printer']) Print</a>
            <a class="button button-secondary" href="{{ route('invoices.print', [$document->id, 'a4', 'download' => 1]) }}">@include('icon', ['name' => 'download']) PDF</a>
            <button type="button" class="button button-primary" data-file="{{ route('invoices.print', [$document->id, 'a4', 'download' => 1]) }}" data-name="{{ $document->number }}.pdf" @click="shareInvoice($el)">@include('icon', ['name' => 'share-2']) Share invoice</button>
        @endif
    </div>
</div>
<div class="detail-grid">
    <section class="panel">
        <div class="panel-head"><div><h2>{{ $sale ? 'Invoice items' : 'Purchased items' }}</h2><p>{{ $document->items->count() }} {{ Str::plural('product', $document->items->count()) }}@if($document->reference) · {{ $document->reference }}@endif</p></div></div>
        <div class="table-wrap" tabindex="0" aria-label="Document items"><table class="data-table">
            <thead><tr><th>Product</th><th>Quantity</th><th>Rate</th><th>Discount</th><th>GST</th><th>Total</th></tr></thead>
            <tbody>@foreach ($document->items as $item)
                <tr><td class="table-primary">{{ $item->name }}<small>{{ $item->sku }}</small></td><td>@qty($item->quantity) {{ $item->unit }}</td>
                    <td>@money($item->unit_price)</td><td>@money($item->discount)</td><td>@money($item->tax) ({{ $item->tax_rate / 100 }}%)</td><td class="table-primary">@money($item->total)</td></tr>
            @endforeach</tbody>
        </table></div>
        @if ($document->notes)<p class="padded muted">{{ $document->notes }}</p>@endif
    </section>
    <section class="panel detail-summary">
        <div class="panel-head"><h2>Summary</h2>@include('status', ['status' => \App\Http\Controllers\DocumentsController::status($document)])</div>
        <div class="padded form-stack">
            <dl class="bill-totals"><div><dt>Subtotal</dt><dd>@money($document->subtotal)</dd></div><div><dt>Discount</dt><dd>@money(-$document->discount)</dd></div>
                <div><dt>GST</dt><dd>@money($document->tax)</dd></div><div class="bill-total"><dt>Total</dt><dd>@money($document->total)</dd></div>
                @if ($document->credited)<div><dt>Returns</dt><dd>@money(-$document->credited)</dd></div>@endif
                <div><dt>Paid</dt><dd>@money($document->paid)</dd></div><div><dt>Balance due</dt><dd>@money($document->due)</dd></div>
            </dl>
            @if ($document->due > 0)<button type="button" class="button button-primary" @click="openDialog('add-payment')">Record payment</button>@endif
            @if ($returnable)<button type="button" class="button button-secondary" @click="openDialog('record-return')">Record return</button>@endif
            @if ($sale)<a class="button button-secondary" href="{{ route('invoices.print', [$document->id, 'thermal']) }}" target="_blank" rel="noopener">@include('icon', ['name' => 'printer']) Thermal print</a>@endif
            @can('admin')
                @if (!$document->cancelled_at && !$document->paid && $document->returns->isEmpty())
                    <button type="button" class="button button-quiet danger-text" @click="openDialog('cancel-document')">Cancel {{ $sale ? 'invoice' : 'purchase' }}</button>
                @endif
            @endcan
        </div>
    </section>
</div>
<div class="detail-grid section-gap">
    <section class="panel"><div class="panel-head"><h2>Payments</h2></div>
        <div class="table-wrap" tabindex="0" aria-label="Payment history"><table class="data-table"><thead><tr><th>Date</th><th>Method</th><th>Amount</th></tr></thead><tbody>
            @forelse ($document->payments as $payment)<tr><td>{{ $payment->date }}</td><td>{{ \App\Services\Workspace::MODES[$payment->mode] }}{{ $payment->amount < 0 ? ' refund' : '' }}</td><td>@money($payment->amount)</td></tr>
            @empty <tr><td colspan="3">@include('empty', ['icon' => 'banknote', 'message' => 'No payments recorded'])</td></tr> @endforelse
        </tbody></table></div>
    </section>
    <section class="panel"><div class="panel-head"><h2>Returns</h2></div>
        @forelse ($document->returns as $return)<div class="simple-row"><div><strong>{{ $return->date }}</strong><small>{{ $return->notes }}</small></div><strong>@money($return->total)</strong></div>
        @empty @include('empty', ['icon' => 'rotate-ccw', 'message' => 'No returns recorded']) @endforelse
    </section>
</div>
@push('dialogs')
    @if ($document->due > 0)
        <dialog class="modal" id="add-payment"><div class="modal-content">
            @include('drawer-head', ['heading' => 'Record payment'])
            <form action="{{ route($table.'.payment', $document->id) }}" method="post" class="form-stack">@csrf
                <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                <label>Amount (₹)<input type="number" name="amount" min=".01" max="{{ $document->due / 100 }}" step=".01" value="{{ $document->due / 100 }}" required></label>
                <label>Payment method<select name="mode"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option></select></label>
                <button class="button button-primary">Save payment</button>
            </form>
        </div></dialog>
    @endif
    @if ($returnable)
        <dialog class="drawer" id="record-return"><div class="drawer-inner">
            @include('drawer-head', ['heading' => 'Record return'])
            <form action="{{ route($table.'.return', $document->id) }}" method="post" class="form-stack">@csrf
                <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                @foreach ($document->items as $index => $item)
                    @php($remaining = $item->quantity - ($document->returnedItems->get($item->id)->quantity ?? 0))
                    @continue(!$remaining)
                    <div class="return-line">
                        <input name="items[{{ $index }}][id]" type="hidden" value="{{ $item->id }}">
                        <label>{{ $item->name }} <small class="muted">Up to @qty($remaining) {{ $item->unit }}</small>
                            <input type="number" name="items[{{ $index }}][quantity]" min="0" max="{{ $remaining / 1000 }}" step=".001"></label>
                        @if ($sale)<label class="check-label"><input type="checkbox" value="1" name="items[{{ $index }}][sellable]" checked> Return to available stock</label>@endif
                    </div>
                @endforeach
                <label>Refund method, if required<select name="mode"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option></select></label>
                <label>Reason<textarea name="notes" rows="3" maxlength="2000"></textarea></label>
                <button class="button button-primary">Save return</button>
            </form>
        </div></dialog>
    @endif
    @can('admin')
        <dialog class="modal" id="cancel-document"><div class="modal-content">
            @include('drawer-head', ['heading' => 'Cancel '.$document->number.'?'])
            <p class="muted">Cancelling this document will reverse its stock movements.</p>
            <form action="{{ route($table.'.cancel', $document->id) }}" method="post" class="form-actions">@csrf
                <button type="button" class="button button-secondary" @click="$el.closest('dialog').close()">Keep document</button><button class="button button-danger">Confirm cancellation</button>
            </form>
        </div></dialog>
    @endcan
@endpush
@endsection
