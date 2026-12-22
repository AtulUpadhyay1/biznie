<?php

namespace App\Livewire\Admin\SellerCall;

use App\Models\SellerEnquiryCall;
use Livewire\Component;
use Livewire\WithPagination;

/** Every AI phone call made to a seller, with how it ended. */
class Index extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public $page_title = 'AI Seller Calls';

    public $search = '';

    /** all, or a key of SellerEnquiryCall::OUTCOMES */
    public $filter = 'all';

    protected $queryString = [
        'search' => ['except' => ''],
        'filter' => ['except' => 'all'],
    ];

    public function mount(): void
    {
        $this->authorize('product_enquiry-list');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function setFilter(string $filter): void
    {
        $this->filter = $filter;
        $this->resetPage();
    }

    public function render()
    {
        $list = SellerEnquiryCall::search($this->search)
            ->outcome($this->filter)
            ->with(['getUser:id,name', 'getProductEnquiry.getBrand:id,name', 'getProductEnquiry.getCommodityProduct:id,name'])
            ->latest('id')
            ->paginate(getPaginate());

        $tabs = ['all' => ['All', SellerEnquiryCall::count()]];
        foreach (SellerEnquiryCall::OUTCOMES as $key => $label) {
            $tabs[$key] = [$label, SellerEnquiryCall::outcome($key)->count()];
        }

        return view('admin.seller_call.index', compact('list', 'tabs'));
    }
}
