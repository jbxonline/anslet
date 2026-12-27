<?php

namespace Anslet\Http\Controllers;

use Anslet\Roles\RoleManager;
use Anslet\Roles\RoleUsers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

readonly class RoleUserController
{
    private const int PER_PAGE = 25;

    public function __construct(private RoleManager $roles) {}

    public function index(Request $request, string $role): View
    {
        $role = $this->roles->forDashboard($role, editing: false);
        $filters = $request->validate([
            'query' => ['nullable', 'string', 'max:200'],
            'membership' => ['in:all,members,others'],
        ]);
        $query = $filters['query'] ?? '';
        $membership = $filters['membership'] ?? 'all';
        $users = RoleUsers::model()::query();
        $key = $users->getModel()->getQualifiedKeyName();
        $members = $this->roles->members($role)->select($key)->getQuery();

        if ($query !== '') {
            $users->where(fn ($users) => $users->whereLike('name', "%$query%")->orWhereLike('email', "%$query%"));
        }
        if ($membership !== 'all') {
            $users->whereIn($key, clone $members, not: $membership === 'others');
        }

        $page = $users->orderBy('name')->orderBy($key)->paginate(self::PER_PAGE)->appends($filters);

        return view('anslet::roles.users', [
            'role' => $role,
            'users' => $page,
            'memberIds' => $members->whereKey($page->getCollection()->pluck($users->getModel()->getKeyName())->all())->pluck($key)->all(),
            'query' => $query,
            'membership' => $membership,
        ]);
    }

    /** @throws Throwable */
    public function update(Request $request, string $role): RedirectResponse
    {
        $role = $this->roles->forDashboard($role, editing: false);
        $model = new (RoleUsers::model());
        $data = $request->validate([
            'action' => ['required', 'in:assign,remove'],
            'users' => ['required', 'array', 'list', 'max:'.self::PER_PAGE],
            'users.*' => ['required', 'distinct', $model->getKeyType() === 'int' ? 'integer' : 'string'],
        ], ['users.required' => 'Select at least one user.']);

        $users = $model->newQuery()->whereKey($data['users'])->get();
        if ($users->count() !== count($data['users'])) {
            throw ValidationException::withMessages(['users' => 'Some selected users are unavailable. Refresh the list and try again.']);
        }

        if ($data['action'] === 'assign') {
            $this->roles->assignMany($users, $role);
        } else {
            $this->roles->removeMany($users, $role);
        }

        return back()->with('anslet.notice', "Memberships updated for $role->display_name.");
    }
}
