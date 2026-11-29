<?php

namespace Tests\Unit;

use App\Domain\Content\Personalizer;
use App\Domain\Content\Recipient;
use PHPUnit\Framework\TestCase;

class PersonalizerTest extends TestCase
{
    private Recipient $recipient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->recipient = new Recipient(7, 'Şükrü', 'Öztürk', 'İzmir', 'https://shop.example.com/cart');
    }

    public function test_placeholders_are_filled_and_unknown_ones_stay_visible(): void
    {
        $text = (new Personalizer)->render('{{first_name}} {{ last_name }} ({{city}}): {{link}} {{coupon}}', $this->recipient);

        $this->assertSame('Şükrü Öztürk (İzmir): https://shop.example.com/cart {{coupon}}', $text);
    }

    public function test_length_counts_characters_not_bytes(): void
    {
        $this->assertSame(5, (new Personalizer)->length('{{first_name}}', $this->recipient));
        $this->assertSame(12, $this->recipient->nameLength());
    }
}
