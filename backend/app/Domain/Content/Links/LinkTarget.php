<?php

namespace App\Domain\Content\Links;

use App\Enums\LinkType;
use App\Models\Campaign;

/**
 * The page a campaign's {{link}} opens (D-79). Only a custom target carries a URL; the others are built per recipient.
 */
final readonly class LinkTarget
{
    public function __construct(
        public LinkType $type,
        public ?string $category = null,
        public ?string $url = null,
    ) {}

    /**
     * A campaign without a target yet links to the shop's home page.
     */
    public static function of(Campaign $campaign): self
    {
        return new self($campaign->link_type ?? LinkType::Home, $campaign->link_category, $campaign->link_url);
    }

    /**
     * @return array{type: string, category: ?string, url: ?string}
     */
    public function toArray(): array
    {
        return ['type' => $this->type->value, 'category' => $this->category, 'url' => $this->url];
    }
}
