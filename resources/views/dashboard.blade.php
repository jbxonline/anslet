@extends('anslet::layout')

@section('title', 'Dashboard')

@section('content')
    <div class="title">
        <h1>Dashboard</h1>
        <a href="#add-section">Choose type</a>
    </div>

    <div class="columns">
        @include('anslet::section-list')
        <div class="panel" id="add-section">
            @include('anslet::sections.type-picker')
        </div>
        @include('anslet::sections.create', ['section' => null])
    </div>
    <script>
        (() => {
            const picker = document.getElementById('add-section');
            const title = document.getElementById('details-title');
            /** @type {HTMLInputElement} */
            const sectionName = document.getElementById('name');
            const selected = picker.querySelector('input:checked');
            if (selected) title.textContent = selected.dataset.label;

            sectionName.addEventListener('input', () => delete sectionName.dataset.suggested);
            picker.addEventListener('change', ({ target }) => {
                title.textContent = target.dataset.label;
                if (target.value === 'support_home' && !sectionName.value.trim()) {
                    sectionName.value = target.dataset.label;
                    sectionName.dataset.suggested = 'true';
                } else if (sectionName.dataset.suggested) {
                    sectionName.value = '';
                    delete sectionName.dataset.suggested;
                }

                if (!target.matches(':focus-visible')) {
                    sectionName.focus({ preventScroll: true });
                    title.scrollIntoView({ block: 'nearest' });
                }
            });
        })();
    </script>
@endsection
