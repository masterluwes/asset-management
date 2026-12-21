{{-- Form basics of TI2-184 (public/hams/forms.js) for the sign-in pages, which do not use hams.shell: an eye button
     on every password field, a * on required fields and, after a failed submit, the fields to fix. --}}
<link rel="stylesheet" href="{{ asset('hams/forms.css') }}">
<script defer src="{{ asset('hams/forms.js') }}" data-required-note="{{ trans('hams.form_required_note') }}" data-show-password="{{ trans('hams.form_show_password') }}" data-hide-password="{{ trans('hams.form_hide_password') }}" data-one-problem="{{ trans('hams.form_one_problem') }}" data-many-problems="{{ trans('hams.form_many_problems') }}" data-error-fields="{{ implode(' ', $errors->keys()) }}" data-old-fields="{{ implode(' ', array_keys(session()->getOldInput())) }}"></script>
