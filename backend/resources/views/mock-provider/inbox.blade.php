{{-- The mock provider's inbox (D-83): self-contained, no JavaScript, no external assets. --}}
@php
    $filterUrl = fn (?string $channelFilter, ?string $campaignFilter): string => url('/').(
        ($query = http_build_query(array_filter(['channel' => $channelFilter, 'campaign' => $campaignFilter], fn ($value) => $value !== null && $value !== ''))) !== '' ? '?'.$query : ''
    );
    $filtered = $channel !== null || $campaign !== null;
@endphp
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gelen kutusu · Mock Provider</title>
    <style>
        :root {
            --bg: #f4f5f7;
            --surface: #ffffff;
            --text: #1f2430;
            --muted: #667085;
            --border: #e1e4ea;
            --accent: #3b5bdb;
            --accent-strong: #2f4ac0;
            --accent-soft: #e8edff;
            --sms: #0b7a53;
            --sms-soft: #e0f5ec;
            --email: #a35200;
            --email-soft: #fff0dc;
            --bubble: #eef1f6;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
        }
        a { color: var(--accent); }
        .wrap { max-width: 860px; margin: 0 auto; padding: 24px 16px 48px; }

        header { margin-bottom: 20px; }
        .head-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        h1 { margin: 0; font-size: 22px; line-height: 1.3; }
        .note { margin: 6px 0 0; color: var(--muted); }
        .total { margin: 8px 0 0; font-weight: 600; }

        .btn {
            display: inline-flex; align-items: center; justify-content: center;
            min-height: 36px; padding: 0 14px;
            border: 1px solid var(--border); border-radius: 8px;
            background: var(--surface); color: var(--text);
            font: inherit; text-decoration: none; cursor: pointer;
        }
        .btn:hover { border-color: var(--accent); }
        .btn-primary { background: var(--accent); border-color: var(--accent); color: #fff; }
        .btn-disabled { color: var(--muted); background: transparent; cursor: default; pointer-events: none; }

        .filters {
            display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px;
            padding: 12px 14px; margin-bottom: 20px;
            background: var(--surface); border: 1px solid var(--border); border-radius: 12px;
        }
        .seg { display: flex; gap: 6px; flex-wrap: wrap; }
        .seg a {
            display: inline-flex; align-items: center; gap: 6px; min-height: 36px; padding: 0 14px;
            border: 1px solid var(--border); border-radius: 999px;
            color: var(--text); text-decoration: none;
        }
        .seg a[aria-current="true"] { background: var(--accent-soft); border-color: var(--accent); color: var(--accent); font-weight: 600; }
        .campaign-form { display: flex; gap: 8px; flex: 1 1 280px; }
        .campaign-form input[type="text"] {
            flex: 1 1 auto; min-width: 0; min-height: 36px; padding: 0 12px;
            border: 1px solid var(--border); border-radius: 8px; font: inherit; color: var(--text); background: var(--surface);
        }
        .clear { white-space: nowrap; }

        .list { display: grid; gap: 12px; margin: 0; padding: 0; list-style: none; }
        .card {
            background: var(--surface); border: 1px solid var(--border); border-radius: 12px;
            padding: 14px 16px; overflow-wrap: anywhere;
        }
        .icon {
            width: 16px; height: 16px; flex: none;
            fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round;
        }

        .card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
        .campaign { min-width: 0; margin: 0; font-size: 16px; font-weight: 700; line-height: 1.4; }
        .campaign a { color: var(--text); text-decoration: none; }
        .campaign a:hover { color: var(--accent); text-decoration: underline; }
        .campaign-none { color: var(--muted); font-weight: 600; }
        .time { flex: none; padding-top: 2px; color: var(--muted); font-size: 13px; white-space: nowrap; font-variant-numeric: tabular-nums; }

        .meta { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; margin-top: 8px; }
        .badge {
            display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 999px;
            font-size: 12px; font-weight: 700; letter-spacing: .03em; text-transform: uppercase;
        }
        .badge .icon { width: 14px; height: 14px; }
        .badge-sms { background: var(--sms-soft); color: var(--sms); }
        .badge-email { background: var(--email-soft); color: var(--email); }
        .to { font-weight: 600; }
        .sub { margin-top: 4px; color: var(--muted); }
        .key { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; }

        .bubble {
            margin: 12px 0 0; padding: 10px 14px; max-width: 560px;
            background: var(--bubble); border-radius: 16px 16px 16px 4px;
            white-space: pre-wrap;
        }
        .count { margin-top: 4px; color: var(--muted); font-size: 12px; }
        .subject { margin: 12px 0 0; font-weight: 700; }
        .preheader { margin: 2px 0 0; color: var(--muted); }

        details { margin-top: 12px; }
        /* The email's button sits at the card's bottom right; the email opens below it. */
        summary {
            display: flex; align-items: center; gap: 6px; width: fit-content; min-height: 38px; margin-left: auto; padding: 0 16px;
            background: var(--accent); border: 1px solid var(--accent); border-radius: 8px;
            color: #fff; font-weight: 600; cursor: pointer; list-style: none; user-select: none;
        }
        summary::-webkit-details-marker { display: none; }
        summary:hover { background: var(--accent-strong); border-color: var(--accent-strong); }
        summary:focus-visible { outline: 3px solid var(--accent-soft); outline-offset: 2px; }
        summary .chevron { transition: transform .15s ease; }
        details[open] summary .chevron { transform: rotate(180deg); }
        .when-open, details[open] .when-closed { display: none; }
        details[open] .when-open { display: inline; }
        iframe {
            display: block; width: 100%; height: 500px; margin-top: 10px;
            border: 1px solid var(--border); border-radius: 8px; background: #fff;
        }

        .empty {
            padding: 32px 16px; text-align: center; color: var(--muted);
            background: var(--surface); border: 1px dashed var(--border); border-radius: 12px;
        }

        .pager { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 20px; }
        .pager .page { color: var(--muted); text-align: center; }

        @media (max-width: 767px) {
            .wrap { padding: 16px 16px 40px; }
            h1 { font-size: 19px; }
            .btn, .seg a, summary, .campaign-form input[type="text"] { min-height: 44px; }
            .filters { flex-direction: column; align-items: stretch; }
            .seg a { flex: 1 1 auto; justify-content: center; }
            .campaign-form { flex-basis: auto; }
            .clear { align-self: flex-start; display: inline-flex; align-items: center; min-height: 44px; }
            .bubble { max-width: none; }
            iframe { height: 420px; }
            .pager .btn { flex: 0 0 auto; }
        }
    </style>
</head>
<body>
<svg width="0" height="0" style="position: absolute" aria-hidden="true" focusable="false">
    <symbol id="icon-sms" viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></symbol>
    <symbol id="icon-email" viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></symbol>
    <symbol id="icon-chevron" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
</svg>
<div class="wrap">
    <header>
        <div class="head-row">
            <h1>Mock Provider · Gelen kutusu</h1>
            <a class="btn" href="{{ $messages->url($messages->currentPage()) }}">Yenile</a>
        </div>
        <p class="note">Bu sahte bir sağlayıcıdır; buradaki mesajlar hiçbir gerçek kişiye ulaşmaz.</p>
        <p class="total">Toplam {{ $total }} mesaj</p>
    </header>

    <section class="filters" aria-label="Filtreler">
        <nav class="seg" aria-label="Kanal">
            <a href="{{ $filterUrl(null, $campaign) }}" @if ($channel === null) aria-current="true" @endif>Tümü</a>
            <a href="{{ $filterUrl('sms', $campaign) }}" @if ($channel === 'sms') aria-current="true" @endif><svg class="icon" aria-hidden="true"><use href="#icon-sms"/></svg>SMS</a>
            <a href="{{ $filterUrl('email', $campaign) }}" @if ($channel === 'email') aria-current="true" @endif><svg class="icon" aria-hidden="true"><use href="#icon-email"/></svg>Email</a>
        </nav>
        <form class="campaign-form" method="get" action="{{ url('/') }}">
            @if ($channel !== null)
                <input type="hidden" name="channel" value="{{ $channel }}">
            @endif
            <input type="text" name="campaign" value="{{ $campaign }}" placeholder="Kampanya ID" aria-label="Kampanya ID" autocomplete="off">
            <button class="btn btn-primary" type="submit">Filtrele</button>
        </form>
        @if ($filtered)
            <a class="clear" href="{{ url('/') }}">Filtreleri temizle</a>
        @endif
    </section>

    @if ($messages->isEmpty())
        <div class="empty">
            @if ($filtered)
                Bu filtrelere uyan mesaj yok. Filtreleri temizleyerek tüm mesajları görebilirsiniz.
            @else
                Henüz hiç mesaj gelmedi.
            @endif
        </div>
    @else
        <ul class="list">
            @foreach ($messages as $message)
                @php
                    // The application sends the campaign's name, null when it has none (D-44). Messages accepted
                    // before it did so have no name field, only the ID.
                    $campaignName = $message->metadata['campaign_name'] ?? null;
                    $named = is_array($message->metadata) && array_key_exists('campaign_name', $message->metadata);
                    $campaignTitle = match (true) {
                        ! $named => $message->campaign_id,
                        is_string($campaignName) && $campaignName !== '' => $campaignName,
                        default => 'Adsız kampanya',
                    };
                    $sms = $message->channel === 'sms';
                @endphp
                <li class="card">
                    <div class="card-head">
                        <h2 class="campaign">
                            @if ($message->campaign_id)
                                <a @class(['key' => ! $named]) href="{{ $filterUrl($channel, $message->campaign_id) }}" title="Bu kampanyanın mesajlarını göster">{{ $campaignTitle }}</a>
                            @else
                                <span class="campaign-none">Kampanyasız mesaj</span>
                            @endif
                        </h2>
                        <time class="time" datetime="{{ $message->accepted_at->toIso8601String() }}">{{ $message->accepted_at->setTimezone('Europe/Istanbul')->format('d.m.Y H:i:s') }}</time>
                    </div>
                    <div class="meta">
                        <span class="badge {{ $sms ? 'badge-sms' : 'badge-email' }}"><svg class="icon" aria-hidden="true"><use href="{{ $sms ? '#icon-sms' : '#icon-email' }}"/></svg>{{ $sms ? 'SMS' : 'Email' }}</span>
                        <span class="to">{{ $message->to }}</span>
                    </div>
                    <div class="sub key">{{ $message->idempotency_key }}</div>

                    @if ($sms)
                        <p class="bubble">{{ $message->text }}</p>
                        <div class="count">{{ mb_strlen((string) $message->text) }} karakter</div>
                    @else
                        <p class="subject">{{ $message->subject }}</p>
                        @if ($message->preheader)
                            <p class="preheader">{{ $message->preheader }}</p>
                        @endif
                        <details>
                            <summary>
                                <span class="when-closed">Email'i göster</span><span class="when-open">Email'i gizle</span>
                                <svg class="icon chevron" aria-hidden="true"><use href="#icon-chevron"/></svg>
                            </summary>
                            <iframe sandbox="" loading="lazy" title="Email önizlemesi" srcdoc="{{ $message->html }}"></iframe>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>

        <nav class="pager" aria-label="Sayfalama">
            @if ($messages->previousPageUrl())
                <a class="btn" href="{{ $messages->previousPageUrl() }}">&larr; Önceki</a>
            @else
                <span class="btn btn-disabled">&larr; Önceki</span>
            @endif
            <span class="page">Sayfa {{ $messages->currentPage() }} / {{ $messages->lastPage() }}</span>
            @if ($messages->nextPageUrl())
                <a class="btn" href="{{ $messages->nextPageUrl() }}">Sonraki &rarr;</a>
            @else
                <span class="btn btn-disabled">Sonraki &rarr;</span>
            @endif
        </nav>
    @endif
</div>
</body>
</html>
