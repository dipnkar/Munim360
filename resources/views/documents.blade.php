@extends('layout')
@section('title', request()->routeIs('invoices') ? 'Invoices' : ucfirst($table))
@section('content')
<div class="page-head">
    <div><h1>@yield('title')</h1><p>{{ $table === 'purchases' ? 'Record supplier bills and receive stock.' : 'Track invoices, payments and outstanding balances.' }}</p></div>
    <div class="page-actions"><a class="button button-primary" href="{{ route($table.'.create') }}">@include('icon', ['name' => 'plus']) {{ $table === 'purchases' ? 'Record purchase' : 'New sale' }}</a></div>
</div>
<section class="panel">
    <form class="filters">
        @include('search-field', ['placeholder' => $table === 'sales' ? 'Search invoice or customer' : 'Search purchase or supplier'])
        <select name="status" aria-label="Payment status"><option value="">All statuses</option>@foreach (['Paid', 'Partial', 'Unpaid', 'Cancelled'] as $status)<option @selected(request('status') === $status)>{{ $status }}</option>@endforeach</select>
        <button class="button button-secondary">Filter</button>
    </form>
    @include('document-table')
    {{ $documents->links() }}
</section>
@endsection
