{{-- Top-right account menu; the same markup as profileMenu() in public/hams/workspace.js. --}}
@php($accountName = auth()->user()->display_name ?: auth()->user()->getFullNameAttribute())
<details id="account">
    <summary aria-label="{{ $accountName }}, {{ trans('general.hams_account_menu') }}">
        <span class="avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(collect(preg_split('/\s+/', trim($accountName)))->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('')) }}</span>
        <span class="account-name">{{ $accountName }}</span>
        <i aria-hidden="true" class="fas fa-chevron-down"></i>
    </summary>
    <div class="popover">
        <a href="{{ auth()->user()->hamsRole() ? route('hams.account.show') : route('profile') }}"><i aria-hidden="true" class="fas fa-user"></i>{{ trans('hams/account.title') }}</a>
        <form method="post" action="{{ route('logout.post') }}" data-busy="{{ trans('hams.form_wait') }}">
            @csrf
            <button type="submit" class="plain"><i aria-hidden="true" class="fas fa-sign-out-alt"></i>{{ trans('hams/assets.sign_out') }}</button>
        </form>
    </div>
</details>
