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
        /* The same look as the marketer app (D-89), copied here because the provider uses nothing of the app (D-44). */
        :root {
            --bg: #f4f5f7;
            --surface: #ffffff;
            --soft: #f6f7f9;
            --text: #1f2329;
            --muted: #667085;
            --border: #e8eaee;
            --accent: #f27a1a;
            --accent-strong: #c26215;
            --accent-soft: #fef2e8;
            --sms: #0b7a53;
            --sms-soft: #e3f5ec;
            --email: #2f5fb3;
            --email-soft: #e8eefb;
            --shadow: 0 1px 2px rgb(16 24 40 / 4%), 0 6px 20px rgb(16 24 40 / 6%);
            --radius: 16px;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
        }
        a { color: var(--accent-strong); }

        .topbar {
            display: flex; align-items: center; gap: 10px; padding: 12px 24px;
            background: var(--surface); box-shadow: 0 1px 0 var(--border);
        }
        .brand { font-weight: 800; color: var(--accent); letter-spacing: -.01em; }
        .tag-fake {
            padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 700;
            background: var(--accent-soft); color: var(--accent-strong);
        }
        .wrap { max-width: 1280px; margin: 0 auto; padding: 24px 16px 48px; }

        header { margin-bottom: 16px; }
        .head-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        h1 { margin: 0; font-size: 22px; line-height: 1.3; }
        .note { margin: 4px 0 0; color: var(--muted); }
        .total { margin: 0; font-weight: 600; }
        .total b { color: var(--accent); font-size: 18px; }

        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            min-height: 38px; padding: 0 16px;
            border: 1px solid var(--border); border-radius: 10px;
            background: var(--surface); color: var(--text);
            font: inherit; font-weight: 600; text-decoration: none; cursor: pointer;
            transition: border-color .15s ease, background-color .15s ease;
        }
        .btn:hover { border-color: var(--accent); color: var(--accent-strong); }
        .btn-primary { background: var(--accent); border-color: var(--accent); color: #fff; }
        .btn-primary:hover { background: var(--accent-strong); border-color: var(--accent-strong); color: #fff; }
        .btn-disabled { color: var(--muted); background: transparent; border-color: transparent; cursor: default; pointer-events: none; }
        .btn:focus-visible, .seg a:focus-visible, summary:focus-visible, .campaign a:focus-visible {
            outline: 2px solid var(--accent); outline-offset: 2px;
        }

        .filters {
            display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px;
            padding: 14px 16px; margin-bottom: 20px;
            background: var(--surface); border-radius: var(--radius); box-shadow: var(--shadow);
        }
        .seg { display: flex; gap: 6px; flex-wrap: wrap; padding: 4px; background: var(--soft); border-radius: 12px; }
        .seg a {
            display: inline-flex; align-items: center; gap: 6px; min-height: 34px; padding: 0 14px;
            border-radius: 9px; color: var(--muted); font-weight: 600; text-decoration: none;
        }
        .seg a:hover { color: var(--text); }
        .seg a[aria-current="true"] { background: var(--surface); color: var(--accent-strong); box-shadow: 0 1px 3px rgb(16 24 40 / 10%); }
        .campaign-form { display: flex; gap: 8px; flex: 1 1 280px; }
        .campaign-form input[type="text"] {
            flex: 1 1 auto; min-width: 0; min-height: 38px; padding: 0 12px;
            border: 1px solid var(--border); border-radius: 10px; font: inherit; color: var(--text); background: var(--surface);
        }
        .campaign-form input[type="text"]:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-soft); }
        .clear { white-space: nowrap; font-weight: 600; }

        /* Two columns of messages on wide screens, newest first from left to right. */
        .list {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 460px), 1fr)); gap: 16px;
            align-items: start; margin: 0; padding: 0; list-style: none;
        }
        .card {
            background: var(--surface); border-radius: var(--radius); box-shadow: var(--shadow);
            padding: 18px 20px; overflow-wrap: anywhere; min-width: 0;
        }
        .icon {
            width: 16px; height: 16px; flex: none;
            fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round;
        }

        .card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
        .campaign { min-width: 0; margin: 0; font-size: 16px; font-weight: 700; line-height: 1.4; }
        .campaign a { color: var(--text); text-decoration: none; border-radius: 4px; }
        .campaign a:hover { color: var(--accent-strong); }
        .campaign-none { color: var(--muted); font-weight: 600; }
        .time { flex: none; padding-top: 2px; color: var(--muted); font-size: 13px; white-space: nowrap; font-variant-numeric: tabular-nums; }

        .meta { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin-top: 8px; }
        .badge {
            display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 999px;
            font-size: 12px; font-weight: 700; letter-spacing: .03em; text-transform: uppercase;
        }
        .badge .icon { width: 14px; height: 14px; }
        .badge-sms { background: var(--sms-soft); color: var(--sms); }
        .badge-email { background: var(--email-soft); color: var(--email); }
        .recipient-name { font-weight: 700; }
        .to { color: var(--muted); font-weight: 600; }
        .sub { margin-top: 4px; color: var(--muted); }
        .key { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; }

        .bubble {
            margin: 14px 0 0; padding: 12px 16px; max-width: 560px;
            background: var(--accent-soft); border-radius: 18px 18px 18px 6px;
            white-space: pre-wrap;
        }
        .count { margin-top: 6px; color: var(--muted); font-size: 12px; }
        .subject { margin: 14px 0 0; font-weight: 700; }
        .preheader { margin: 2px 0 0; color: var(--muted); }

        details { margin-top: 14px; }
        /* The email's button sits at the card's bottom right; the email opens below it. */
        summary {
            display: flex; align-items: center; gap: 6px; width: fit-content; min-height: 38px; margin-left: auto; padding: 0 16px;
            background: var(--accent); border: 1px solid var(--accent); border-radius: 10px;
            color: #fff; font-weight: 600; cursor: pointer; list-style: none; user-select: none;
            transition: background-color .15s ease;
        }
        summary::-webkit-details-marker { display: none; }
        summary:hover { background: var(--accent-strong); border-color: var(--accent-strong); }
        summary .chevron { transition: transform .15s ease; }
        details[open] summary .chevron { transform: rotate(180deg); }
        .when-open, details[open] .when-closed { display: none; }
        details[open] .when-open { display: inline; }
        iframe {
            display: block; width: 100%; height: 500px; margin-top: 12px;
            border: 0; border-radius: 12px; background: var(--soft);
        }

        .empty {
            padding: 40px 16px; text-align: center; color: var(--muted);
            background: var(--surface); border-radius: var(--radius); box-shadow: var(--shadow);
        }

        .pager { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 20px; }
        .pager .page { color: var(--muted); text-align: center; }

        @media (prefers-reduced-motion: reduce) {
            .btn, summary, summary .chevron { transition: none; }
        }

        @media (max-width: 767px) {
            .topbar { padding: 10px 16px; }
            .wrap { padding: 16px 16px 40px; }
            h1 { font-size: 19px; }
            .btn, .seg a, summary, .campaign-form input[type="text"] { min-height: 44px; }
            .filters { flex-direction: column; align-items: stretch; }
            .seg a { flex: 1 1 auto; justify-content: center; }
            .campaign-form { flex-basis: auto; }
            .clear { align-self: flex-start; display: inline-flex; align-items: center; min-height: 44px; }
            .card { padding: 14px 16px; }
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
<div class="topbar">
    <span class="brand">Mock Provider</span>
    <span class="tag-fake">Sahte sağlayıcı</span>
</div>
<div class="wrap">
    <header>
        <div class="head-row">
            <div>
                <h1>Mock Provider · Gelen kutusu</h1>
                <p class="note">Bu sahte bir sağlayıcıdır; buradaki mesajlar hiçbir gerçek kişiye ulaşmaz.</p>
            </div>
            <div class="head-row">
                <p class="total">Toplam <b>{{ $total }}</b> mesaj</p>
                <a class="btn" href="{{ $messages->url($messages->currentPage()) }}">Yenile</a>
            </div>
        </div>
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
                    // The application sends the recipient's name too; older messages have only the address.
                    $recipientName = is_string($message->metadata['recipient_name'] ?? null) && $message->metadata['recipient_name'] !== ''
                        ? $message->metadata['recipient_name']
                        : null;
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
                        @if ($recipientName !== null)
                            <span class="recipient-name">{{ $recipientName }}</span>
                        @endif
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
