<?php

namespace App\Http\Requests;

use App\Domain\Catalog\Catalog;
use App\Domain\Content\Links\LinkTarget;
use App\Enums\LinkType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCampaignLinkRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(LinkType::class)],
            'category' => ['required_if:type,'.LinkType::Category->value, 'nullable', Rule::in(app(Catalog::class)->categories())],
            'url' => ['required_if:type,'.LinkType::Custom->value, 'nullable', 'url:http,https', 'max:2048'],
        ];
    }

    /**
     * Only the field that belongs to the chosen type is kept.
     */
    public function target(): LinkTarget
    {
        $type = LinkType::from($this->validated('type'));

        return new LinkTarget(
            $type,
            $type === LinkType::Category ? $this->validated('category') : null,
            $type === LinkType::Custom ? $this->validated('url') : null,
        );
    }
}
