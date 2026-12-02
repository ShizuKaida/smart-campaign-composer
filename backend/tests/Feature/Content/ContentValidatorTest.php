<?php

namespace Tests\Feature\Content;

use App\Domain\Content\ContentValidation;
use App\Domain\Content\ContentValidator;
use App\Enums\Channel;
use Tests\Concerns\BuildsContent;
use Tests\TestCase;

class ContentValidatorTest extends TestCase
{
    use BuildsContent;

    public function test_valid_content_is_accepted_with_surrounding_whitespace_removed(): void
    {
        $email = $this->validate(Channel::Email, $this->emailContent(['subject' => '  {{first_name}}, fırsat  ']));

        $this->assertTrue($email->isValid());
        $this->assertSame('{{first_name}}, fırsat', $email->fields['subject']);
        $this->assertTrue($this->validate(Channel::Sms, $this->smsContent())->isValid());
    }

    public function test_the_structure_comes_from_the_schema(): void
    {
        $this->assertSame('invalid_structure', $this->validate(Channel::Sms, [])->errors[0]['code']);
        $this->assertSame('invalid_structure', $this->validate(Channel::Sms, ['text' => 'Merhaba', 'html' => '<p>'])->errors[0]['code']);
        $this->assertSame('invalid_structure', $this->validate(Channel::Email, $this->emailContent(['paragraphs' => 'tek']))->errors[0]['code']);
        $this->assertSame('invalid_json', $this->validate(Channel::Sms, 'nope')->errors[0]['code']);
    }

    public function test_only_the_channels_placeholders_are_allowed(): void
    {
        $sms = $this->validate(Channel::Sms, $this->smsContent('{{first_name}}, kodun {{coupon}}: {{link}}'));
        $email = $this->validate(Channel::Email, $this->emailContent(['headline' => 'Tıkla: {{link}}']));

        $this->assertSame([['path' => 'text', 'code' => 'unknown_variable', 'params' => [
            'variable' => 'coupon',
            'allowed' => ['first_name', 'last_name', 'city', 'link'],
        ]]], $sms->errors);
        $this->assertSame('headline', $email->errors[0]['path']);
        $this->assertSame('link', $email->errors[0]['params']['variable'], 'the email button carries the link');
    }

    public function test_no_suffix_is_attached_to_a_placeholder(): void
    {
        // Seen in a live run: "{{city}}'deki" reads "İzmir'deki" but also "Ankara'deki".
        $errors = $this->validate(Channel::Email, $this->emailContent([
            'subject' => '{{first_name}}’in fırsatı',
            'paragraphs' => ['{{city}}\'deki yeni favori teknolojin.', '{{city}} için, {{first_name}}! {{last_name}}ler ailesi.'],
        ]))->errors;

        $this->assertSame([
            ['subject', 'suffix_after_placeholder', 'first_name'],
            ['paragraphs[0]', 'suffix_after_placeholder', 'city'],
            ['paragraphs[1]', 'suffix_after_placeholder', 'last_name'],
        ], array_map(fn (array $error) => [$error['path'], $error['code'], $error['params']['variable']], $errors));
        $this->assertTrue($this->validate(Channel::Sms, $this->smsContent('{{first_name}}, {{city}} için fırsat: {{link}}'))->isValid());
    }

    public function test_claude_writes_no_html_and_no_links(): void
    {
        $errors = $this->validate(Channel::Email, $this->emailContent([
            'headline' => '<b>Fırsat</b>',
            'paragraphs' => ['Detaylar www.ornek.com adresinde.', 'Ya da https://shop.example.com/kampanya'],
        ]))->errors;

        $this->assertSame([
            ['headline', 'html_not_allowed'],
            ['paragraphs[0]', 'url_not_allowed'],
            ['paragraphs[1]', 'url_not_allowed'],
        ], array_map(fn (array $error) => [$error['path'], $error['code']], $errors));
    }

    public function test_empty_texts_paragraph_counts_and_template_lengths(): void
    {
        $errors = $this->validate(Channel::Email, $this->emailContent([
            'preheader' => '   ',
            'paragraphs' => ['Bir', 'İki', 'Üç', 'Dört'],
            'button_text' => str_repeat('a', 31),
        ]))->errors;

        $this->assertSame([
            ['paragraphs', 'too_many_paragraphs', ['max' => 3, 'count' => 4]],
            ['preheader', 'empty_field', []],
            ['button_text', 'field_too_long', ['limit' => 30, 'length' => 31]],
        ], array_map(fn (array $error) => [$error['path'], $error['code'], $error['params']], $errors));

        $this->assertSame('empty_field', $this->validate(Channel::Email, $this->emailContent(['paragraphs' => []]))->errors[0]['code']);
    }

    /**
     * @param  string|array<string, mixed>  $content
     */
    private function validate(Channel $channel, string|array $content): ContentValidation
    {
        return $this->app->make(ContentValidator::class)->validate($channel, $content);
    }
}
