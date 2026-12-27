@extends('anslet::layout')

@section('title', 'Manage users')

@section('content')
    @include('anslet::roles.breadcrumbs')
    <div class="title section-title">
        <h1>Manage users <span class="count">{{ $users->total() }}</span></h1>
    </div>
    <section class="panel faq-list" aria-label="Role membership">
        <div class="panel-head">
            <span class="icon role-icon" style="--role-color: {{ $role->color }}">
                @include('anslet::roles.icon', ['icon' => $role->icon])
            </span>
            <div>
                <h2>{{ $role->display_name }}</h2>
                @if ($role->driver === 'spatie')
                    <p class="article-path">Spatie role · {{ $role->name }}</p>
                @endif
            </div>
        </div>
        <div class="library">
            <form class="panel-head role-search" role="search" action="{{ route('anslet.roles.users', $role->key()) }}">
                <div class="search-field">
                    <input type="search" name="query" maxlength="200" value="{{ $query }}" aria-label="Name or email" placeholder="Name or email"
                           @error('query') aria-invalid="true" aria-describedby="query-error" @enderror>
                    <x-anslet::form-error name="query" />
                </div>
                <div>
                    <select name="membership" aria-label="Membership"
                            @error('membership') aria-invalid="true" aria-describedby="membership-error" @enderror>
                        <option value="all">All users</option>
                        <option value="members" @selected($membership === 'members')>Members</option>
                        <option value="others" @selected($membership === 'others')>Non-members</option>
                    </select>
                    <x-anslet::form-error name="membership" />
                </div>
                <button type="submit">Search</button>
                @if ($query !== '' || $membership !== 'all')
                    <a href="{{ route('anslet.roles.users', $role->key()) }}">Clear</a>
                @endif
            </form>
        </div>
        @if (session()->has('anslet.notice'))
            <p class="notice" role="status">{{ session('anslet.notice') }}</p>
        @endif
        @php($userError = $errors->first('users') ?: $errors->first('users.*'))
        @if ($users->isEmpty())
            <div class="empty">
                <h2>No users on this page</h2>
                <p><a href="{{ route('anslet.roles.users', $role->key()) }}">Browse all users</a></p>
            </div>
        @else
            <form method="post" action="{{ route('anslet.roles.users.update', $role->key()) }}">
                @csrf
                <div class="panel-head membership-actions">
                    <strong>Select one or more users</strong>
                    <button class="button" type="submit" name="action" value="assign">Add to role</button>
                    <button class="button secondary" type="submit" name="action" value="remove">Remove from role</button>
                </div>
                <x-anslet::form-error name="action" />
                <div data-field-group role="group" aria-label="Users"
                     @if ($userError) aria-invalid="true" aria-describedby="users-error" @endif>
                    @foreach ($users as $user)
                        @php($member = in_array($user->getKey(), $memberIds, true))
                        <label class="member-row">
                            <input type="checkbox" name="users[]" value="{{ $user->getKey() }}">
                            <span>{{ $user->name }}<small>{{ $user->email }}</small></span>
                            <span class="status {{ $member ? 'published' : '' }}">{{ $member ? 'Member' : 'Non-member' }}</span>
                        </label>
                    @endforeach
                </div>
                <x-anslet::form-error name="users" :message="$userError" />
            </form>
        @endif
        @if ($users->hasPages())
            <nav class="library-pages" aria-label="User pages">
                @if ($users->previousPageUrl())
                    <a href="{{ $users->previousPageUrl() }}">Previous</a>
                @endif
                <span>Page {{ $users->currentPage() }} of {{ $users->lastPage() }}</span>
                @if ($users->nextPageUrl())
                    <a href="{{ $users->nextPageUrl() }}">Next</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
