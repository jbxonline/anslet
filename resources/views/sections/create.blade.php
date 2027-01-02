<form class="panel" id="section-details" method="post" action="{{ route('anslet.sections.store') }}" aria-labelledby="details-title">
    @csrf
    <h2 id="details-title">Section details</h2>
    @include('anslet::sections.fields')
    @include('anslet::sections.navigation')
    @include('anslet::sections.audience')
    @include('anslet::sections.knowledge-base-settings')
    @include('anslet::sections.forum-settings')
    @include('anslet::sections.ticket-settings')
    @include('anslet::sections.channel-settings')
    @include('anslet::sections.direct-message-settings')
    <div class="form-actions">
        <a class="button secondary" href="{{ route('anslet.dashboard') }}">Cancel</a>
        <button type="submit">Save</button>
    </div>
</form>
