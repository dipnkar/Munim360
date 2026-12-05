<div class="table-wrap" tabindex="0" aria-label="Transactions">
    <table class="data-table">
        <thead><tr><th>{{ $table === 'sales' ? 'Invoice' : 'Purchase' }}</th><th>{{ $table === 'sales' ? 'Customer' : 'Supplier' }}</th><th>Date</th><th>Amount</th><th>Status</th><th><span class="sr-only">Details</span></th></tr></thead>
        <tbody>
        @forelse ($documents as $entry)
            @php($status = \App\Http\Controllers\DocumentsController::status($entry))
            <tr>
                <td><a class="table-primary inline-item" href="{{ route($table.'.show', $entry->id) }}"><span class="item-glyph">@include('icon', ['name' => $table === 'sales' ? 'receipt-text' : 'shopping-cart'])</span>{{ $entry->number }}</a></td>
                <td>{{ $entry->party_name ?: ($table === 'sales' ? 'Walk-in customer' : '—') }}</td>
                <td>{{ \Carbon\Carbon::parse($entry->date)->format('d M Y') }}</td><td class="table-primary">@money($entry->total)</td>
                <td>@include('status', ['status' => $status])</td>
                <td><a class="icon-button" href="{{ route($table.'.show', $entry->id) }}" aria-label="View {{ $entry->number }}">@include('icon', ['name' => 'chevron-right'])</a></td>
            </tr>
        @empty
            <tr><td colspan="6">@include('empty', ['icon' => 'receipt-text', 'message' => 'No transactions to display'])</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
