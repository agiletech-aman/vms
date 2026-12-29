@php
    $commMail  = auth()->user()?->can('view_alert_mail');            // Mail (alert mail settings)
    $commSched = auth()->user()?->can('view_alert_mail_schedule');   // Mail Schedule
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
@if($commSms)
<li class="{{ str_starts_with($commRoute, 'sms.') ? 'sb-active mm-active' : '' }}">
    <a href="{{ route('sms.index') }}" class="waves-effect {{ str_starts_with($commRoute, 'sms.') ? 'active' : '' }}">
        <i class="ri-message-2-line text-info"></i>
        <span>SMS</span>
    </a>
</li>
@endif
@if($commSched)
<li class="{{ $commRoute === 'alert-mails.info' ? 'sb-active' : '' }}">
    <a href="{{ route('alert-mails.info') }}" class="waves-effect">
        <i class="ri-mail-send-line text-warning"></i>
        <span>Schedule</span>
    </a>
</li>
@endif
@endif
