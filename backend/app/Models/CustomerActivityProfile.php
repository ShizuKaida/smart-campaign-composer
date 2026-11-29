<?php

namespace App\Models;

use App\Enums\ActivityPattern;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_id', 'pattern', 'hourly_weights'])]
class CustomerActivityProfile extends Model
{
    protected $primaryKey = 'customer_id';

    public $incrementing = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pattern' => ActivityPattern::class,
            'hourly_weights' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
