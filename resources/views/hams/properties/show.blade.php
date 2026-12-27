@extends('hams.properties.layout')
@section('directory')
    <a href="{{ route('hams.properties.index') }}" class="button back-button"><i class="fas fa-arrow-left" aria-hidden="true"></i>All properties</a>
    <div class="page-head"><h1>{{ $hotel->name }}</h1><span>{{ $hotel->property_code }} &middot; {{ $hotel->property_active ? 'Active' : 'Inactive' }}</span></div>
    <div class="directory-grid">
        <div>
            <section class="panel">
                <header class="panel-head"><h2>Property users ({{ $users->total() }})</h2></header>
                @forelse ($users as $member)
                    <div class="member">
                        <strong>{{ trim($member->first_name.' '.$member->last_name) ?: $member->username }}</strong>
                        <small>{{ $member->email ?: $member->username }}</small>
                        <small>{{ trans('general.hams_roles.'.($member->hamsRole() ?? '')) }} &middot; {{ trans('hams.statuses.'.$member->hamsStatus()) }}</small>
                        @if ($member->activated && !$member->isSuperUser())
                            <details><summary class="button small danger">Revoke access</summary>
                                <form method="post" action="{{ route('hams.properties.revoke', [$hotel->id, $member->id]) }}">
                                    @csrf
                                    @if ($member->hamsRole() === 'property')<p>This also revokes accounts created under this administrator in this property.</p>@endif
                                    <label>Reason<input name="reason" required maxlength="1000"></label>
                                    <button class="button danger">Confirm revocation</button>
                                </form>
                            </details>
                        @endif
                    </div>
                @empty
                    <p class="pad">No users yet.</p>
                @endforelse
                @include('hams.properties.pager', ['items' => $users])
                @if ($hotel->property_active)
                    <details class="invite" @if (!$users->total() || $errors->has('email')) open @endif>
                        <summary class="button"><i class="fas fa-user-plus" aria-hidden="true"></i>Invite {{ $users->total() ? 'a' : 'the first' }} Property Admin</summary>
                        <form method="post" action="{{ route('hams.properties.invite', $hotel->id) }}" data-busy="{{ trans('hams.form_wait') }}">
                            @csrf
                            <div class="formgrid">
                                <label>First name<input name="first_name" required value="{{ (is_string(old('first_name')) ? old('first_name') : '') }}"></label>
                                <label>Last name (optional)<input name="last_name" value="{{ (is_string(old('last_name')) ? old('last_name') : '') }}"></label>
                            </div>
                            <label>Email<input name="email" required type="email" value="{{ (is_string(old('email')) ? old('email') : '') }}"></label>
                            <button class="button primary">Send invitation</button>
                        </form>
                    </details>
                @else
                    <p class="pad">Reactivate this property to invite a Property Admin.</p>
                @endif
            </section>
            <section class="panel">
                <header class="panel-head"><h2>Property history</h2></header>
                @foreach ($events as $event)
                    <article class="event">
                        <strong>{{ $event->action }}</strong>
                        <small>{{ $event->actor_name }} &middot; {{ $event->role }} &middot; {{ \App\Helpers\HamsTime::dateTime($event->created_at) }}</small>
                        @foreach (['Before' => $event->old_value, 'After' => $event->new_value] as $label => $value)
                            @if ($value)
                                @php($data = json_decode($value, true))
                                <p>{{ $label }} &middot;
                                    @if (isset($data['user_id']))
                                        {{-- Only an invitation has no "active": the person had not accepted yet. --}}
                                        {{ $people[$data['user_id']] ?? trans('hams.history.unknown_person') }} &middot; {{ trans('hams.statuses.'.(isset($data['active']) ? ($data['active'] ? 'active' : 'revoked') : 'invited')) }}
                                    @else
                                        {{ $data['name'] }} / {{ $data['property_code'] }} / {{ $data['property_active'] ? 'Active' : 'Inactive' }}
                                    @endif
                                </p>
                            @endif
                        @endforeach
                        @if ($event->reason !== null)<p>Reason &middot; {{ $event->reason }}</p>@endif
                    </article>
                @endforeach
                @include('hams.properties.pager', ['items' => $events])
            </section>
        </div>
        <details class="edit-property" @if ($errors->hasAny(['name', 'code', 'status', 'confirmation', 'reason'])) open @endif>
            <summary class="button"><i class="fas fa-pen" aria-hidden="true"></i>{{ trans('hams.edit_property') }}</summary>
            @include('hams.properties.form')
        </details>
    </div>
@stop
