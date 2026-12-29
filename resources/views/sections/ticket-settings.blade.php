@use('Anslet\Enums\SectionType')
@use('Anslet\Enums\SectionVisibility')
@use('Anslet\Models\TicketMessage')
@use('Anslet\TicketEmail\TicketEmail')
@php
    $settings = $section?->type === SectionType::SupportTickets ? $section->ticketSettings : null;
    $days = old('tickets.inactivity_days', $settings?->inactivity_days ?? 7);
@endphp
<fieldset class="audience-settings ticket-settings" id="ticket-settings">
    <legend>Ticket access</legend>
    <p class="hint">Posters see only their own tickets. Agents can claim tickets and reply. Admins are always agents and can see every ticket.</p>
    <div class="ticket-roles">
        @foreach (['posting_roles' => 'Posting roles', 'agent_roles' => 'Agent roles'] as $key => $label)
            @php
                $selected = session()->hasOldInput('tickets') ? (array) old("tickets.$key", []) : ($settings?->$key ?? []);
                $error = $errors->first("tickets.$key") ?: $errors->first("tickets.$key.*");
            @endphp
            <div>
                <fieldset class="audience-roles" data-field-group
                          @if ($error) aria-invalid="true" aria-describedby="tickets-{{ str_replace('_', '-', $key) }}-error" @endif>
                    <legend>{{ $label }}</legend>
                    @include('anslet::sections.role-options', [
                        'field' => "tickets[$key][]", 'selected' => $selected, 'emptyMessage' => 'Create roles before adding support tickets.',
                    ])
                </fieldset>
                <x-anslet::form-error :name="'tickets.'.$key" :message="$error" />
            </div>
        @endforeach
    </div>
    <p class="hint">Choose different roles for each group. Anyone in both groups can only act as an agent.</p>
    <label for="inactivity-days">Close tickets after this many days of inactivity</label>
    <input id="inactivity-days" name="tickets[inactivity_days]" type="number" min="2" max="3650"
           value="{{ is_numeric($days) ? $days : '' }}"
           aria-describedby="inactivity-hint @error('tickets.inactivity_days') tickets-inactivity-days-error @enderror"
           @error('tickets.inactivity_days') aria-invalid="true" @enderror>
    <x-anslet::form-error name="tickets.inactivity_days" />
    <p class="hint" id="inactivity-hint">The system posts a warning in the ticket one day before it closes.</p>
    @if (TicketEmail::available())
        <input type="hidden" name="tickets[email_enabled]" value="0">
        <label class="section-active">
            <input id="ticket-email" type="checkbox" name="tickets[email_enabled]" value="1"
                   @checked(old('tickets.email_enabled', $settings?->email_enabled))>
            Enable customer emails and replies
        </label>
        <p class="hint">Only the customer receives confirmation, assignment changes, agent replies and the one-day closure warning.</p>
        <fieldset class="ticket-email-message">
            <x-anslet::editor name="tickets[sla_message]" label="Acknowledgement message" toolbar="fixed" preset="faq"
                :value="old('tickets.sla_message', $settings?->sla_message)" :error="$errors->first('tickets.sla_message')"
                :maxlength="TicketMessage::MAX_LENGTH" rows="5" placeholder="Tell customers when to expect a response…" />
            <p class="hint">Include your service level and working hours. We add the ticket title and a link automatically.</p>
        </fieldset>
    @else
        <p class="hint">Customer emails are off until the application owner configures ticket email and a reply address.</p>
    @endif
    <input type="hidden" name="tickets[hidden]" value="0">
    <label class="section-active">
        <input type="checkbox" name="tickets[hidden]" value="1"
               @checked(old('tickets.hidden', $settings && $section->visibility === SectionVisibility::Hidden))>
        Hide this section from everyone except admins
    </label>
    <x-anslet::form-error name="tickets" />
</fieldset>
<script>
    (() => {
        /** @type {HTMLFieldSetElement} */
        const settings = document.getElementById('ticket-settings');
        const form = settings.form;
        const audience = form.querySelector('.section-audience');
        /** @type {HTMLInputElement | null} */
        const email = document.getElementById('ticket-email');
        function update() {
            const enabled = form.elements.namedItem('type').value === 'support_tickets';
            settings.disabled = !enabled;
            if (audience) audience.disabled = enabled;
            document.getElementById('inactivity-days').required = enabled;
            if (email) {
                const message = settings.querySelector('.ticket-email-message');
                message.hidden = message.disabled = !email.checked;
            }
        }
        document.addEventListener('change', event => {
            if (event.target instanceof HTMLElement && (event.target.matches('[name=type]') || event.target === email)) update();
        });
        update();
    })();
</script>
