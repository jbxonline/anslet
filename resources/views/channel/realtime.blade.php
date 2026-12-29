@use('Anslet\Http\Controllers\RealtimeController')
<script defer src="{{ route('anslet.realtime.script', ['v' => filemtime(RealtimeController::ASSET)]) }}"
        data-connection="{{ json_encode($connection) }}"
        data-auth="{{ route('anslet.realtime.auth') }}" data-csrf="{{ csrf_token() }}"
        data-unread="{{ route('anslet.realtime.unread') }}"></script>
