<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A recipient fixed at approval, with the products chosen for them (D-19, D-41).
 */
#[Fillable(['campaign_id', 'customer_id', 'product_ids'])]
class CampaignRecipient extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['product_ids' => 'array'];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * The product the campaign's link opens for this person, if any (D-79).
     */
    public function linkProductId(): ?int
    {
        return isset($this->product_ids[0]) ? (int) $this->product_ids[0] : null;
    }
}
