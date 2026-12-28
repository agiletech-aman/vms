@php
    $commSa    = auth()->user()?->hasRole('superadmin');
    $commMail  = $commSa;                                            // Mail (alert mail settings): super admin only, as before
    $commSched = $commSa || auth()->user()?->hasRole('admin');       // Mail Schedule: super admin / admin, as before
    $commSms   = auth()->user()?->can('view_sms');
    $commRoute = (string) $currentRoute;
@endphp
@if($commSms || $commMail || $commSched)
<li class="menu-title">Communication</li>
@if($commMail)
<li class="{{ str_starts_with($commRoute, 'alert-mail.') ? 'sb-active' : '' }}">
    <a href="{{ route('alert-mail.index') }}" class="waves-effect">
        <i class="ri-mail-settings-line text-info"></i>
        <span>Mail</span>
    </a>
</li>
@endif
@if($commSched)
<li class="{{ $commRoute === 'alert-mails.info' ? 'sb-active' : '' }}">
    <a href="{{ route('alert-mails.info') }}" class="waves-effect">
        <i class="ri-mail-send-line text-warning"></i>
        <span>Mail Schedule</span>
    </a>
</li>
@endif
@if($commSms)
<li class="{{ str_starts_with($commRoute, 'sms.') ? 'sb-active mm-active' : '' }}">
    <a href="{{ route('sms.index') }}" class="waves-effect {{ str_starts_with($commRoute, 'sms.') ? 'active' : '' }}">
        <i class="ri-message-2-line text-info"></i>
        <span>SMS</span>
    </a>
</li>
@endif
@endif
