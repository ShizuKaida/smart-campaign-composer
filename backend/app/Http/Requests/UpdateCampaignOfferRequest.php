<?php

namespace App\Http\Requests;

use App\Domain\Content\Offers\Offer;
use App\Enums\OfferType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCampaignOfferRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $percent = OfferType::Percent->value;
        $buyXPayY = OfferType::BuyXPayY->value;

        return [
            'type' => ['required', Rule::enum(OfferType::class)],
            'percent' => ["required_if:type,{$percent}", 'nullable', 'integer', 'between:'.Offer::MIN_PERCENT.','.Offer::MAX_PERCENT],
            'buy' => ["required_if:type,{$buyXPayY}", 'nullable', 'integer', 'between:2,'.Offer::MAX_BUY],
            'pay' => ["required_if:type,{$buyXPayY}", 'nullable', 'integer', 'min:1', Rule::when($this->input('type') === $buyXPayY, 'lt:buy')],
        ];
    }

    /**
     * Only the numbers that belong to the chosen type are kept.
     */
    public function offer(): Offer
    {
        return match (OfferType::from($this->validated('type'))) {
            OfferType::Percent => Offer::percent((int) $this->validated('percent')),
            OfferType::BuyXPayY => Offer::buyXPayY((int) $this->validated('buy'), (int) $this->validated('pay')),
            OfferType::None => Offer::none(),
        };
    }
}
