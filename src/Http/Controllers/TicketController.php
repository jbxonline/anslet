<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Enums\TicketRole;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Anslet\Models\TicketMessage;
use Anslet\Roles\RoleUsers;
use Anslet\Support\ConversationContext;
use Anslet\Support\MessageHistory;
use Anslet\Support\MessageMarkdown;
use Anslet\Support\Profile;
use Anslet\Support\TicketAssignments;
use Anslet\TicketEmail\Notice;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class TicketController
{
    /** @throws Throwable */
    public function index(Request $request, Section $section): View
    {
        $role = $this->role($section);
        $boxes = $role->boxes();
        $box = $request->query('box', array_key_first($boxes));
        abort_unless(is_string($box) && isset($boxes[$box]), 404);

        if (in_array($box, ['inbox', 'assigned'], true)) {
            TicketAssignments::returnUnavailable($section->id);
        }

        $userId = (string) $request->user()->getAuthIdentifier();
        $query = Ticket::inBox($section, $role, $userId, $box);
        $agents = null;
        $agent = $request->query('agent');
        if ($role === TicketRole::Admin && in_array($box, ['assigned', 'closed'], true)) {
            $ids = (clone $query)->whereNotNull('assignee_id')->distinct()->pluck('assignee_id');
            $profiles = Profile::participants($ids, $request->user());
            $agents = $ids->mapWithKeys(fn ($id) => [$id => ($profiles[$id] ?? null)?->label() ?? "Agent #$id"])->sort();
            abort_unless($agent === null || is_string($agent), 404);
            if ($agent !== null) {
                $query->where('assignee_id', $agent);
            }
        } else {
            abort_if($agent !== null, 403);
        }
        $tickets = $query
            ->withExists(['readers as is_read' => Ticket::readBy($userId)])
            ->latest('updated_at')->latest('id')->simplePaginate(20)->appends(compact('box', 'agent'));

        return view('anslet::tickets.index', [
            'section' => $section,
            'role' => $role,
            'box' => $box,
            'agents' => $agents,
            'agent' => $agent,
            'tickets' => $tickets,
            'authors' => Profile::participants($tickets->getCollection()->pluck('poster_id'), $request->user()),
        ]);
    }

    public function create(Request $request, Section $section): View
    {
        abort_unless($this->role($section) === TicketRole::Poster, 403);

        return view('anslet::tickets.create', [
            'section' => $section,
            'context' => ConversationContext::fingerprint($request, $section),
        ]);
    }

    /** @throws Throwable */
    public function store(Request $request, Section $section): RedirectResponse
    {
        $ticket = DB::transaction(function () use ($request, $section) {
            $section = Section::query()->lockForUpdate()->findOrFail($section->id);
            abort_unless($this->role($section) === TicketRole::Poster, 403);
            ConversationContext::check($request, $section);
            $input = $request->validate([
                'title' => ['required', 'string', 'max:160', 'not_regex:/[\r\n]/', 'regex:/[^\s\p{Z}\p{Cf}]/u'],
                'message' => TicketMessage::bodyRules(),
            ], ['title.regex' => 'Enter a ticket title.', 'title.not_regex' => 'Keep the title on one line.']);
            $userId = (string) $request->user()->getAuthIdentifier();
            $ticket = new Ticket([
                'poster_id' => $userId, 'title' => $input['title'], 'last_activity_at' => now(),
            ]);
            $section->tickets()->save($ticket);
            $ticket->appendMessage($input['message'], $userId);
            Notice::Received->queue($ticket, $section->ticketSettings);

            return $ticket;
        }, 5);

        return to_route('anslet.tickets.show', [$section, $ticket]);
    }

    public function show(Request $request, Section $section, string $ticket): View
    {
        $role = $this->role($section);
        $userId = (string) $request->user()->getAuthIdentifier();
        /** @var Ticket $ticket */
        $ticket = Ticket::visibleTo($section, $role, $userId)->findOrFail($ticket);
        // An agent reading the shared inbox must not receive later replies after someone else claims it.
        $page = MessageHistory::page($request, $ticket->messages()->where('id', '<=', $ticket->last_message_id));
        $messages = $page->getCollection()->reverse();
        if ($messages->isNotEmpty()) {
            $ticket->markRead($userId, $messages->last()->id);
        }

        return view('anslet::tickets.show', [
            'section' => $section,
            'ticket' => $ticket,
            'role' => $role,
            'box' => $ticket->boxFor($role, $userId),
            'canReply' => $ticket->canParticipate($role, $userId),
            'agentOptions' => $role === TicketRole::Admin && ! $ticket->closed_at && $request->boolean('reassign')
                ? TicketAssignments::options($section, $ticket->assignee_id) : null,
            'page' => $page,
            'messages' => $messages,
            'authors' => Profile::participants($messages->pluck('user_id')->push($ticket->assignee_id)->filter(fn ($id) => $id !== null), $request->user()),
            'markdown' => new MessageMarkdown,
            'context' => ConversationContext::fingerprint($request, $section, $ticket->id),
        ]);
    }

    /** @throws Throwable */
    public function reply(Request $request, Section $section, string $ticket): RedirectResponse
    {
        return $this->change($request, $section, $ticket, function (Ticket $ticket, TicketRole $role, string $userId, Section $section) use ($request) {
            abort_if($ticket->closed_at !== null, 409);
            abort_unless($ticket->canParticipate($role, $userId), 403);
            $input = $request->validate(['message' => TicketMessage::bodyRules()]);
            $ticket->appendMessage($input['message'], $userId);
            if ($role !== TicketRole::Poster) {
                Notice::Reply->queue($ticket, $section->ticketSettings);
            }
        });
    }

    /** @throws Throwable */
    public function update(Request $request, Section $section, string $ticket): RedirectResponse
    {
        return $this->change($request, $section, $ticket, function (Ticket $ticket, TicketRole $role, string $userId, Section $section) use ($request) {
            $action = $request->validate(['action' => ['required', 'in:assign,reassign,unassign,close,reopen']])['action'];

            if ($action === 'reopen') {
                abort_unless($role === TicketRole::Poster, 403);
                abort_unless($ticket->closed_at !== null, 409);
                $ticket->reopen();

                return;
            }

            abort_if($ticket->closed_at !== null, 409);
            if ($action === 'reassign' || $action === 'unassign') {
                abort_unless($role === TicketRole::Admin, 403);
                $this->transfer($request, $section, $ticket, $action);

                return;
            }

            if ($action === 'assign') {
                abort_if($role === TicketRole::Poster, 403);
                abort_if($ticket->assignee_id !== null, 409);
                $ticket->assignee_id = $userId;
                $ticket->recordActivity();
            } else {
                abort_unless($ticket->canParticipate($role, $userId), 403);
                $ticket->closed_at = now();
            }
            $ticket->save();
            if ($action === 'assign') {
                Notice::Assigned->queue($ticket, $section->ticketSettings);
            }
        });
    }

    private function transfer(Request $request, Section $section, Ticket $ticket, string $action): void
    {
        // An admin working from a stale form must not overwrite another agent's claim.
        abort_if($request->has('previous_assignee') && $request->input('previous_assignee') !== $ticket->assignee_id, 409);

        if ($action === 'unassign') {
            abort_if($ticket->assignee_id === null, 409);
            $ticket->transferTo(null);

            return;
        }

        $model = new (RoleUsers::model());
        $field = $model->getAuthIdentifierName() === $model->getKeyName() && $model->getKeyType() === 'int'
            ? 'integer' : 'string';
        $input = $request->validate(['assignee_id' => ['required', $field]], ['assignee_id.required' => 'Choose an agent.']);
        $target = (string) $input['assignee_id'];
        if ($target === $ticket->assignee_id || ! TicketAssignments::eligibleIds($section, collect([$target]))->containsStrict($target)) {
            throw ValidationException::withMessages(['assignee_id' => 'Choose another agent who can access this section.']);
        }

        $notice = $ticket->assignee_id === null ? Notice::Assigned : Notice::Reassigned;
        $ticket->transferTo($target);
        $notice->queue($ticket, $section->ticketSettings);
    }

    /** @throws Throwable */
    private function change(Request $request, Section $section, string $ticket, Closure $change): RedirectResponse
    {
        DB::transaction(function () use ($request, $section, $ticket, $change) {
            $section = Section::query()->lockForUpdate()->findOrFail($section->id);
            $role = $this->role($section);
            $userId = (string) $request->user()->getAuthIdentifier();
            /** @var Ticket $ticket */
            $ticket = Ticket::visibleTo($section, $role, $userId)->lockForUpdate()->findOrFail($ticket);
            ConversationContext::check($request, $section, $ticket->id);
            $change($ticket, $role, $userId, $section);
        }, 5);

        return to_route('anslet.tickets.show', [$section, $ticket]);
    }

    private function role(Section $section): TicketRole
    {
        abort_unless($section->type === SectionType::SupportTickets, 404);
        abort_unless(EnsureCanViewSection::allowed($section), 403);

        return EnsureCanViewSection::ticketRole($section) ?? abort(403);
    }
}
