@php
    $reportBag = 'report-'.$entry->id;
    $invalidReport = $errors->getBag($reportBag)->has('reason');
    $reason = $invalidReport ? old('reason') : '';
@endphp
<details class="report-message" {{ $invalidReport ? 'open' : '' }}>
    <summary>Report</summary>
    <form method="post" action="{{ route('anslet.topics.report', [$section, $topic, $entry]) }}">
        @csrf
        <label for="reason-{{ $entry->id }}">Reason for reporting (optional)</label>
        <textarea id="reason-{{ $entry->id }}" name="reason" maxlength="500" rows="2"
                  aria-invalid="{{ $invalidReport ? 'true' : 'false' }}"
                  aria-describedby="{{ $invalidReport ? 'reason-error' : '' }}">{{ is_string($reason) ? $reason : '' }}</textarea>
        <x-anslet::form-error name="reason" :bag="$reportBag" />
        <button class="button secondary">Send report</button>
    </form>
</details>
