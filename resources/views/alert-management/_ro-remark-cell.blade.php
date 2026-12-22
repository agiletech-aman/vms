@if($r)
    <div class="am-ro-remark" title="{{ $r['text'] }}">{{ \Illuminate\Support\Str::limit($r['text'], 60) }}</div>
    <div class="am-sub">{{ $r['by'] }} &middot; {{ $r['at'] }}</div>
@else
    <span class="am-sub">—</span>
@endif
