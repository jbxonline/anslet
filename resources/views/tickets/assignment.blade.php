<div class="ticket-assignment" id="assignment">
    @if ($agentOptions !== null)
        <form method="post" action="{{ route('anslet.tickets.update', [$section, $ticket]) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="context" value="{{ $context }}">
            <input type="hidden" name="previous_assignee" value="{{ $ticket->assignee_id }}">
            <div>
                <label for="assignee-id">Assign to agent</label>
                <select name="assignee_id" id="assignee-id" required data-required-message="Choose an agent."
                        @error('assignee_id') aria-invalid="true" aria-describedby="assignee-id-error" @enderror>
                    <option value="" disabled selected>{{ $agentOptions->isEmpty() ? 'No other agents available' : 'Choose an agent' }}</option>
                    @foreach ($agentOptions as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </select>
                <x-anslet::form-error name="assignee_id" />
            </div>
            <div class="topic-controls">
                <button class="button" name="action" value="reassign" @disabled($agentOptions->isEmpty())>Save assignment</button>
                <a class="button secondary" href="{{ $latestUrl }}">Cancel</a>
            </div>
        </form>
    @else
        <div class="topic-controls">
            <a class="button secondary" href="{{ $latestUrl }}?reassign=1#assignment">{{ $ticket->assignee_id === null ? 'Assign to agent' : 'Reassign' }}</a>
            @if ($ticket->assignee_id !== null)
                <form method="post" action="{{ route('anslet.tickets.update', [$section, $ticket]) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="context" value="{{ $context }}">
                    <input type="hidden" name="previous_assignee" value="{{ $ticket->assignee_id }}">
                    <button class="button secondary" name="action" value="unassign" aria-describedby="return-hint">Return to Inbox</button>
                </form>
                <span class="hint" id="return-hint">All agents can read tickets in the Inbox.</span>
            @endif
        </div>
    @endif
</div>
