<?php

namespace Tests\Feature;

use App\Livewire\Admin\CommodityProductEnquiry\ManualPriceEntry;
use App\Livewire\Admin\SellerCall\Index as CallIndex;
use App\Livewire\Admin\SellerCall\Show as CallShow;
use App\Livewire\Admin\WebsiteSetup\Setting;
use App\Models\Admin;
use App\Models\CommodityProduct;
use App\Models\ProductEnquiry;
use App\Models\SellerCommodityProduct;
use App\Models\SellerEnquiryCall;
use App\Models\SellerProductEnquiry;
use App\Models\User;
use App\Models\WebsiteSetup;
use App\Services\Rfq\PushNotifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A seller who has not priced a live RFQ is rung once, after the admin's delay,
 * and the price they confirm lands on the board exactly as their own bid would.
 */
class SellerCallTest extends TestCase
{
    use DatabaseTransactions;

    private User $seller;

    private User $buyer;

    private ProductEnquiry $rfq;

    protected function setUp(): void
    {
        parent::setUp();

        $product = CommodityProduct::first();
        if (! $product) {
            $this->markTestSkipped('No commodity product in the database to build an RFQ against.');
        }

        $this->app->instance(PushNotifier::class, new class extends PushNotifier {
            public function toUser(User $user, string $title, string $body, string $type = 'notification', array $payload = [], bool $save = false): void
            {
            }

            public function toAdmins(string $title, string $body, string $type = 'notification', array $payload = []): void
            {
            }
        });

        // Nothing here may ever reach Sarvam.
        Http::preventStrayRequests();
        config(['services.sarvam' => [
            'base_url' => 'https://sarvam.test/api', 'api_key' => 'test-key', 'org_id' => 'org', 'workspace_id' => 'ws',
            'app_id' => 'agent', 'app_version' => 3, 'connection_id' => 'conn', 'phone_number' => '+910000000000',
            'webhook_url' => 'https://biznie.test/api/v2/webhooks/sarvam/calls', 'max_calls_per_run' => 500,
            'excluded_user_ids' => [1],
        ]]);
        $this->setting('seller_enquiry_reply_time', '60');
        $this->setting('seller_call_enabled', '1');
        $this->setting('seller_call_delay_minutes', '10');
        $this->setting('seller_call_retry_minutes', '');

        // Only this test's RFQ may be live, or the dev data would be "rung" too.
        ProductEnquiry::where('bidding_status', 'live')->update(['bidding_status' => 'closed']);
        SellerCommodityProduct::query()->update(['status' => 'inactive']);

        $this->seller = $this->makeUser('seller');
        $listing = new SellerCommodityProduct();
        $listing->user_id              = $this->seller->id;
        $listing->commodity_product_id = $product->id;
        $listing->name                 = $product->name;
        $listing->status               = 'active';
        $listing->request_status       = 'approved';
        $listing->base_price           = 45000;
        $listing->tax_rate             = 18;
        $listing->loading_address      = [['city' => 'Raipur', 'state' => 'Chhattisgarh']];
        $listing->save();

        $this->buyer = $this->makeUser('customer');
        Sanctum::actingAs($this->buyer);
        $this->rfq = ProductEnquiry::find($this->postJson('/api/v2/me/enquiries', [
            'commodity_product_id' => $product->id,
            'quantity'             => 30,
            'unit_label'           => 'MT',
            'delivery_city'        => 'Varanasi',
            'delivery_state'       => 'Uttar Pradesh',
        ])->assertCreated()->json('data.id'));
    }

    private function setting(string $key, string $value): void
    {
        WebsiteSetup::updateOrCreate(['key' => $key], ['key' => $key, 'value' => $value]);
    }

    private function makeUser(string $type): User
    {
        $user = new User();
        $user->name     = 'Call ' . $type . ' ' . uniqid();
        $user->type     = $type;
        $user->phone    = (string) random_int(7000000000, 9999999999);
        $user->email    = 'call-' . uniqid() . '@example.test';
        $user->password = bcrypt('secret123');
        $user->status   = 'active';
        $user->save();

        return $user;
    }

    private function fakePlaced(): void
    {
        Http::fake(['sarvam.test/api/outbounds/*' => fn () => Http::response(['attempt_id' => uniqid('attempt-', true)])]);
    }

    private function ring(): SellerEnquiryCall
    {
        $this->fakePlaced();
        $this->travel(11)->minutes();
        $this->artisan('biznie:call-sellers')->assertSuccessful();

        return SellerEnquiryCall::where('product_enquiry_id', $this->rfq->id)->firstOrFail();
    }

    private function bid(): SellerProductEnquiry
    {
        return SellerProductEnquiry::where('product_enquiries_id', $this->rfq->id)->where('user_id', $this->seller->id)->first();
    }

    private function quoteManually(float $base): void
    {
        Sanctum::actingAs($this->seller);
        $this->postJson("/api/v2/seller/rfqs/{$this->rfq->id}/quote", ['base_price' => $base])->assertCreated();
    }

    private function webhook(SellerEnquiryCall $call, array $variables, array $extra = [])
    {
        return $this->postJson('/api/v2/webhooks/sarvam/calls', $extra + [
            'attempt_id'            => $call->attempt_id,
            'status'                => 'connected',
            'duration'              => 61.4,
            'interaction_id'        => '20261222/abc',
            'failure_reason'        => null,
            'final_agent_variables' => $variables,
            'webhook_config'        => ['metadata' => ['call_id' => (string) $call->id, 'token' => $call->webhook_token]],
        ]);
    }

    public function test_the_seller_is_rung_only_after_the_delay_and_only_once(): void
    {
        $this->fakePlaced();
        $this->travel(9)->minutes();
        $this->artisan('biznie:call-sellers');
        Http::assertNothingSent();

        $this->travel(2)->minutes();
        $this->artisan('biznie:call-sellers');
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['user_config']['user_phone_number'] === '+91' . $this->seller->phone
            && $r['app_config']['app_version'] === 3
            && $r['app_config']['agent_variables']['delivery_city'] === 'Varanasi'
            && $r->hasHeader('X-API-Key', 'test-key'));
        // The buyer is never named to the agent.
        Http::assertSent(fn ($r) => ! str_contains($r->body(), $this->buyer->name));

        $this->artisan('biznie:call-sellers');
        Http::assertSent(fn ($r) => true);
        $this->assertSame(1, SellerEnquiryCall::where('product_enquiry_id', $this->rfq->id)->count());
        $this->assertCount(1, Http::recorded(fn ($r) => str_contains($r->url(), '/outbounds/')));
    }

    public function test_a_seller_who_priced_is_not_rung(): void
    {
        $this->fakePlaced();
        $this->quoteManually(44500);
        $this->travel(11)->minutes();
        $this->artisan('biznie:call-sellers');
        Http::assertNothingSent();
    }

    public function test_an_excluded_seller_is_never_rung(): void
    {
        $this->assertContains(1, (require config_path('services.php'))['sarvam']['excluded_user_ids']);

        config(['services.sarvam.excluded_user_ids' => [1, $this->seller->id]]);
        $this->fakePlaced();
        $this->travel(11)->minutes();
        $this->artisan('biznie:call-sellers');
        Http::assertNothingSent();
        $this->assertSame(0, SellerEnquiryCall::where('product_enquiry_id', $this->rfq->id)->count());
    }

    public function test_no_call_with_the_toggle_off_or_after_bidding_closes(): void
    {
        $this->fakePlaced();
        $this->setting('seller_call_enabled', '');
        $this->travel(11)->minutes();
        $this->artisan('biznie:call-sellers');
        Http::assertNothingSent();

        $this->setting('seller_call_enabled', '1');
        $this->travel(50)->minutes();
        $this->artisan('biznie:call-sellers');
        Http::assertNothingSent();
    }

    public function test_the_confirmed_price_is_stored_exactly_as_a_manual_bid(): void
    {
        $call = $this->ring();
        $this->webhook($call, ['call_outcome' => 'price_confirmed', 'base_price' => '44,500'])->assertOk();

        $called = $this->bid();
        $this->assertSame('ai_call', $called->price_source);
        $this->assertSame('replied', $called->status);
        $this->assertNotNull($call->fresh()->price_applied_at);
        $this->assertSame('Seller Replied', $this->rfq->fresh()->status);
        Livewire::test(ManualPriceEntry::class, ['id' => $this->rfq->id])->assertSee('AI Call');

        // The same figure typed by the seller gives the same Ex and F.O.R price.
        $this->quoteManually(44500);
        $typed = $this->bid();
        $this->assertSame('app', $typed->price_source);
        $this->assertSame($typed->ex_works_price, $called->ex_works_price);
        $this->assertSame($typed->for_price, $called->for_price);
        $this->assertSame((float) $typed->base_price, (float) $called->base_price);
    }

    public function test_a_price_entered_during_the_call_wins(): void
    {
        $call = $this->ring();
        $this->quoteManually(43000);
        $this->webhook($call, ['call_outcome' => 'price_confirmed', 'base_price' => '44500'])->assertOk();

        $this->assertSame('app', $this->bid()->price_source);
        $this->assertEquals(43000, $this->bid()->quotedBasePrice());
        $this->assertNull($call->fresh()->price_applied_at);
        $this->assertEquals(44500, $call->fresh()->base_price);
    }

    public function test_doubtful_or_missing_prices_are_not_bid(): void
    {
        $call = $this->ring();
        foreach ([
            ['call_outcome' => 'declined', 'base_price' => ''],
            ['call_outcome' => 'price_confirmed', 'base_price' => '44-45 hazaar'],
            ['call_outcome' => 'price_confirmed', 'base_price' => '4450'],
            ['call_outcome' => '', 'base_price' => '44500'],
        ] as $variables) {
            $call->fresh()->update(['completed_at' => null]);
            $this->webhook($call, $variables)->assertOk();
            $this->assertNull($this->bid()->for_price);
            $this->assertNotEmpty($call->fresh()->note);
        }
    }

    public function test_a_price_after_the_window_is_not_bid(): void
    {
        $call = $this->ring();
        $this->travel(60)->minutes();
        $this->webhook($call, ['call_outcome' => 'price_confirmed', 'base_price' => '44500'])->assertOk();
        $this->assertNull($this->bid()->for_price);
    }

    public function test_a_forged_webhook_is_refused(): void
    {
        $call = $this->ring();
        $this->webhook($call, ['call_outcome' => 'price_confirmed', 'base_price' => '44500'], [
            'webhook_config' => ['metadata' => ['call_id' => (string) $call->id, 'token' => 'guess']],
        ])->assertForbidden();
        $this->postJson('/api/v2/webhooks/sarvam/calls', [])->assertForbidden();
        $this->assertNull($this->bid()->for_price);
    }

    public function test_without_a_webhook_the_result_is_polled(): void
    {
        config(['services.sarvam.webhook_url' => null]);
        Http::fake([
            'sarvam.test/api/outbounds/*' => Http::response(['attempt_id' => 'att-1']),
            'sarvam.test/api/analytics/*/attempts*' => Http::sequence()
                ->push(['items' => []])
                ->push(['items' => [['attempt_id' => 'att-1', 'interaction_id' => '20261222/x', 'connectivity_status' => 'connected', 'failure_reason' => 'NO_FAILURE_REASON', 'duration_in_seconds' => 70]]]),
            'sarvam.test/api/analytics/*/interactions*' => Http::response(['items' => [[
                'interaction_id'  => '20261222/x',
                'agent_variables' => ['call_outcome' => 'price_confirmed', 'base_price' => '44500'],
            ]]]),
        ]);

        $this->travel(11)->minutes();
        $this->artisan('biznie:call-sellers');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/outbounds/') && ! isset($r['webhook_config']));

        $this->artisan('biznie:call-sellers');
        $this->assertNull($this->bid()->for_price);

        $this->artisan('biznie:call-sellers');
        $this->assertSame('ai_call', $this->bid()->price_source);
    }

    public function test_a_rate_limit_is_retried_but_a_refusal_is_not(): void
    {
        Http::fake(['sarvam.test/*' => Http::sequence()->push([], 429)->push(['detail' => 'bad'], 422)]);
        $this->travel(11)->minutes();

        $this->artisan('biznie:call-sellers');
        $this->assertSame(0, SellerEnquiryCall::where('product_enquiry_id', $this->rfq->id)->count());

        $this->artisan('biznie:call-sellers');
        $this->assertSame('failed', SellerEnquiryCall::where('product_enquiry_id', $this->rfq->id)->value('status'));

        $this->artisan('biznie:call-sellers');
        $this->assertCount(2, Http::recorded());
    }

    public function test_the_call_time_must_fall_inside_the_reply_time(): void
    {
        $page = Livewire::test(Setting::class)
            ->set('value.seller_enquiry_reply_time', '30')
            ->set('value.seller_call_enabled', true);

        $page->set('value.seller_call_delay_minutes', '30')->call('updateSetting')
            ->assertHasErrors(['value.seller_call_delay_minutes' => 'lt']);
        $page->set('value.seller_call_delay_minutes', '')->call('updateSetting')
            ->assertHasErrors('value.seller_call_delay_minutes');
        $page->set('value.seller_call_delay_minutes', '12')->call('updateSetting')->assertHasNoErrors();

        $this->assertSame('12', websiteSetupValue('seller_call_delay_minutes'));

        $page->set('value.seller_call_enabled', false)->set('value.seller_call_delay_minutes', '')
            ->call('updateSetting')->assertHasNoErrors();
    }

    /** @return int how many calls this RFQ has on record after a scheduler run */
    private function runCalls(): int
    {
        $this->artisan('biznie:call-sellers')->assertSuccessful();

        return SellerEnquiryCall::where('product_enquiry_id', $this->rfq->id)->count();
    }

    public function test_an_unanswered_seller_is_rung_once_more_after_the_admins_gap(): void
    {
        $this->setting('seller_call_retry_minutes', '5');
        $first = $this->ring();
        $this->travel(6)->minutes();
        $this->assertSame(1, $this->runCalls(), 'The first call has no result yet.');

        $this->webhook($first, [], ['status' => 'no_answer'])->assertOk();
        $this->assertSame(2, $this->runCalls());
        $this->assertSame(2, $this->runCalls(), 'The second call is placed once.');

        $second = SellerEnquiryCall::where('product_enquiry_id', $this->rfq->id)->where('attempt_no', 2)->firstOrFail();
        $this->assertSame($second->id, $this->bid()->getEnquiryCall->id);

        // The second is the last, whatever comes of it.
        $this->webhook($second, [], ['status' => 'busy'])->assertOk();
        $this->travel(10)->minutes();
        $this->assertSame(2, $this->runCalls());
    }

    public function test_there_is_no_second_call_too_early_or_without_need(): void
    {
        $first = $this->ring();
        $this->webhook($first, [], ['status' => 'no_answer'])->assertOk();

        $this->travel(20)->minutes();
        $this->assertSame(1, $this->runCalls(), 'Blank means no second call.');

        $this->setting('seller_call_retry_minutes', '25');
        $this->assertSame(1, $this->runCalls(), 'The gap has not passed.');

        $this->setting('seller_call_retry_minutes', '5');
        $first->fresh()->update(['status' => 'connected']);
        $this->assertSame(1, $this->runCalls(), 'A seller who spoke is not rung again.');

        $first->fresh()->update(['status' => 'no_answer']);
        $this->quoteManually(44500);
        $this->assertSame(1, $this->runCalls(), 'A seller who has priced is not rung again.');
    }

    public function test_the_second_call_must_fall_inside_the_reply_time(): void
    {
        $page = Livewire::test(Setting::class)
            ->set('value.seller_enquiry_reply_time', '30')
            ->set('value.seller_call_enabled', true)
            ->set('value.seller_call_delay_minutes', '12');

        $page->set('value.seller_call_retry_minutes', '18')->call('updateSetting')
            ->assertHasErrors('value.seller_call_retry_minutes');
        $page->set('value.seller_call_retry_minutes', '17')->call('updateSetting')->assertHasNoErrors();
        $this->assertSame('17', websiteSetupValue('seller_call_retry_minutes'));
        $page->set('value.seller_call_retry_minutes', '')->call('updateSetting')->assertHasNoErrors();
    }

    public function test_the_admin_can_read_every_call_and_its_conversation(): void
    {
        $call = $this->ring();
        $this->webhook($call, ['call_outcome' => 'price_confirmed', 'base_price' => '44500'], [
            'interaction_transcript' => [
                ['role' => 'agent', 'text' => 'What is your base price?'],
                ['role' => 'user', 'text' => '<b>44,500</b> rupees'],
            ],
        ])->assertOk();

        $admin = Admin::all()->first(fn ($a) => $a->can('product_enquiry-list'));
        $this->assertNotNull($admin);
        $this->actingAs($admin, 'admin');

        Livewire::test(CallIndex::class)
            ->set('search', $this->rfq->unique_id)
            ->assertSee($this->seller->name)
            ->assertSee('Price taken on call')
            ->call('setFilter', 'not_answered')
            ->assertDontSee($this->seller->name)
            ->call('setFilter', 'priced')
            ->assertSee($this->seller->name);

        Livewire::test(CallShow::class, ['id' => $call->id])
            ->assertSee('What is your base price?')
            ->assertSee('<b>44,500</b> rupees')
            ->assertSee('1:01')
            ->assertDontSee($call->webhook_token);

        // Every call sits in exactly one tab.
        $this->assertSame(SellerEnquiryCall::count(), collect(SellerEnquiryCall::OUTCOMES)->keys()
            ->sum(fn ($key) => SellerEnquiryCall::outcome($key)->count()));
    }

    public function test_the_status_follows_the_call(): void
    {
        config(['services.sarvam.live_status' => true]);
        $call = $this->ring()->fresh();
        $ref  = null;
        Http::assertSent(function ($r) use (&$ref) {
            $ref = $r['app_config']['agent_variables']['call_ref'] ?? null;

            return $ref !== null;
        });
        $this->assertStringNotContainsString($call->webhook_token, $ref);
        $this->assertSame('Ringing', $call->badge()[0]);

        // Only the call's own reference marks it answered.
        $url = '/api/v2/webhooks/sarvam/calls/answered';
        $this->postJson($url, ['call_ref' => $call->id . '.wrong'])->assertForbidden();
        $this->postJson($url, ['call_ref' => ['x']])->assertForbidden();
        $this->postJson($url)->assertForbidden();
        $this->assertSame('Ringing', $call->fresh()->badge()[0]);

        $this->postJson($url, ['call_ref' => $ref])->assertOk();
        $this->travel(2)->minutes();
        $this->assertSame('Call in progress', $call->fresh()->badge()[0]);

        // The webhook names the text en_text.
        $this->webhook($call, ['call_outcome' => 'declined'], [
            'interaction_transcript' => [['role' => 'user', 'en_text' => 'Not today.']],
        ])->assertOk();
        $this->assertSame('Call done, no price', $call->fresh()->badge()[0]);
        $this->assertSame([[false, 'Not today.']], $call->fresh()->conversation());
    }

    public function test_a_call_not_reported_answered_stops_showing_as_ringing(): void
    {
        $call = $this->ring()->fresh();
        Http::assertSent(fn ($r) => ! isset($r['app_config']['agent_variables']['call_ref']));
        $this->assertSame('Ringing', $call->badge()[0]);

        $this->travel(1)->minutes();
        $this->assertSame('Waiting for result', $call->badge()[0]);
    }

    public function test_an_admin_without_the_enquiry_permission_cannot_open_the_calls(): void
    {
        $this->actingAs(new Admin(), 'admin');

        Livewire::test(CallIndex::class)->assertForbidden();
    }
}
