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

    /** How a call ended, as the admin filters it. Each call is in exactly one. */
    public const OUTCOMES = [
        'priced'       => 'Price taken',
        'no_price'     => 'No price',
        'not_answered' => 'Not answered',
        'failed'       => 'Failed',
        'in_progress'  => 'In progress',
    ];

    /** A phone rings about 30 seconds; past this it is no longer ringing. */
    private const RING_SECONDS = 45;

    protected $guarded = ['id'];

    protected $hidden = ['webhook_token'];

    protected $casts = [
        'base_price'       => 'float',
        'transcript'       => 'array',
        'price_applied_at' => 'datetime',
        'placed_at'        => 'datetime',
        'answered_at'      => 'datetime',
        'completed_at'     => 'datetime',
    ];

    public function getSellerProductEnquiry()
    {
        return $this->belongsTo(SellerProductEnquiry::class, 'seller_product_enquiry_id');
    }

    public function getUser()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getProductEnquiry()
    {
        return $this->belongsTo(ProductEnquiry::class, 'product_enquiry_id');
    }

    /** By RFQ ID, seller name or the number that was rung. */
    public function scopeSearch($query, $search)
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('phone', 'like', "%{$search}%")
                ->orWhereHas('getUser', fn ($user) => $user->where('name', 'like', "%{$search}%"))
                ->orWhereHas('getProductEnquiry', fn ($rfq) => $rfq->where('unique_id', 'like', "%{$search}%"));
        });
    }

    /** Same buckets as badge(). An unknown outcome filters nothing. */
    public function scopeOutcome($query, string $outcome)
    {
        if ($outcome === 'priced') {
            return $query->whereNotNull('price_applied_at');
        }

        $statuses = [
            'no_price'     => [self::CONNECTED],
            'not_answered' => [self::NO_ANSWER, self::BUSY],
            'failed'       => [self::FAILED],
            'in_progress'  => [self::DIALING, self::PLACED],
        ][$outcome] ?? null;

        return $statuses ? $query->whereNull('price_applied_at')->whereIn('status', $statuses) : $query;
    }

    /** First calls nobody picked up, placed at least this many minutes ago. */
    public function scopeUnansweredFirstCall($query, int $minutes)
    {
        return $query->where('attempt_no', 1)
            ->whereIn('status', [self::NO_ANSWER, self::BUSY])
            ->where('placed_at', '<=', now()->subMinutes($minutes));
    }

    /** Talk time as m:ss, or null when nobody spoke. */
    public function durationLabel(): ?string
    {
        return $this->duration ? sprintf('%d:%02d', intdiv($this->duration, 60), $this->duration % 60) : null;
    }

    /** The conversation as [isAgent, text] lines, blanks dropped. */
    public function conversation(): array
    {
        return collect($this->transcript ?? [])
            ->filter(fn ($line) => is_array($line))
            // The webhook names it en_text, the Analytics API text.
            ->map(fn ($line) => [($line['role'] ?? '') !== 'user', $line['en_text'] ?? $line['text'] ?? null])
            ->filter(fn ($line) => is_string($line[1]) && trim($line[1]) !== '')
            ->values()
            ->all();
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
            $this->answered_at !== null        => ['Call in progress', 'info'],
            $this->isRinging()                 => ['Ringing', 'warning'],
            default                            => ['Waiting for result', 'info'],
        };
    }

    /** Sarvam does not report ringing, so it is taken from the time since dialling. */
    private function isRinging(): bool
    {
        return $this->placed_at !== null && $this->placed_at->gt(now()->subSeconds(self::RING_SECONDS));
    }

    /**
     * What the agent sends back when the seller picks up. Signed apart from
     * webhook_token because the agent can read it: all it can do is mark this
     * one call as answered, never set a price.
     */
    public function answerRef(): string
    {
        return $this->id . '.' . hash_hmac('sha256', 'seller-call-answered:' . $this->id, (string) config('app.key'));
    }
}
