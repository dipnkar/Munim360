<dialog class="drawer" id="record-{{ $record->id ?? 'new' }}"><div class="drawer-inner">
    @include('drawer-head', ['heading' => ($record ? 'Edit ' : 'Add ').$singular])
    <form action="{{ route($section.'.save', $record?->id) }}" method="post" class="form-stack">@csrf
        <label>{{ $expense ? 'Expense name' : 'Full name or business name' }}<input name="name" maxlength="160" value="{{ $record->name ?? '' }}" required></label>
        @if ($expense)
            <div class="form-grid">
                <label>Date<input name="date" type="date" value="{{ $record->date ?? today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
                <label>Amount (₹)<input name="amount" type="number" min=".01" step=".01" value="{{ $record ? $record->amount / 100 : '' }}" required></label>
                <label>Category<select name="expense_category_id"><option value="">Select a category</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected(($record->expense_category_id ?? null) == $category->id)>{{ $category->name }}</option>@endforeach</select></label>
                <label>New category<input name="new_category" maxlength="120" placeholder="Optional"></label>
            </div>
            <label>Payment method<select name="mode">@foreach (array_diff_key(\App\Services\Workspace::MODES, ['credit' => true]) as $mode => $label)<option value="{{ $mode }}" @selected(($record->mode ?? 'cash') === $mode)>{{ $label }}</option>@endforeach</select></label>
            <label>Notes<textarea rows="3" name="notes" maxlength="2000">{{ $record->notes ?? '' }}</textarea></label>
        @else
            <div class="form-grid">
                <label>Phone<input name="phone" type="tel" maxlength="35" value="{{ $record->phone ?? '' }}"></label>
                <label>Email<input name="email" type="email" value="{{ $record->email ?? '' }}"></label>
            </div>
            <label>GSTIN<input name="gstin" maxlength="25" value="{{ $record->gstin ?? '' }}"></label>
            <label>Address<textarea rows="3" name="address" maxlength="1000">{{ $record->address ?? '' }}</textarea></label>
        @endif
        <div class="form-actions"><button type="button" class="button button-secondary" @click="$el.closest('dialog').close()">Cancel</button><button class="button button-primary">Save {{ $singular }}</button></div>
    </form>
</div></dialog>
