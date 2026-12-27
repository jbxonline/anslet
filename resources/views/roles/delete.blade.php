@extends('anslet::layout')

@section('title', 'Delete role')

@section('content')
    <div class="section-editor">
        @include('anslet::roles.breadcrumbs')
        <div class="title section-title"><h1>Delete role?</h1></div>
        <form class="panel" method="post" action="{{ route('anslet.roles.destroy', $role->key()) }}">
            @csrf
            @method('DELETE')
            <h2>{{ $role->display_name }}</h2>
            @if ($role->driver === 'spatie')
                <p>This permanently deletes the Spatie role <strong>{{ $role->name }}</strong> from the host application.
                    Everyone with this role will lose the access it grants.</p>
            @else
                <p>This permanently deletes the role and removes it from all users.</p>
            @endif
            <div class="form-actions">
                <a href="{{ route('anslet.roles.index') }}">Cancel</a>
                <button type="submit" class="danger">Delete role</button>
            </div>
        </form>
    </div>
@endsection
