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
            const menu = document.getElementById('navigation');
            menu.addEventListener('change', () => menu.dataset.selected = 'true');
            const showType = type => {
                title.textContent = type.dataset.label;
                if (!menu.hasAttribute('data-selected')) menu.value = type.dataset.menuDefault;
            };
            const selected = picker.querySelector('input:checked');
            if (selected) showType(selected);

            sectionName.addEventListener('input', () => delete sectionName.dataset.suggested);
            picker.addEventListener('change', ({ target }) => {
                showType(target);
                if (['support_home', 'support_tickets', 'direct_messages'].includes(target.value) && (!sectionName.value.trim() || sectionName.dataset.suggested)) {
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
