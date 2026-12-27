<?php

namespace Anslet\Http\Controllers;

use Anslet\Roles\RoleManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

readonly class RoleController
{
    public function __construct(private RoleManager $roles) {}

    public function index(): View
    {
        return view('anslet::roles.index', [
            'roles' => $this->roles->all(),
            'spatie' => config('anslet.roles.driver') === 'spatie',
        ]);
    }

    public function create(): View
    {
        return view('anslet::roles.form', ['role' => null]);
    }

    /** @throws Throwable */
    public function store(Request $request): RedirectResponse
    {
        if (config('anslet.roles.driver') === 'spatie') {
            $request->validate(['name' => 'required']);
        }

        $role = $this->roles->create($request->only('name', 'display_name', 'color', 'icon'));

        return to_route('anslet.roles.index')->with('anslet.notice', "Added $role->display_name.");
    }

    public function edit(string $role): View
    {
        return view('anslet::roles.form', ['role' => $this->roles->forDashboard($role)]);
    }

    /** @throws Throwable */
    public function update(Request $request, string $role): RedirectResponse
    {
        $role = $this->roles->forDashboard($role);
        $details = $request->only('name', 'display_name', 'color', 'icon');
        // Saving presentation settings must not undo a host rename made while the form was open.
        if ($role->name !== null && $request->filled('original_name') && $request->input('original_name') === $request->input('name')) {
            unset($details['name']);
        }
        $role = $this->roles->update($role, $details);

        return to_route('anslet.roles.index')->with('anslet.notice', "Updated $role->display_name.");
    }

    public function confirmDeletion(string $role): View
    {
        return view('anslet::roles.delete', ['role' => $this->roles->forDashboard($role)]);
    }

    /** @throws Throwable */
    public function destroy(string $role): RedirectResponse
    {
        $role = $this->roles->forDashboard($role);
        $this->roles->delete($role);

        return to_route('anslet.roles.index')->with('anslet.notice', "Deleted $role->display_name.");
    }
}
