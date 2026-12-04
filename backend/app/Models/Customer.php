<?php

namespace App\Models;

use App\Enums\Gender;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['first_name', 'last_name', 'gender', 'email', 'phone', 'city', 'birth_date', 'signed_up_at', 'sms_opt_in', 'email_opt_in'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'birth_date' => 'date',
            'signed_up_at' => 'datetime',
            'sms_opt_in' => 'boolean',
            'email_opt_in' => 'boolean',
        ];
    }

    /**
     * @return HasMany<CustomerEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(CustomerEvent::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasOne<CustomerActivityProfile, $this>
     */
    public function activityProfile(): HasOne
    {
        return $this->hasOne(CustomerActivityProfile::class);
    }
}
