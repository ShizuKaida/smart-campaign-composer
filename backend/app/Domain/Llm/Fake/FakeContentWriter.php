<?php

namespace App\Domain\Llm\Fake;

use App\Enums\Channel;

/**
 * Writes plausible Turkish campaign texts from simple patterns in a brief, so the app works without an API key
 * (D-75). It picks up a discount such as "%30" and whether the brief is about carts. Content written by the fake is
 * marked as such, so the UI can say so.
 */
final class FakeContentWriter
{
    /**
     * @return array<string, mixed> fields matching the channel's content schema
     */
    public function write(Channel $channel, string $brief): array
    {
        $text = mb_strtolower($brief);
        $discount = preg_match('/%\s?(\d{1,2})/u', $brief, $match) === 1 ? "%{$match[1]} indirim" : 'sana özel fırsatlar';
        $cart = str_contains($text, 'sepet');

        return match ($channel) {
            Channel::Sms => ['text' => $cart
                ? "{{first_name}}, sepetindeki ürünler seni bekliyor! {$discount} için şimdi tamamla: {{link}}"
                : "{{first_name}}, {$discount} seni bekliyor. Kaçırmadan göz at: {{link}}"],
            Channel::Email => [
                'subject' => $cart ? "{{first_name}}, sepetin için {$discount}" : "{{first_name}}, {$discount} seni bekliyor",
                'preheader' => 'Fırsat kısa bir süre için geçerli, kaçırma.',
                'headline' => $cart ? 'Sepetindeki ürünler seni bekliyor' : 'Sana özel bir fırsat var',
                'paragraphs' => [
                    $cart
                        ? 'Merhaba {{first_name}}, sepetine eklediğin ürünler hâlâ seni bekliyor.'
                        : 'Merhaba {{first_name}}, beğeneceğini düşündüğümüz ürünleri senin için seçtik.',
                    "Şimdi {$discount} ile alışverişini tamamlayabilirsin. Fırsat kısa bir süre için geçerli.",
                ],
                'button_text' => $cart ? 'Sepete git' : 'Fırsatı gör',
            ],
        };
    }
}
