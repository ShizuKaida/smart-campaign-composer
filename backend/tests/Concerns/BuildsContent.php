<?php

namespace Tests\Concerns;

/**
 * Short builders for content fields in tests (D-32, D-80).
 */
trait BuildsContent
{
    /**
     * @return array{text: string}
     */
    protected function smsContent(string $text = '{{first_name}}, sepetindeki ürünler seni bekliyor: {{link}}'): array
    {
        return ['text' => $text];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function emailContent(array $overrides = []): array
    {
        return array_merge([
            'subject' => '{{first_name}}, sepetin seni bekliyor',
            'preheader' => 'İndirim kısa bir süre için geçerli.',
            'headline' => 'Sepetindeki ürünler seni bekliyor',
            'paragraphs' => ['Merhaba {{first_name}}, ürünlerin hâlâ sepetinde.', 'Şimdi %20 indirimle tamamla.'],
            'button_text' => 'Sepete git',
        ], $overrides);
    }
}
