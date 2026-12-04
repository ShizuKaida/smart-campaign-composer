<?php

namespace Tests\Feature\Llm;

use App\Domain\Content\ContentValidator;
use App\Domain\Llm\Fake\FakeContentWriter;
use App\Enums\Channel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FakeContentWriterTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function briefs(): array
    {
        return [
            'percent, cart' => ['Sepetinde ürün bırakanlara %15 indirim hatırlatması.', '%15 indirim'],
            'buy x pay y, cart' => ['Sepetteki ürünlerde 3 al 2 öde kampanyasını hatırlat.', '3 al 2 öde fırsatı'],
            'no offer, cart' => ['Sepetinde ürün unutanlara hatırlatma.', 'özel fırsatlar'],
            'buy x pay y' => ['Kadın müşterilere 3 al 2 öde kampanyası.', '3 al 2 öde fırsatı'],
            'no offer' => ['Yeni sezon ürünlerimizi duyuralım.', 'özel fırsatlar'],
        ];
    }

    #[DataProvider('briefs')]
    public function test_the_texts_name_the_brief_s_offer_and_pass_validation(string $brief, string $phrase): void
    {
        $writer = $this->app->make(FakeContentWriter::class);
        $sms = $writer->write(Channel::Sms, $brief);
        $email = $writer->write(Channel::Email, $brief);

        foreach ([Channel::Sms->value => $sms, Channel::Email->value => $email] as $channel => $fields) {
            $validation = $this->app->make(ContentValidator::class)->validate(Channel::from($channel), $fields);
            $this->assertTrue($validation->isValid(), json_encode($validation->errors));
        }

        $this->assertStringContainsStringIgnoringCase($phrase, $sms['text']);
        $this->assertStringContainsStringIgnoringCase($phrase, $email['subject']);
        // Room for a long name and the link within 160 characters.
        $this->assertLessThanOrEqual(80, mb_strlen(preg_replace('/\{\{\w+\}\}/', '', $sms['text'])));
    }

    public function test_a_sentence_never_starts_in_lower_case(): void
    {
        $writer = $this->app->make(FakeContentWriter::class);
        $texts = [
            $writer->write(Channel::Sms, 'Sepetinde ürün unutanlara hatırlatma.')['text'],
            ...$writer->write(Channel::Email, 'Sepetinde ürün unutanlara hatırlatma.')['paragraphs'],
        ];

        foreach ($texts as $text) {
            $this->assertDoesNotMatchRegularExpression('/(^|[.!?]\s+)\p{Ll}/u', $text);
        }

        $this->assertStringContainsString('bekliyor! Özel fırsatlar için', $texts[0]);
    }
}
