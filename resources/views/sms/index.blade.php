@extends('layout.master')

@section('title', 'Send SMS')

@section('content')
<div class="container-fluid py-3">
    <h4 class="mb-3"><i class="ri-message-2-line"></i> Send SMS</h4>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-warning">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card"><div class="card-body">
                <form method="POST" action="{{ route('sms.send') }}">
                    @csrf
                    <label class="form-label fw-semibold">Recipients</label>
                    <div class="border rounded p-2 mb-2" style="max-height:180px;overflow:auto">
                        @foreach($contacts as $c)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="phones[]" value="{{ $c['phone'] }}" id="c{{ $loop->index }}"
                                       @checked(in_array($c['phone'], old('phones', [])))>
                                <label class="form-check-label" for="c{{ $loop->index }}">
                                    {{ $c['name'] }} <span class="text-muted">({{ $c['role'] }}) — {{ $c['phone'] }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <div class="input-group mb-3">
                        <input type="text" id="extraPhone" class="form-control" placeholder="Add other number (10 digits)" maxlength="10">
                        <button type="button" class="btn btn-outline-secondary" id="addPhone">Add</button>
                    </div>
                    <div id="extraList"></div>

                    <label class="form-label fw-semibold">Template</label>
                    <select id="tpl" class="form-select mb-2">
                        @foreach($templates as $k => $t)
                            <option value="{{ $k }}" data-text="{{ $t }}">{{ ucfirst($k) }}</option>
                        @endforeach
                    </select>

                    <label class="form-label fw-semibold">Message</label>
                    <textarea name="message" id="msg" rows="4" maxlength="160" class="form-control">{{ old('message') }}</textarea>
                    <div class="text-end small text-muted"><span id="cnt">0</span>/160</div>

                    <button class="btn btn-primary mt-2"><i class="ri-send-plane-line"></i> Send SMS</button>
                </form>
            </div></div>
        </div>

        <div class="col-lg-6">
            <div class="card"><div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0">Sent History</h6>
                    @if(count($history))
                        <form method="POST" action="{{ route('sms.clear') }}">@csrf
                            <button class="btn btn-sm btn-outline-danger">Clear</button>
                        </form>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead><tr><th>Phone</th><th>Message</th><th>Status</th><th>Time</th></tr></thead>
                        <tbody>
                        @forelse($history as $h)
                            <tr>
                                <td>{{ $h['phone'] }}</td>
                                <td>{{ $h['message'] }}</td>
                                <td><span class="badge bg-{{ $h['status'] === 'Sent' ? 'success' : 'danger' }}" title="{{ $h['response'] ?? '' }}">{{ $h['status'] }}</span></td>
                                <td class="text-nowrap">{{ $h['sent_at'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted">No SMS sent yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const msg = document.getElementById('msg'), cnt = document.getElementById('cnt');
    const upd = () => cnt.textContent = msg.value.length;
    msg.addEventListener('input', upd); upd();

    document.getElementById('tpl').addEventListener('change', function () {
        msg.value = this.selectedOptions[0].dataset.text; upd();
    });

    document.getElementById('addPhone').addEventListener('click', function () {
        const inp = document.getElementById('extraPhone'), v = inp.value.trim();
        if (!/^[6-9]\d{9}$/.test(v)) { alert('Enter a valid 10-digit mobile number'); return; }
        const div = document.createElement('div');
        div.className = 'badge bg-secondary me-1 mb-2';
        div.innerHTML = v + ' <input type="hidden" name="phones[]" value="' + v + '"> <span style="cursor:pointer">&times;</span>';
        div.querySelector('span').onclick = () => div.remove();
        document.getElementById('extraList').appendChild(div);
        inp.value = '';
    });
})();
</script>
@endpush
