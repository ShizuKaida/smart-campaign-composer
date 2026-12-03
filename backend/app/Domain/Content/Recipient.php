<?php

namespace App\Domain\Content;

/**
 * The values one customer's message is personalized with. The link is already built for this customer (D-79).
 * `productIds` are the products chosen for them, which approval fixes (D-41): the products left in the cart, with the
 * link's product first (D-23); `products` are their cards for the email.
 */
final readonly class Recipient
{
    /**
     * @param  list<int>  $productIds
     * @param  list<ProductCard>  $products
     */
    public function __construct(
        public int $customerId,
        public string $firstName,
        public string $lastName,
        public string $city,
        public string $link,
        public array $productIds = [],
        public array $products = [],
    ) {}

    public function value(string $variable): ?string
    {
        return match ($variable) {
            Variables::FIRST_NAME => $this->firstName,
            Variables::LAST_NAME => $this->lastName,
            Variables::CITY => $this->city,
            Variables::LINK => $this->link,
            default => null,
        };
    }

    public function nameLength(): int
    {
        return mb_strlen($this->firstName) + 1 + mb_strlen($this->lastName);
    }

    /**
     * @return array{customer_id: int, first_name: string, last_name: string, city: string, link: string}
     */
    public function toArray(): array
    {
        return [
            'customer_id' => $this->customerId,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'city' => $this->city,
            'link' => $this->link,
        ];
    }
}
