@extends('anslet::layout')

@section('title', 'Roles')

@section('content')
    <div class="title section-title">
        <h1>Roles <span class="count">{{ $roles->count() }}</span></h1>
        <a class="button" href="{{ route('anslet.roles.create') }}">+ Add role</a>
    </div>

    <section class="panel faq-list" aria-label="Roles">
        @if (session()->has('anslet.notice'))
            <p class="notice" role="status">{{ session('anslet.notice') }}</p>
        @endif
        @if ($spatie)
            <p class="panel-head">Changing a Spatie role or its members affects access in the host application.</p>
        @endif
        @forelse ($roles as $role)
            <div class="faq-row role-row">
                <div class="section-name">
                    <span class="icon role-icon" style="--role-color: {{ $role->color }}">
                        @include('anslet::roles.icon', ['icon' => $role->icon])
                    </span>
                    <div>
                        <strong>{{ $role->display_name }}</strong>
                        @if ($spatie)
                            <p class="article-path">Spatie role · {{ $role->name }}</p>
                        @endif
                    </div>
                    <span class="count" title="Users" aria-label="{{ $role->users_count }} users">{{ $role->users_count }}</span>
                </div>
                <div class="faq-actions">
                    @if ($role->protected)
                        <span class="status">Protected</span>
                    @else
                        <a href="{{ route('anslet.roles.users', $role->key()) }}">Manage users</a>
                        @if ($role->global)
                            <span class="status">Global role</span>
                        @else
                            <a href="{{ route('anslet.roles.edit', $role->key()) }}">Edit</a>
                            <a class="danger" href="{{ route('anslet.roles.delete', $role->key()) }}">Delete</a>
                        @endif
                    @endif
                </div>
            </div>
        @empty
            <div class="empty">
                @include('anslet::empty')
                <h2>No roles yet</h2>
                <p>Add a role to start grouping users.</p>
            </div>
        @endforelse
    </section>
@endsection
