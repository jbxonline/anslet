@extends('anslet::layout')
@section('title', 'Connected devices')
@section('content')
    <div class="section-editor">
        <div class="title"><h1>Connected devices</h1></div>
        @if (session('anslet.device_revoked'))
            <p class="panel notice" role="status">Desktop access revoked.</p>
        @endif
        @forelse ($devices as $device)
            <form class="panel profile-editor" method="post" action="{{ route('anslet.desktop.revoke', $device) }}">
                @csrf
                @method('DELETE')
                <h2>Anslet Desktop #{{ $device->id }}</h2>
                <p>Connected {{ $device->created_at->toDayDateTimeString() }}</p>
                <div class="form-actions"><button class="danger" type="submit">Revoke access</button></div>
            </form>
        @empty
            <p>No desktop devices connected.</p>
        @endforelse
    </div>
@endsection
