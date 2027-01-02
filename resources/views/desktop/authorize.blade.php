@extends('anslet::layout')

@section('title', 'Connect Anslet Desktop')
@section('content')
    <div class="section-editor">
        <div class="title"><h1>Connect Anslet Desktop?</h1></div>
        <form method="post" class="panel profile-editor" action="{{ route('anslet.desktop.decide') }}">
            @csrf
            <input type="hidden" name="nonce" value="{{ $nonce }}">
            <h2>{{ request()->getHost() }}</h2>
            <p>Signed in as <strong><bdi>{{ $user->email ?? $user->name ?? $user->getAuthIdentifier() }}</bdi></strong></p>
            <p>Anslet Desktop can read and make changes with your current permissions until you sign out on this computer or revoke access under Connected devices.</p>
            <p>Only continue if you started this sign-in in Anslet Desktop on this computer.</p>
            <div class="form-actions">
                <button type="submit" name="decision" value="deny" class="button secondary">Cancel</button>
                <button type="submit" name="decision" value="allow">Connect desktop</button>
            </div>
        </form>
    </div>
@endsection
