@extends('layout')
@section('title', $party->name)
@section('content')
<div class="page-head"><div>
    <a class="back-link" href="{{ route($section) }}">@include('icon', ['name' => 'chevron-left']) {{ ucfirst($section) }}</a>
    <h1>{{ $party->name }}</h1><p>{{ collect([$party->phone, $party->email, $party->gstin])->filter()->implode(' · ') }}</p>
    @if ($party->address)<p>{{ $party->address }}</p>@endif
</div></div>
<div class="detail-grid">
    <section class="panel"><div class="panel-head"><h2>{{ $table === 'sales' ? 'Sales history' : 'Purchase history' }}</h2></div>
        @include('document-table') {{ $documents->links() }}
    </section>
    <section class="panel metric"><span class="metric-icon violet">@include('icon', ['name' => 'banknote'])</span><p class="mt-2">{{ $table === 'sales' ? 'Outstanding balance' : 'Pending payments' }}</p><strong>@money($due)</strong></section>
</div>
@endsection
