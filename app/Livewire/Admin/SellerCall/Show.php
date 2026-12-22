<?php

namespace App\Livewire\Admin\SellerCall;

use App\Models\SellerEnquiryCall;
use Livewire\Component;

/** One AI call: who was rung, what was said and what price it left on the RFQ. */
class Show extends Component
{
    public $hidden_id;

    public $page_title = 'AI Seller Call';

    public function mount($id): void
    {
        $this->authorize('product_enquiry-list');
        $this->hidden_id = $id;
    }

    public function render()
    {
        $data = SellerEnquiryCall::with([
            'getUser:id,name',
            'getSellerProductEnquiry',
            'getProductEnquiry.getBrand:id,name',
            'getProductEnquiry.getCommodityProduct:id,name',
        ])->findOrFail($this->hidden_id);

        return view('admin.seller_call.show', compact('data'));
    }
}
