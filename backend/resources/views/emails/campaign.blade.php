{{--
    Campaign email template (D-32). Every text below is already personalized and is escaped here; Claude never writes
    HTML. Tables and inline styles keep the layout intact in email clients. Changing the output means changing the
    template version in MessageRenderer (D-41).
--}}
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f5f7;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $preheader }}</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f5f7;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                       style="max-width:600px;background:#ffffff;border-radius:16px;font-family:Arial,Helvetica,sans-serif;color:#1f2329;">
                    <tr>
                        <td style="padding:20px 32px;border-bottom:3px solid #f27a1a;font-size:20px;font-weight:bold;color:#f27a1a;">
                            {{ config('shop.name') }}
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:32px 32px 8px;">
                            <h1 style="margin:0 0 16px;font-size:24px;line-height:1.3;color:#1f2329;">{{ $headline }}</h1>
                            @foreach ($paragraphs as $paragraph)
                                <p style="margin:0 0 16px;font-size:16px;line-height:1.6;">{{ $paragraph }}</p>
                            @endforeach
                        </td>
                    </tr>
                    @if ($products !== [])
                        @php
                            // Cards are inline blocks in a centered cell: two side by side in a 600 px email (with room to spare for a narrower pane), one per line on a phone, always centered (D-23).
                            $cells = array_map(fn ($product) => ['product' => $product], $products);

                            if ($moreProducts > 0) {
                                $cells[] = ['more' => $moreProducts];
                            }
                        @endphp
                        <tr>
                            <td align="center" style="padding:0 24px 8px;font-size:0;line-height:0;text-align:center;">
                                @foreach ($cells as $cell)
                                    <div style="display:inline-block;width:100%;max-width:250px;vertical-align:top;font-size:16px;line-height:normal;text-align:left;">
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                            <tr>
                                                <td valign="top" style="padding:8px;">
                                                    @isset($cell['product'])
                                                        <a href="{{ $cell['product']->url }}" style="display:block;text-decoration:none;color:#1f2329;">
                                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                                                                   style="border:1px solid #e8eaee;border-radius:12px;">
                                                                <tr>
                                                                    <td style="padding:0;background:#f6f7f9;border-radius:12px 12px 0 0;">
                                                                        {{-- The offer badge sits on the image's corner; a client without positioning shows it above the image (D-92). --}}
                                                                        <div style="position:relative;overflow:hidden;padding:12px;border-radius:12px 12px 0 0;text-align:center;">
                                                                            @if ($offer->type === \App\Enums\OfferType::BuyXPayY)
                                                                                <div style="position:absolute;top:18px;right:-38px;width:150px;padding:5px 0;transform:rotate(45deg);background:#e5484d;color:#ffffff;font-size:12px;font-weight:bold;line-height:1.2;text-align:center;letter-spacing:.04em;text-transform:uppercase;box-shadow:0 2px 4px rgba(0,0,0,.15);">{{ $offer->label() }}</div>
                                                                            @elseif ($offer->type === \App\Enums\OfferType::Percent)
                                                                                <div style="position:absolute;top:10px;left:10px;padding:4px 8px;border-radius:999px;background:#e5484d;color:#ffffff;font-size:12px;font-weight:bold;line-height:1.2;">%{{ $offer->percent }}</div>
                                                                            @endif
                                                                            <img src="{{ $cell['product']->imageUrl }}" alt="{{ $cell['product']->name }}" width="200"
                                                                                 style="display:block;width:100%;max-width:200px;height:auto;margin:0 auto;border:0;">
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                                <tr>
                                                                    <td style="padding:10px 12px 12px;">
                                                                        <div style="font-size:14px;line-height:1.4;font-weight:bold;">{{ $cell['product']->name }}</div>
                                                                        @if (($discounted = $offer->priceAfter($cell['product']->price)) !== null)
                                                                            <div style="margin-top:4px;font-size:13px;color:#667085;text-decoration:line-through;">
                                                                                {{ number_format($cell['product']->price, 2, ',', '.') }} TL
                                                                            </div>
                                                                            <div style="font-size:15px;font-weight:bold;color:#f27a1a;">
                                                                                {{ number_format($discounted, 2, ',', '.') }} TL
                                                                            </div>
                                                                        @else
                                                                            <div style="margin-top:4px;font-size:15px;font-weight:bold;color:#f27a1a;">
                                                                                {{ number_format($cell['product']->price, 2, ',', '.') }} TL
                                                                            </div>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                            </table>
                                                        </a>
                                                    @else
                                                        <a href="{{ $link }}" style="display:block;text-decoration:none;">
                                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                                                                   style="background:#fef2e8;border-radius:12px;">
                                                                <tr>
                                                                    <td align="center" style="padding:48px 12px;">
                                                                        <div style="font-size:32px;line-height:1;font-weight:bold;color:#f27a1a;">+{{ $cell['more'] }}</div>
                                                                        <div style="margin-top:8px;font-size:14px;color:#1f2329;">ürün daha</div>
                                                                    </td>
                                                                </tr>
                                                            </table>
                                                        </a>
                                                    @endisset
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                @endforeach
                            </td>
                        </tr>
                    @endif
                    <tr>
                        <td align="center" style="padding:8px 32px 32px;">
                            <a href="{{ $link }}"
                               style="display:inline-block;padding:14px 32px;background:#f27a1a;color:#ffffff;font-size:16px;font-weight:bold;text-decoration:none;border-radius:10px;">
                                {{ $buttonText }}
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 32px;background:#f6f7f9;border-radius:0 0 16px 16px;font-size:12px;line-height:1.5;color:#667085;">
                            Bu e-postayı {{ config('shop.name') }} kampanyalarına izin verdiğiniz için aldınız.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
