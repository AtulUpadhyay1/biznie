<?php

namespace App\Services\Calls;

use App\Models\ProductEnquiry;
use App\Models\SellerEnquiryCall;
use App\Models\SellerProductEnquiry;
use App\Services\Orders\OrderSummary;
use App\Services\Rfq\BidPriceCalculator;
use App\Services\Rfq\LiveBiddingService;
use App\Support\IndianFormat;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Rings sellers who have not priced a live RFQ and puts the base price they
 * confirm on the call onto the board.
 *
 * The admin decides whether it runs and how long after the enquiry (Setting →
 * AI Call to Seller), and whether a seller who did not pick up is rung a second
 * and last time. A seller who has priced in any way is never rung, and a
 * price they enter while the phone is ringing wins over the call. The price
 * itself takes the same route as the seller's own bid screen: base price →
 * BidPriceCalculator → LiveBiddingService::recordPrice().
 */
class SellerCallService
{
    /** Price source stored on a bid that came from a call. */
    public const SOURCE = 'ai_call';

    /** Stop asking for a result after this long. */
    private const GIVE_UP_HOURS = 3;

    public function __construct(
        private readonly SarvamClient $sarvam,
        private readonly LiveBiddingService $bidding,
        private readonly BidPriceCalculator $calculator
    ) {
    }

    public function enabled(): bool
    {
        return (bool) websiteSetupValue('seller_call_enabled') && $this->delayMinutes() > 0;
    }

    public function delayMinutes(): int
    {
        return (int) websiteSetupValue('seller_call_delay_minutes');
    }

    /** Minutes from an unanswered call to the second one; 0 means there is none. */
    public function retryMinutes(): int
    {
        return max(0, (int) websiteSetupValue('seller_call_retry_minutes'));
    }

    /**
     * Invitations whose seller should be rung now: the RFQ is still taking
     * rates, the seller has not priced, the admin's delay has passed since the
     * enquiry reached them, and they have either not been rung about it or are
     * due the second call.
     */
    public function due(int $limit): Collection
    {
        return SellerProductEnquiry::query()
            ->whereRaw('NOT ' . ProductEnquiry::PRICED_BID_SQL)
            // Biznie's own seller account is never rung.
            ->whereNotIn('user_id', config('services.sarvam.excluded_user_ids', []))
            ->where('created_at', '<=', now()->subMinutes($this->delayMinutes()))
            ->whereHas('getProductEnquiry', fn ($q) => $q->liveBidding()->openForBids())
            ->where(fn ($q) => $q
                ->whereDoesntHave('getEnquiryCalls')
                ->when($this->retryMinutes() > 0, fn ($sub) => $sub->orWhere(fn ($again) => $again
                    ->whereHas('getEnquiryCalls', fn ($call) => $call->unansweredFirstCall($this->retryMinutes()))
                    ->whereDoesntHave('getEnquiryCalls', fn ($call) => $call->where('attempt_no', '>', 1)))))
            ->with(['getProductEnquiry.getBrand', 'getProductEnquiry.getCommodityProduct', 'getUser.getUserDetail'])
            ->oldest('id')
            ->limit($limit)
            ->get();
    }

    /** Rings everyone who is due. Returns how many calls were placed. */
    public function callDueSellers(): int
    {
        if (! $this->enabled() || ! $this->sarvam->configured()) {
            return 0;
        }

        $placed = 0;
        foreach ($this->due((int) config('services.sarvam.max_calls_per_run')) as $bid) {
            try {
                $placed += $this->call($bid) ? 1 : 0;
            } catch (RequestException $e) {
                // Rate limited: the claim was released, the next run carries on.
                break;
            }
        }

        return $placed;
    }

    /** Rings one seller. Only a rate limit is thrown; anything else is recorded. */
    private function call(SellerProductEnquiry $bid): bool
    {
        $call = $this->claim($bid);
        if (! $call) {
            return false;
        }

        $phone = trim((string) $bid->getUser?->phone);
        if (! IndianFormat::isMobile($phone)) {
            $this->finish($call, SellerEnquiryCall::FAILED, 'The seller has no valid 10-digit mobile number.');

            return false;
        }

        try {
            $variables = $this->variables($bid);
            // Only once the agent declares it, or Sarvam may refuse the call.
            if (config('services.sarvam.live_status')) {
                $variables['call_ref'] = $call->answerRef();
            }

            $attemptId = $this->sarvam->placeCall('+91' . $phone, $variables, [
                'call_id' => (string) $call->id,
                'token'   => $call->webhook_token,
            ]);
        } catch (RequestException $e) {
            if ($e->response->status() === 429) {
                $call->delete();
                throw $e;
            }
            report($e);
            $this->finish($call, SellerEnquiryCall::FAILED, 'Sarvam refused the call (HTTP ' . $e->response->status() . ').');

            return false;
        } catch (\Throwable $e) {
            report($e);
            $this->finish($call, SellerEnquiryCall::FAILED, 'Could not reach Sarvam to place the call.');

            return false;
        }

        // Not a model save: the webhook may already have finished this row.
        SellerEnquiryCall::whereKey($call->id)->update(['attempt_id' => $attemptId ?: null]);
        SellerEnquiryCall::whereKey($call->id)
            ->where('status', SellerEnquiryCall::DIALING)
            ->update(['status' => SellerEnquiryCall::PLACED]);

        return true;
    }

    /**
     * Reserves the call under a row lock, re-checking that the seller has not
     * priced since the list was read.
     */
    private function claim(SellerProductEnquiry $bid): ?SellerEnquiryCall
    {
        return DB::transaction(function () use ($bid) {
            $unpriced = SellerProductEnquiry::whereKey($bid->id)
                ->whereRaw('NOT ' . ProductEnquiry::PRICED_BID_SQL)
                ->lockForUpdate()
                ->exists();

            $calls = SellerEnquiryCall::where('seller_product_enquiry_id', $bid->id);
            $rung  = (clone $calls)->count();
            $again = $rung === 1 && $this->retryMinutes() > 0
                && (clone $calls)->unansweredFirstCall($this->retryMinutes())->exists();

            if (! $unpriced || ($rung > 0 && ! $again)) {
                return null;
            }

            return SellerEnquiryCall::create([
                'seller_product_enquiry_id' => $bid->id,
                'attempt_no'                => $rung + 1,
                'product_enquiry_id'        => $bid->product_enquiries_id,
                'user_id'                   => $bid->user_id,
                'phone'                     => (string) $bid->getUser?->phone,
                'status'                    => SellerEnquiryCall::DIALING,
                'webhook_token'             => Str::random(48),
                'placed_at'                 => now(),
            ]);
        });
    }

    /**
     * What the agent knows on the call. Never the buyer's name or any rival's
     * price: the auction is blind on the phone as well.
     */
    private function variables(SellerProductEnquiry $bid): array
    {
        $rfq   = $bid->getProductEnquiry;
        $sizes = collect(is_array($bid->value) ? $bid->value : [])
            ->filter(fn ($row) => is_array($row))
            ->map(fn ($row) => trim(OrderSummary::sizeLabel($row) . ' - ' . ($row['quantity'] ?? '')
                . ' ' . ($rfq->unit_label ?: 'MT')))
            ->implode(', ');

        return [
            'supplier_name' => (string) ($bid->getUser?->name ?: 'Seller'),
            'supplier_id'   => (string) $bid->user_id,
            'product'       => (string) ($rfq->getCommodityProduct?->name ?: 'material'),
            // The agent's instructions read `grade` as the brand.
            'grade'         => (string) ($rfq->getBrand?->name ?: ''),
            'sizes'         => $sizes ?: (string) ($rfq->size_label ?: 'all sizes'),
            'quantity'      => rtrim(rtrim(number_format((float) $rfq->quantity, 2, '.', ''), '0'), '.'),
            'unit'          => (string) ($rfq->unit_label ?: 'MT'),
            'delivery_city' => (string) ($rfq->delivery_city ?: 'not specified'),
            'rfq_id'        => (string) $rfq->unique_id,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Results                                                             */
    /* ------------------------------------------------------------------ */

    /** The agent's on_start hook: the seller has picked up. False when it is not one of ours. */
    public function markAnswered(mixed $ref): bool
    {
        $call = is_string($ref) ? SellerEnquiryCall::find((int) $ref) : null;
        if (! $call || ! hash_equals($call->answerRef(), $ref)) {
            return false;
        }

        SellerEnquiryCall::whereKey($call->id)->whereNull('answered_at')->whereNull('completed_at')
            ->update(['answered_at' => now()]);

        return true;
    }

    /** Sarvam's POST after a call. False when it is not one of ours. */
    public function handleWebhook(array $payload): bool
    {
        $metadata = $payload['webhook_config']['metadata'] ?? null;
        $callId   = is_array($metadata) ? ($metadata['call_id'] ?? null) : null;
        $token    = is_array($metadata) ? ($metadata['token'] ?? null) : null;

        $call = is_scalar($callId) ? SellerEnquiryCall::find((int) $callId) : null;
        if (! $call || ! is_string($token) || ! hash_equals($call->webhook_token, $token)) {
            return false;
        }

        $this->complete($call, [
            'status'         => $payload['status'] ?? null,
            'failure_reason' => $payload['failure_reason'] ?? null,
            'interaction_id' => $payload['interaction_id'] ?? null,
            'duration'       => $payload['duration'] ?? null,
            'variables'      => $payload['final_agent_variables'] ?? null,
            'transcript'     => $payload['interaction_transcript'] ?? null,
        ]);

        return true;
    }

    /** Asks Sarvam about calls whose webhook has not arrived. */
    public function pollResults(): int
    {
        if (! $this->sarvam->configured()) {
            return 0;
        }

        $done = 0;
        foreach (SellerEnquiryCall::whereNull('completed_at')->oldest('id')->limit(50)->get() as $call) {
            if ($call->placed_at->lt(now()->subHours(self::GIVE_UP_HOURS))) {
                $this->finish($call, SellerEnquiryCall::FAILED, 'No result came back for this call.');
                continue;
            }
            if (! $call->attempt_id) {
                continue;
            }

            try {
                $done += $this->poll($call) ? 1 : 0;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $done;
    }

    private function poll(SellerEnquiryCall $call): bool
    {
        $attempt = $this->sarvam->attempt($call->attempt_id, $call->placed_at);
        $status  = $attempt['connectivity_status'] ?? null;
        if (! $status) {
            return false;
        }

        $interaction = null;
        if ($status === SellerEnquiryCall::CONNECTED) {
            $interaction = ! empty($attempt['interaction_id'])
                ? $this->sarvam->interaction($attempt['interaction_id'], $call->placed_at)
                : null;
            // The price is extracted after hang-up; until then keep waiting.
            if (! $interaction || ! $this->hasOutcome($interaction['agent_variables'] ?? null)) {
                return false;
            }
        }

        $reason = $attempt['failure_reason'] ?? null;

        $this->complete($call, [
            'status'         => $status,
            'failure_reason' => $reason === 'NO_FAILURE_REASON' ? null : $reason,
            'interaction_id' => $attempt['interaction_id'] ?? null,
            'duration'       => $attempt['duration_in_seconds'] ?? null,
            'variables'      => $interaction['agent_variables'] ?? null,
            'transcript'     => $interaction['translate_transcript'] ?? null,
        ]);

        return true;
    }

    private function hasOutcome(mixed $variables): bool
    {
        return is_array($variables) && trim((string) ($variables['call_outcome'] ?? '')) !== '';
    }

    /** Stores a call's result once and, if the seller confirmed a price, bids it. */
    private function complete(SellerEnquiryCall $call, array $result): void
    {
        DB::transaction(function () use ($call, $result) {
            $call = SellerEnquiryCall::lockForUpdate()->find($call->id);
            if (! $call || $call->isFinished()) {
                return;
            }

            $status = in_array($result['status'], [
                SellerEnquiryCall::CONNECTED,
                SellerEnquiryCall::NO_ANSWER,
                SellerEnquiryCall::BUSY,
            ], true) ? $result['status'] : SellerEnquiryCall::FAILED;

            $call->interaction_id = is_string($result['interaction_id']) ? $result['interaction_id'] : null;
            $call->duration       = is_numeric($result['duration']) ? (int) round((float) $result['duration']) : null;
            $call->transcript     = is_array($result['transcript']) ? $result['transcript'] : null;

            $note = is_string($result['failure_reason']) ? $result['failure_reason'] : null;
            if ($status === SellerEnquiryCall::CONNECTED) {
                $note = $this->applyPrice($call, is_array($result['variables']) ? $result['variables'] : []);
            }

            $this->finish($call, $status, $note);
        });
    }

    /** Bids the confirmed price. Returns why it did not, or null when it did. */
    private function applyPrice(SellerEnquiryCall $call, array $variables): ?string
    {
        $outcome = strtolower(trim((string) ($variables['call_outcome'] ?? '')));
        if ($outcome !== 'price_confirmed') {
            return match ($outcome) {
                'declined'      => 'The seller declined to quote.',
                'call_later'    => 'The seller asked to be called later.',
                'not_available' => 'The seller does not have the material.',
                default         => 'No price was confirmed on the call.',
            };
        }

        $price = $this->parsePrice($variables['base_price'] ?? null);
        if ($price === null) {
            return 'The price heard on the call could not be read as a number.';
        }
        $call->base_price = $price;

        $bid = SellerProductEnquiry::lockForUpdate()->find($call->seller_product_enquiry_id);
        $rfq = $bid ? ProductEnquiry::find($bid->product_enquiries_id) : null;
        if (! $rfq) {
            return 'The RFQ no longer exists.';
        }

        // The seller's own entry wins over the call.
        $priced = SellerProductEnquiry::whereKey($bid->id)->whereRaw(ProductEnquiry::PRICED_BID_SQL)->exists();
        if ($priced) {
            return 'The seller had already entered a price, so it was kept.';
        }

        // The same two gates as the seller's bid screen.
        $this->bidding->closeIfExpired($rfq);
        if (! $this->bidding->isLive($rfq) || strtolower((string) $rfq->status) === 'ordered') {
            return 'Bidding had closed before the price came back.';
        }

        $terms = $this->calculator->terms($bid, $rfq);
        if (! $this->plausible($price, $terms['listed_base_price'])) {
            return 'The price is far from the seller\'s listed price. Check with the seller and enter it manually.';
        }

        $quote = $this->calculator->quote($terms, $price);
        $this->bidding->recordPrice(
            bid: $bid,
            exWorks: $quote['ex_price'],
            source: self::SOURCE,
            quote: $quote
        );
        $call->price_applied_at = Carbon::now();

        return null;
    }

    /**
     * Digits only. "44,500", "₹44500" and "44500.50" are read; anything that
     * needs guessing ("44-45 hazaar") is refused rather than bid.
     */
    private function parsePrice(mixed $value): ?float
    {
        if (! is_scalar($value) || is_bool($value)) {
            return null;
        }

        $clean = preg_replace('/^(₹|rs\.?|inr)\s*|[,\s]/iu', '', trim((string) $value));
        if (! preg_match('/^\d+(\.\d+)?$/', (string) $clean)) {
            return null;
        }

        $price = (float) $clean;

        return $price > 0 && $price <= 99999999 ? round($price, 2) : null;
    }

    /**
     * Catches a misheard figure (4,500 or 4,45,000 for 44,500) by comparing it
     * with the seller's own listing. Without a listed price there is nothing to
     * compare with, and the agent's read-back is the only check.
     */
    private function plausible(float $price, ?float $listed): bool
    {
        return $listed === null || ($price >= $listed * 0.5 && $price <= $listed * 2);
    }

    private function finish(SellerEnquiryCall $call, string $status, ?string $note = null): void
    {
        $call->status       = $status;
        $call->note         = $note !== null ? Str::limit($note, 490) : null;
        $call->completed_at = Carbon::now();
        $call->save();
    }
}
