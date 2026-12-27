<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Http\Middleware\EnsureCanManageRoles;
use Anslet\Models\Section;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SectionController
{
    public function index(): View
    {
        return view('anslet::dashboard', [
            'sections' => Section::query()->orderBy('position')->orderBy('id')->get(),
            'canManageRoles' => EnsureCanManageRoles::allowed(),
            'types' => SectionType::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', Rule::enum(SectionType::class)],
        ]);

        $section = Section::add($validated['name'], SectionType::from($validated['type']));

        return to_route('anslet.dashboard')->with('anslet.created', $section->name);
    }
}
