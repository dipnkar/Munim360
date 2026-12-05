@extends('layout')
@section('title', 'Settings')
@section('content')
<div class="page-head"><div><h1>Settings</h1><p>Set business details, invoice defaults and user access.</p></div>
    <div class="page-actions"><a class="button button-secondary" href="{{ route('settings.backup') }}">@include('icon', ['name' => 'download']) Database backup</a></div>
</div>
<div class="settings-grid">
    <section class="panel"><div class="panel-head"><div><h2>Business and invoices</h2><p>These details appear on new invoices.</p></div></div>
        <form action="{{ route('settings.save') }}" method="post" enctype="multipart/form-data" class="padded form-stack">@csrf
            <label>Business name<input name="business_name" maxlength="160" value="{{ old('business_name', $settings->business_name) }}" required></label>
            <div class="form-grid">
                <label>Business email<input name="email" type="email" value="{{ old('email', $settings->email) }}"></label>
                <label>Business phone<input name="phone" type="tel" value="{{ old('phone', $settings->phone) }}"></label>
                <label>GSTIN<input name="gstin" maxlength="25" value="{{ old('gstin', $settings->gstin) }}"></label>
                <label>Default product GST (%)<input name="default_tax" type="number" step=".01" min="0" max="100" value="{{ old('default_tax', $settings->default_tax / 100) }}" required></label>
            </div>
            <label>Invoice prefix<input name="invoice_prefix" maxlength="12" value="{{ old('invoice_prefix', $settings->invoice_prefix) }}" required></label>
            <label>Business address<textarea name="address" rows="2" maxlength="1000">{{ old('address', $settings->address) }}</textarea></label>
            <label>Invoice note<textarea name="invoice_note" rows="2" maxlength="500">{{ old('invoice_note', $settings->invoice_note) }}</textarea></label>
            <label>Business logo<input name="logo" type="file" accept="image/jpeg,image/png"></label>
            <button class="button button-primary">Save settings</button>
        </form>
    </section>
    <section class="panel"><div class="panel-head"><div><h2>Team members</h2><p>Manage access with admin and staff roles.</p></div><button type="button" class="button button-secondary button-small" @click="openDialog('add-user')">@include('icon', ['name' => 'plus']) Add user</button></div>
        @foreach ($users as $user)
            <div class="simple-row"><div class="inline-item"><span class="avatar">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span><div><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></div></div><span class="badge badge-neutral">{{ ucfirst($user->role) }}</span></div>
        @endforeach
    </section>
</div>
<section class="panel section-gap"><div class="panel-head"><h2>Activity log</h2></div>
    <div class="table-wrap" tabindex="0" aria-label="Activity log"><table class="data-table">
        <thead><tr><th>Action</th><th>Reference</th><th>User</th><th>Time</th></tr></thead>
        <tbody>@forelse ($activity as $entry)<tr><td class="table-primary">{{ $entry->action }}</td><td>{{ $entry->description }}</td><td>{{ $entry->name }}</td><td>{{ \Carbon\Carbon::parse($entry->created_at)->format('d M Y, H:i') }}</td></tr>
            @empty <tr><td colspan="4">@include('empty', ['icon' => 'history', 'message' => 'No activity yet'])</td></tr> @endforelse</tbody>
    </table></div>{{ $activity->links() }}
</section>
@push('dialogs')
    <dialog class="drawer" id="add-user"><div class="drawer-inner">
        @include('drawer-head', ['heading' => 'Add team member'])
        <form action="{{ route('settings.users') }}" method="post" class="form-stack">@csrf
            <label>Name<input name="name" maxlength="160" required></label>
            <label>Email<input name="email" type="email" required></label>
            <label>Role<select name="role"><option value="staff">Staff</option><option value="admin">Administrator</option></select></label>
            <label>Password<input name="password" type="password" minlength="10" maxlength="72" autocomplete="new-password" required></label>
            <label>Confirm password<input name="password_confirmation" type="password" minlength="10" maxlength="72" autocomplete="new-password" required></label>
            <button class="button button-primary">Add user</button>
        </form>
    </div></dialog>
@endpush
@endsection
