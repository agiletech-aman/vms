@extends('layout.master')

@section('title', 'Alert Mail')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Alert Mail</h4>
    <span class="badge {{ $settings->enabled && $settings->isConfigured() ? 'bg-success' : 'bg-secondary' }} fs-6">
        {{ $settings->enabled && $settings->isConfigured() ? 'Sending ON' : 'Sending OFF' }}
    </span>
</div>

@if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger mb-3">{{ implode(' ', $errors->all()) }}</div>
@endif

<p class="text-muted">
    CO2/PH3 severe &amp; critical: every 5 minutes until the alert is closed &middot;
    Fire / Smoke / Rodent and Unknown Face: instantly.
</p>

<div class="row">
    {{-- Sender --}}
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Sender (send from)</h5></div>
            <div class="card-body">
                <form action="{{ route('alert-mail.settings') }}" method="POST">
                    @csrf
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="enabled" value="1" id="enabled" @checked(old('enabled', $settings->enabled))>
                        <label class="form-check-label" for="enabled">Enable alert e-mails</label>
                    </div>
                    <div class="row">
                        <div class="col-8 mb-3">
                            <label class="form-label">SMTP Host</label>
                            <input type="text" name="host" class="form-control" placeholder="smtp.gmail.com" value="{{ old('host', $settings->host) }}" required>
                        </div>
                        <div class="col-4 mb-3">
                            <label class="form-label">Port</label>
                            <input type="number" name="port" class="form-control" value="{{ old('port', $settings->port) }}" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Encryption</label>
                        <select name="encryption" class="form-select">
                            @foreach (['tls' => 'TLS (587)', 'ssl' => 'SSL (465)', '' => 'None'] as $v => $l)
                                <option value="{{ $v }}" @selected(old('encryption', $settings->encryption) === $v || ($v === '' && !old('encryption', $settings->encryption)))>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" name="username" class="form-control" value="{{ old('username', $settings->username) }}" autocomplete="off">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password / App password</label>
                        <input type="password" name="password" class="form-control" autocomplete="new-password"
                               placeholder="{{ $settings->exists && $settings->password ? 'Saved — leave blank to keep' : '' }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">From Address</label>
                        <input type="email" name="from_address" class="form-control" value="{{ old('from_address', $settings->from_address) }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">From Name</label>
                        <input type="text" name="from_name" class="form-control" placeholder="{{ config('app.name') }}" value="{{ old('from_name', $settings->from_name) }}">
                    </div>
                    <button type="submit" class="btn btn-success"><i class="ri-check-line"></i> Save Sender</button>
                </form>

                <hr>
                <form action="{{ route('alert-mail.test') }}" method="POST" class="d-flex gap-2">
                    @csrf
                    <input type="email" name="test_email" class="form-control" placeholder="Send test mail to..." value="{{ old('test_email') }}" required>
                    <button type="submit" class="btn btn-outline-primary text-nowrap"><i class="ri-mail-send-line"></i> Test</button>
                </form>
            </div>
        </div>
    </div>

    {{-- Recipients --}}
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Recipients (send to)</h5></div>
            <div class="card-body">
                <form action="{{ route('alert-mail.recipients.store') }}" method="POST" class="mb-4">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label">E-mail(s) — add several separated by comma or new line</label>
                        <textarea name="emails" rows="2" class="form-control" placeholder="a@x.com, b@x.com" required>{{ old('emails') }}</textarea>
                    </div>
                    <div class="mb-2">
                        <input type="text" name="name" class="form-control" placeholder="Name (optional)" value="{{ old('name') }}">
                    </div>
                    <div class="mb-2">
                        @foreach ($groups as $key => $label)
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="{{ $key }}" value="1" id="new_{{ $key }}" checked>
                                <label class="form-check-label" for="new_{{ $key }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="ri-add-line"></i> Add Recipient(s)</button>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>E-mail</th>
                                @foreach ($groups as $label)
                                    <th class="text-center small">{{ $label }}</th>
                                @endforeach
                                <th class="text-center">Active</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        @forelse ($recipients as $r)
                            <tr>
                                <form id="r{{ $r->id }}" action="{{ route('alert-mail.recipients.update', $r) }}" method="POST">@csrf</form>
                                <td>{{ $r->email }}@if ($r->name)<br><small class="text-muted">{{ $r->name }}</small>@endif</td>
                                @foreach ($groups as $key => $label)
                                    <td class="text-center">
                                        <input form="r{{ $r->id }}" type="checkbox" class="form-check-input" name="{{ $key }}" value="1" @checked($r->$key) onchange="this.form.submit()">
                                    </td>
                                @endforeach
                                <td class="text-center">
                                    <input form="r{{ $r->id }}" type="checkbox" class="form-check-input" name="active" value="1" @checked($r->active) onchange="this.form.submit()">
                                </td>
                                <td class="text-center">
                                    <form action="{{ route('alert-mail.recipients.destroy', $r) }}" method="POST" onsubmit="return confirm('Remove {{ $r->email }}?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger"><i class="ri-delete-bin-line"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($groups) + 3 }}" class="text-center text-muted">No recipients yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
