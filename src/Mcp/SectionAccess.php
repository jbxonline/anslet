<?php

namespace Anslet\Mcp;

use Anslet\Enums\SectionType;
use Anslet\Enums\TicketRole;
use Anslet\Http\Middleware\EnsureAdmin;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\KnowledgeBaseSettings;
use Anslet\Models\McpConnection;
use Anslet\Models\Section;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final readonly class SectionAccess
{
    public function __construct(public Section $section, public Permission $permission) {}

    public static function showMenu(): bool
    {
        return config('anslet.mcp.enabled') === true && (self::available()->isNotEmpty()
            || McpConnection::ownedBy(request()->user())->exists());
    }

    /** @return Collection<int, self> Maximum permission by section ID for the current account. */
    public static function available(): Collection
    {
        $request = request();
        if ($request->attributes->has(self::class.'.available')) {
            return $request->attributes->get(self::class.'.available');
        }

        $user = $request->user();
        $gate = Gate::has('anslet.connect-mcp') ? Gate::forUser($user)->allows('anslet.connect-mcp') : null;
        if (! $user || $gate === false || ! McpConnection::provider()) {
            return collect();
        }

        // Admins can open hidden sections directly, even though the menu omits them.
        $admin = EnsureAdmin::allowed($user);
        $sections = $admin ? Section::inDisplayOrder() : EnsureCanViewSection::visibleSections();
        if (! $admin) {
            $sections->loadMissing('knowledgeBaseSettings');
        }
        $staff = $admin;
        $access = collect();
        foreach ($sections as $section) {
            $permission = match ($section->type) {
                SectionType::KnowledgeBase, SectionType::Documentation => $admin || KnowledgeBaseSettings::canWrite($section, $user)
                    ? Permission::WriteArticles : Permission::ReadArticles,
                SectionType::Faq => Permission::ReadFaqs,
                SectionType::SupportTickets => $admin || EnsureCanViewSection::ticketRole($section) === TicketRole::Agent
                    ? Permission::RespondToTickets : null,
                default => null,
            };
            if ($permission) {
                $access->put($section->id, new self($section, $permission));
                $staff = $staff || in_array($permission, [Permission::WriteArticles, Permission::RespondToTickets], true);
            }
        }

        // The host gate can change eligibility, never the permissions above.
        if (! $staff && ! $gate) {
            $access = collect();
        }
        $request->attributes->set(self::class.'.available', $access);

        return $access;
    }

    public function restrictedTo(string $grant): ?self
    {
        $permission = Permission::tryFrom($grant);
        if (! $permission) {
            return null;
        }

        return match (true) {
            $this->permission->allows($permission) => new self($this->section, $permission),
            $permission->allows($this->permission) => $this,
            default => null,
        };
    }

    /** @return Collection<int, self> Only the sections and operations authorised for this request. */
    public static function current(): Collection
    {
        return request()->attributes->get(self::class, collect());
    }
}
