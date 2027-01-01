<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Models\IncomingWebhook;
use Anslet\Models\Section;
use Anslet\Support\FontAwesome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

final class IncomingWebhookController
{
    public function index(Request $request, Section $section): Response
    {
        abort_unless($section->type === SectionType::Channel, 404);
        $webhooks = $section->webhooks()->latest('id')->get();
        $secret = $request->session()->pull('anslet.webhook.'.$section->id);
        $token = $secret ? Crypt::decryptString($secret) : null;
        $issued = $token ? $webhooks->firstWhere('token_hash', '===', hash('sha256', $token)) : null;

        return response()->view('anslet::channel.webhooks', [
            'section' => $section,
            'webhooks' => $webhooks,
            'issued' => $issued,
            'url' => $issued ? route('anslet.webhooks.slack', $token) : null,
            'webhook' => null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function edit(Section $section, IncomingWebhook $webhook): View
    {
        return view('anslet::channel.webhooks', compact('section', 'webhook'));
    }

    /** @throws Throwable */
    public function store(Request $request, Section $section): RedirectResponse
    {
        return $this->issue($section, details: $this->details($request));
    }

    public function update(Request $request, Section $section, IncomingWebhook $webhook): RedirectResponse
    {
        $webhook->update($this->details($request));

        return to_route('anslet.webhooks.index', $section)->with('anslet.webhookStatus', 'Sender updated.');
    }

    /** @throws Throwable */
    public function regenerate(Section $section, IncomingWebhook $webhook): RedirectResponse
    {
        return $this->issue($section, $webhook->id);
    }

    public function destroy(Section $section, IncomingWebhook $webhook): RedirectResponse
    {
        $webhook->delete();

        return to_route('anslet.webhooks.index', $section)->with('anslet.webhookStatus', 'Webhook revoked.');
    }

    private function details(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:100'], ...FontAwesome::rules()], [
            'name.required' => 'Enter the name readers will see on updates.',
        ]);
    }

    /** @throws Throwable */
    private function issue(Section $section, ?int $id = null, array $details = []): RedirectResponse
    {
        $token = DB::transaction(function () use ($section, $id, $details) {
            $channel = Section::query()->where('type', SectionType::Channel)->lockForUpdate()->findOrFail($section->id);
            abort_unless($channel->channelSettings()->lockForUpdate()->firstOrFail()->allow_system, 403);
            /** @var IncomingWebhook $webhook */
            $webhook = $id === null
                ? $channel->webhooks()->make($details)
                : $channel->webhooks()->lockForUpdate()->findOrFail($id);

            return $webhook->issueToken();
        }, 5);

        // Even database-backed sessions should never persist a plaintext webhook URL.
        return to_route('anslet.webhooks.index', $section)->with('anslet.webhook.'.$section->id, Crypt::encryptString($token));
    }
}
