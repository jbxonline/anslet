@use('Anslet\Enums\SectionType')
@php
    $forum = $section?->type === SectionType::Forum ? $section->forumSettings : null;
    $allowTopics = old('forum.allow_user_topics', $forum?->allow_user_topics);
@endphp
<fieldset class="audience-settings forum-settings">
    <legend>Forum settings</legend>
    <input type="hidden" name="forum[allow_user_topics]" value="0">
    <label class="section-active">
        <input type="checkbox" name="forum[allow_user_topics]" value="1" @checked($allowTopics)
               @if ($errors->has('forum.allow_user_topics')) aria-invalid="true" aria-describedby="forum-allow-user-topics-error" @endif>
        Allow users to create topics
    </label>
    <x-anslet::form-error name="forum.allow_user_topics" />
    <p class="hint">When off, only admins can start topics. Members can still reply.</p>
    <x-anslet::form-error name="forum" />
</fieldset>
