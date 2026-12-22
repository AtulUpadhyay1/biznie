{{-- Faster while a phone is ringing, so its status is not a step behind. --}}
<div wire:poll.{{ $tabs['in_progress'][1] > 0 ? '5s' : '15s' }}>
    @section('title', config('app.name') . ' | ' . $page_title)

    <div class="bz-page-head">
        <div>
            <h1 class="bz-page-head__title">{{ $page_title }}</h1>
            <p class="bz-page-head__sub">Calls the AI made to sellers who had not priced an RFQ, and what came of them.</p>
        </div>
        <div class="bz-page-head__actions">
            <a href="{{ route('admin.commodity-product-enquiry.liveBidding') }}" class="btn btn-secondary btn-sm" wire:navigate>
                <i class="bi bi-broadcast"></i>Live RFQs
            </a>
        </div>
    </div>

    <div class="row">
        <div class="col-12 grid-margin">
            <div class="card">
                <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div class="bz-tabs">
                        @foreach ($tabs as $key => [$label, $count])
                            <button type="button" class="bz-tab {{ $filter === $key ? 'is-active' : '' }}"
                                    wire:key="call-tab-{{ $key }}" wire:click="setFilter('{{ $key }}')">
                                {{ $label }} <span class="badge bg-secondary rounded-pill">{{ $count }}</span>
                            </button>
                        @endforeach
                    </div>

                    <div class="bz-toolbar">
                        <div class="custom-search-bar">
                            <label class="bz-filter-label" for="seller_call_search">Search calls</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                <input type="text" id="seller_call_search" class="form-control" placeholder="RFQ ID, seller, mobile…"
                                       wire:model.live.debounce.400ms="search">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Seller</th>
                                    <th>RFQ</th>
                                    <th>Called At</th>
                                    <th>Talk Time</th>
                                    <th>Result</th>
                                    <th>Base Price</th>
                                    <th style="width:70px">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($list as $data)
                                    @php
                                        [$label, $tone] = $data->badge();
                                        $rfq = $data->getProductEnquiry;
                                    @endphp
                                    <tr wire:key="seller-call-{{ $data->id }}">
                                        <td>{{ $list->firstItem() + $loop->index }}</td>
                                        <td>
                                            <div class="bz-cell-title">{{ $data->getUser?->name ?? '--' }}</div>
                                            <div class="bz-cell-sub">{{ $data->phone ?: '--' }}</div>
                                        </td>
                                        <td>
                                            <div class="bz-cell-title">{{ $rfq?->unique_id ?? '--' }}</div>
                                            <div class="bz-cell-sub">
                                                {{ $rfq?->getCommodityProduct?->name ?? '--' }}
                                                @if ($rfq?->getBrand) · {{ $rfq->getBrand->name }} @endif
                                            </div>
                                        </td>
                                        <td>
                                            {{ dateTimeFormat($data->placed_at) ?: '--' }}
                                            @if ($data->attempt_no > 1)
                                                <div class="bz-cell-sub">Second call</div>
                                            @endif
                                        </td>
                                        <td><span class="bz-num">{{ $data->durationLabel() ?? '--' }}</span></td>
                                        <td>
                                            <span class="bz-status bz-status--{{ $tone }}">{{ $label }}</span>
                                            @if ($data->note)
                                                <div class="bz-cell-sub">{{ $data->note }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($data->base_price !== null)
                                                <span class="bz-num">₹{{ formatIndianNumber($data->base_price) }}</span>
                                            @else
                                                <span class="text-muted">--</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <a href="{{ route('admin.seller-call.show', $data->id) }}"
                                               class="btn btn-secondary btn-sm" wire:navigate>
                                                <i class="bi bi-chat-text"></i>View
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <x-table-no-data colspan="8" title="No calls here" icon="bi-telephone"
                                        text="Nothing matches this filter yet." />
                                @endforelse
                            </tbody>
                        </table>
                        <div class="bz-pagination">
                            {{ $list->links() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
