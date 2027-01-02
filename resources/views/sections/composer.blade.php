@use('Anslet\Models\ChatMessage')
@php($body = old('message'))
<form id="reply" method="post" action="{{ $action }}">
    @csrf
    <input type="hidden" name="context" value="{{ $context }}">
    <div class="composer" data-control>
        <x-anslet::editor name="message" preset="compact" :value="$body" rows="1" :maxlength="ChatMessage::MAX_LENGTH"
                          :aria-label="$placeholder ?? 'Message '.$recipient" aria-describedby="composer-hints send-status"
                          :placeholder="$placeholder ?? 'Message '.$recipient" />
        <button type="submit" aria-label="Send message" title="Send message">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
                <path d="m3 3 18 9-18 9 3-9zM6 12h15"/>
            </svg>
            <span>Send</span>
        </button>
    </div>
    <x-anslet::form-error name="message" />
    <p id="send-status" class="error" role="status"></p>
    <p class="hint" id="composer-hints">
        @if ($mentions) <span>Type @ to mention someone</span> @endif
        <span id="send-hint" hidden>Enter to send · Shift + Enter for a new line</span>
    </p>
</form>
