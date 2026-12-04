<?php

namespace App\Domain\Llm\Fake;

use App\Enums\Channel;

/**
 * Writes plausible Turkish campaign texts from simple patterns in a brief, so the app works without an API key
 * (D-75). It names the brief's offer, "%30" or "3 al 2 öde", the same way the fake rule reads it (D-92), and knows
 * whether the brief is about carts. Content written by the fake is marked as such, so the UI can say so.
 */
final class FakeContentWriter
{
    /**
     * @return array<string, mixed> fields matching the channel's content schema
     */
    public function write(Channel $channel, string $brief): array
    {
        // The phrase is lower case inside a sentence and capitalized where it starts one.
        $offer = FakeOffer::phrase(FakeOffer::read($brief));
        $Offer = mb_ucfirst($offer);
        $cart = str_contains(mb_strtolower($brief), 'sepet');

        return match ($channel) {
            Channel::Sms => ['text' => $cart
                ? "{{first_name}}, sepetindeki ürünler seni bekliyor! {$Offer} için şimdi tamamla: {{link}}"
                : "{{first_name}}, {$offer} seni bekliyor. Kaçırmadan göz at: {{link}}"],
            Channel::Email => [
                'subject' => $cart ? "{{first_name}}, sepetin için {$offer}" : "{{first_name}}, {$offer} seni bekliyor",
                'preheader' => 'Fırsat kısa bir süre için geçerli, kaçırma.',
                'headline' => $cart ? 'Sepetindeki ürünler seni bekliyor' : 'Sana özel bir fırsat var',
                'paragraphs' => [
                    $cart
                        ? 'Merhaba {{first_name}}, sepetine eklediğin ürünler hâlâ seni bekliyor.'
                        : 'Merhaba {{first_name}}, beğeneceğini düşündüğümüz ürünleri senin için seçtik.',
                    "{$Offer} seni bekliyor; alışverişini şimdi tamamlayabilirsin. Fırsat kısa bir süre için geçerli.",
                ],
                'button_text' => $cart ? 'Sepete git' : 'Fırsatı gör',
            ],
        };
    }
}
