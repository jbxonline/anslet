@php
    $authors = session()->hasOldInput('type') || session()->hasOldInput('name')
        ? (array) old('knowledge_base.author_roles', [])
        : ($section?->knowledgeBaseSettings?->author_roles ?? []);
@endphp
<fieldset class="audience-settings knowledge-base-settings">
    <legend><span>Knowledge base authors</span><span>Documentation authors</span></legend>
    <p class="hint">Admins manage all articles. Members with a selected role can create, edit and publish their own articles if they can read this section.</p>
    @php($authorError = $errors->first('knowledge_base') ?: $errors->first('knowledge_base.*'))
    <fieldset class="audience-roles" data-field-group
              @if ($authorError) aria-invalid="true" aria-describedby="knowledge-base-error" @endif>
        <legend>Author roles</legend>
        @include('anslet::sections.role-options', [
            'field' => 'knowledge_base[author_roles][]', 'selected' => $authors, 'emptyMessage' => 'Only admins can write articles.',
        ])
    </fieldset>
    <x-anslet::form-error name="knowledge_base" :message="$authorError" />
</fieldset>
