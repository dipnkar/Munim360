@extends('layout')
@section('title', ucfirst($section))
@section('content')
@php($expense = $section === 'expenses')
@php($singular = $expense ? 'expense' : Str::singular($section))
<div class="page-head">
    <div><h1>@yield('title')</h1><p>{{ match ($section) {
        'customers' => 'View customer details, purchase history and outstanding balances.',
        'suppliers' => 'Keep track of suppliers, purchases and pending payments.',
        default => 'Record and categorise your business expenses.'
    } }}</p></div>
    <div class="page-actions"><button type="button" class="button button-primary" @click="openDialog('record-new')">@include('icon', ['name' => 'plus']) Add {{ $singular }}</button></div>
</div>
<section class="panel">
    <form class="filters">@include('search-field', ['placeholder' => 'Search '.$section])<button class="button button-secondary">Search</button></form>
    <div class="table-wrap" tabindex="0" aria-label="{{ ucfirst($section) }}"><table class="data-table">
        <thead><tr><th>Name</th>@if($expense)<th>Category</th><th>Date</th><th>Method</th><th>Amount</th>@else<th>Phone</th><th>Email</th><th>GSTIN</th>@endif<th><span class="sr-only">Edit</span></th></tr></thead>
        <tbody>
        @forelse ($records as $record)
            <tr>
                <td>
                    @if ($expense)<strong class="table-primary">{{ $record->name }}</strong>
                    @else<a class="table-primary" href="{{ route($section.'.show', $record->id) }}">{{ $record->name }}</a>@endif
                </td>
                @if ($expense)<td>{{ $record->category }}</td><td>{{ $record->date }}</td><td>{{ \App\Services\Workspace::MODES[$record->mode] }}</td><td class="table-primary">@money($record->amount)</td>
                @else<td>{{ $record->phone ?: '—' }}</td><td>{{ $record->email ?: '—' }}</td><td>{{ $record->gstin ?: '—' }}</td>@endif
                <td><button type="button" class="icon-button" @click="openDialog('record-{{ $record->id }}')" aria-label="Edit {{ $record->name }}">@include('icon', ['name' => 'pencil'])</button></td>
            </tr>
        @empty
            <tr><td colspan="6">@include('empty', ['icon' => $expense ? 'wallet' : 'users', 'message' => 'No '.$section.' found'])</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $records->links() }}
</section>
@push('dialogs')
    @include('record-form', ['record' => null])
    @foreach ($records as $record) @include('record-form', ['record' => $record]) @endforeach
@endpush
@endsection
