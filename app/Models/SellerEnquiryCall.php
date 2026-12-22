<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One AI phone call to a seller about one RFQ. See SellerCallService. */
class SellerEnquiryCall extends Model
{
    public const DIALING   = 'dialing';
    public const PLACED    = 'placed';
    public const CONNECTED = 'connected';
    public const NO_ANSWER = 'no_answer';
    public const BUSY      = 'busy';
    public const FAILED    = 'failed';

    protected $guarded = ['id'];

    protected $hidden = ['webhook_token'];

    protected $casts = [
        'base_price'       => 'float',
        'transcript'       => 'array',
        'price_applied_at' => 'datetime',
        'placed_at'        => 'datetime',
        'completed_at'     => 'datetime',
    ];

    public function getSellerProductEnquiry()
    {
        return $this->belongsTo(SellerProductEnquiry::class, 'seller_product_enquiry_id');
    }

    public function isFinished(): bool
    {
        return $this->completed_at !== null;
    }

    /** What the admin's RFQ screen shows for this call: [label, status-pill tone]. */
    public function badge(): array
    {
        return match (true) {
            $this->price_applied_at !== null   => ['Price taken on call', 'success'],
            $this->status === self::CONNECTED  => ['Call done, no price', 'warning'],
            $this->status === self::NO_ANSWER  => ['Call not answered', 'muted'],
            $this->status === self::BUSY       => ['Call busy', 'muted'],
            $this->status === self::FAILED     => ['Call failed', 'danger'],
            default                            => ['Call in progress', 'info'],
        };
    }
}
