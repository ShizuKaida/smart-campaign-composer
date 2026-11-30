<?php

namespace App\MockProvider\Http;

use App\MockProvider\ProviderMessage;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The provider's inbox page at http://localhost:8081 (D-83): every message it accepted, newest first. No message ever
 * reaches a real person (D-02); this page is where they can be read.
 */
class InboxController
{
    private const PER_PAGE = 20;

    public function __invoke(Request $request): View
    {
        $channel = in_array($request->query('channel'), ['sms', 'email'], true) ? $request->query('channel') : null;
        $campaign = is_string($request->query('campaign')) && $request->query('campaign') !== '' ? $request->query('campaign') : null;

        $messages = ProviderMessage::query()
            ->when($channel !== null, fn ($query) => $query->where('channel', $channel))
            ->when($campaign !== null, fn ($query) => $query->where('campaign_id', $campaign))
            ->latest('accepted_at')
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('mock-provider.inbox', [
            'messages' => $messages,
            'channel' => $channel,
            'campaign' => $campaign,
            'total' => ProviderMessage::query()->count(),
        ]);
    }
}
