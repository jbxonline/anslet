<?php

namespace Anslet\Support;

use Anslet\Enums\SectionType;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Anslet\Roles\RoleUsers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

final class TicketAssignments
{
    /** Only build the directory when an admin opens the assignment form. */
    public static function options(Section $section, ?string $current): Collection
    {
        $options = collect();
        $users = RoleUsers::model()::query();
        $users->chunkById(250, function ($batch) use ($section, $current, $options) {
            $agents = EnsureCanViewSection::ticketAgents($section, $batch);
            $ids = $agents->map(fn ($user) => (string) $user->getAuthIdentifier())->reject(fn ($id) => $id === $current);
            $profiles = Profile::participants($ids, null);
            foreach ($ids as $id) {
                /** @var Profile|null $profile */
                $profile = $profiles->get($id);
                $options->put($id, ($profile?->label() ?? 'Agent').' · '.($profile?->handle ? '@'.$profile->handle : '#'.$id));
            }
        });

        return $options->sort(SORT_NATURAL | SORT_FLAG_CASE);
    }

    /** @return Collection<int, string> Eligible authentication identifiers, including dashboard admins. */
    public static function eligibleIds(Section $section, Collection $ids): Collection
    {
        $model = new (RoleUsers::model());
        $accounts = $model->newQuery()->whereIn($model->getAuthIdentifierName(), $ids)->get();

        return EnsureCanViewSection::ticketAgents($section, $accounts)
            ->map(fn ($user) => (string) $user->getAuthIdentifier());
    }

    /**
     * Check distinct open assignees, including accounts deleted or restricted outside Anslet.
     *
     * @throws Throwable
     */
    public static function returnUnavailable(?int $sectionId = null, ?array $userIds = null): void
    {
        $open = Ticket::query()->whereNull('closed_at')->whereNotNull('assignee_id');
        if ($sectionId !== null) {
            $open->where('section_id', $sectionId);
        }
        if ($userIds !== null) {
            $open->whereIn('assignee_id', $userIds);
        }

        $owners = $open->distinct()->get(['section_id', 'assignee_id'])->groupBy('section_id');
        foreach ($owners as $id => $rows) {
            $section = Section::query()->where('type', SectionType::SupportTickets)->findOrFail($id);
            foreach ($rows->pluck('assignee_id')->chunk(250) as $batch) {
                $missing = $batch->diff(self::eligibleIds($section, $batch));
                if ($missing->isEmpty()) {
                    continue;
                }

                DB::transaction(function () use ($id, $missing) {
                    // Recheck under the same locks as a claim, reassignment or closure.
                    $section = Section::query()->lockForUpdate()->findOrFail($id);
                    $lost = $missing->diff(self::eligibleIds($section, $missing));
                    $section->tickets()->whereNull('closed_at')->whereIn('assignee_id', $lost)
                        ->lockForUpdate()->eachById(fn (Ticket $ticket) => $ticket->transferTo(null));
                }, 5);
            }
        }
    }
}
