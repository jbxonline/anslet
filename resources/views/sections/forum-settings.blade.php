@use('Anslet\Enums\SectionType')
@php
    $forum = $section?->type === SectionType::Forum ? $section->forumSettings : null;
@endphp
<fieldset class="audience-settings forum-settings">
    <legend>Forum settings</legend>
    <input type="hidden" name="forum[allow_user_topics]" value="0">
    <label class="section-active">
        <input type="checkbox" name="forum[allow_user_topics]" value="1" @checked(old('forum.allow_user_topics', $forum?->allow_user_topics))>
        Allow users to create topics
    </label>
    <p class="hint">When off, only admins can start topics. Members can still reply.</p>
    @if ($errors->has('forum') || $errors->has('forum.*'))
        <p class="error" role="alert">{{ $errors->first('forum') ?: $errors->first('forum.*') }}</p>
    @endif
</fieldset>
