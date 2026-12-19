{{-- Alert report time period: dropdown, plus From / To for a custom daily window. --}}
@php $periodVal = (string) ($value ?? ''); @endphp
<div class="js-period-wrap">
    <label class="form-label small fw-semibold">Time period</label>
    <select name="report_period" class="form-select js-period">
        @foreach (\App\Models\AlertMailRecipient::PERIODS as $key => $label)
            <option value="{{ $key }}" @selected($periodVal === (string) $key)>{{ $label }}</option>
        @endforeach
        @if ($periodVal !== '' && !array_key_exists($periodVal, \App\Models\AlertMailRecipient::PERIODS))
            <option value="{{ $periodVal }}" selected>Last {{ (int) $periodVal }} days</option>
        @endif
    </select>
    <div class="row g-2 mt-1 js-custom-window" @if ($periodVal !== 'custom') hidden @endif>
        <div class="col-6">
            <label class="form-label small mb-1">From</label>
            <input type="time" name="report_from" class="form-control" value="{{ $from ?? '' }}">
        </div>
        <div class="col-6">
            <label class="form-label small mb-1">To</label>
            <input type="time" name="report_to" class="form-control" value="{{ $to ?? '' }}">
        </div>
    </div>
    <div class="form-text">Which alerts the alert report carries. Custom: alerts between From and To on the day of sending (From after To = overnight, e.g. 18:00 to 09:00).</div>
</div>
