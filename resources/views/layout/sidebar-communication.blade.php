@can('view_sms')
<li class="menu-title">Communication</li>
<li class="{{ str_starts_with((string) $currentRoute, 'sms.') ? 'sb-active mm-active' : '' }}">
    <a href="{{ route('sms.index') }}" class="waves-effect {{ str_starts_with((string) $currentRoute, 'sms.') ? 'active' : '' }}">
        <i class="ri-message-2-line text-info"></i>
        <span>SMS</span>
    </a>
</li>
@endcan
