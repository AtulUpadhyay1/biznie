<div @if (! $data->isFinished()) wire:poll.15s @endif>
    @section('title', config('app.name') . ' | ' . $page_title)

    @php
        [$label, $tone] = $data->badge();
        $rfq = $data->getProductEnquiry;
        $bid = $data->getSellerProductEnquiry;
        $lines = $data->conversation();
    @endphp

    <div class="row">
        <div class="col-lg-5 grid-margin">
            <div class="card">
                <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h4>{{ $page_title }}</h4>
                    <span class="bz-status bz-status--{{ $tone }}">{{ $label }}</span>
                </div>
                <div class="card-body">
                    <dl class="bz-kv-list">
                        <div><dt>Seller</dt><dd>{{ $data->getUser?->name ?? '--' }}</dd></div>
                        <div><dt>Mobile</dt><dd>{{ $data->phone ?: '--' }}</dd></div>
                        <div><dt>RFQ</dt><dd>{{ $rfq?->unique_id ?? '--' }}</dd></div>
                        <div><dt>Product</dt><dd>{{ $rfq?->getCommodityProduct?->name ?? '--' }}</dd></div>
                        <div><dt>Brand</dt><dd>{{ $rfq?->getBrand?->name ?? '--' }}</dd></div>
                        <div><dt>Called At</dt><dd>{{ dateTimeFormat($data->placed_at) ?: '--' }}</dd></div>
                        <div><dt>Attempt</dt><dd>{{ $data->attempt_no > 1 ? 'Second call' : 'First call' }}</dd></div>
                        <div><dt>Talk Time</dt><dd>{{ $data->durationLabel() ?? '--' }}</dd></div>
                        <div><dt>Base Price on Call</dt><dd>{{ $data->base_price !== null ? '₹' . formatIndianNumber($data->base_price) : '--' }}</dd></div>
                        @if ($data->note)
                            <div><dt>Note</dt><dd>{{ $data->note }}</dd></div>
                        @endif
                    </dl>

                    {{-- What stands on the RFQ now: a later manual price replaces the call's. --}}
                    <div class="bz-section-gap">
                        <div class="bz-section-label">Current price on the RFQ</div>
                        <dl class="bz-kv-list">
                            <div><dt>Ex-Works</dt><dd>{{ $bid?->ex_works_price !== null ? '₹' . formatIndianNumber($bid->ex_works_price) : '--' }}</dd></div>
                            <div><dt>F.O.R</dt><dd>{{ $bid?->for_price !== null ? '₹' . formatIndianNumber($bid->for_price) : '--' }}</dd></div>
                            @if ($bid?->for_price !== null)
                                <div><dt>Entered By</dt><dd>{{ ['manual' => 'Manual Entry', 'ai_call' => 'AI Call'][$bid->price_source ?? 'app'] ?? 'Via App' }}</dd></div>
                            @endif
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-7 grid-margin">
            <div class="card">
                <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h4>Conversation</h4>
                    <div class="bz-toolbar">
                        @if ($rfq)
                            <a href="{{ route('admin.commodity-product-enquiry.manualPriceEntry', $rfq->id) }}"
                               class="btn btn-danger btn-sm" wire:navigate><i class="bi bi-pencil-square"></i>RFQ Prices</a>
                        @endif
                        <a href="{{ route('admin.seller-call.index') }}" class="btn btn-secondary btn-sm"
                           wire:navigate><i class="bi bi-arrow-left"></i>Back</a>
                    </div>
                </div>
                <div class="card-body">
                    @forelse ($lines as [$isAgent, $text])
                        <div class="bz-panel {{ $isAgent ? '' : 'bz-panel--plain' }} mb-2">
                            <div class="bz-section-label">{{ $isAgent ? 'Biznie AI' : ($data->getUser?->name ?? 'Seller') }}</div>
                            {{ $text }}
                        </div>
                    @empty
                        <div class="bz-empty">
                            <span class="bz-empty__icon"><i class="bi bi-telephone"></i></span>
                            <span class="bz-empty__title">No conversation</span>
                            <p class="bz-empty__text">{{ $data->isFinished() ? 'Nothing was recorded for this call.' : 'It will appear here after the call ends.' }}</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
