<?php

namespace App\Livewire\Admin\WebsiteSetup;

use Livewire\Component;
use App\Models\WebsiteSetup;
use App\Services\Calls\SarvamClient;
use Illuminate\Validation\Rule;

class Setting extends Component
{
    public $page_title = 'Setting';
    public $value = [];

    /**
     * Loaded once, not on every render: reloading in render() put the saved
     * values back over what the admin had typed whenever the component
     * re-rendered before the save (and over an invalid value it was about to
     * report).
     */
    public function mount()
    {
        foreach ([
            'enquiry_send_to_seller',
            'seller_enquiry_reply_time',
            'seller_call_enabled',
            'seller_call_delay_minutes',
            'seller_call_retry_minutes',
            'minimum_balance_for_enquiry',
            'order_token_amount',
            'customer_quality_check_visibility',
            'enquiry_send_to_transporter',
            'master_otp',
        ] as $key) {
            $this->value[$key] = websiteSetupValue($key);
        }
    }

    public function render()
    {
        return view('admin.website_setup.setting', [
            'call_service_ready' => app(SarvamClient::class)->configured(),
        ]);
    }

    public function updateSetting()
    {
        // The reply time is the live bidding window for every new RFQ.
        $this->validate(
            [
                'value.seller_enquiry_reply_time' => ['required', 'integer', 'min:1', 'max:1440'],
                // The call has to land inside the reply window.
                'value.seller_call_delay_minutes' => [
                    Rule::requiredIf((bool) $this->value['seller_call_enabled']),
                    'nullable', 'integer', 'min:1', 'lt:value.seller_enquiry_reply_time',
                ],
                // Blank or 0 means no second call. It too has to land inside the window.
                'value.seller_call_retry_minutes' => [
                    'nullable', 'integer', 'min:0',
                    function ($attribute, $value, $fail) {
                        $window = (int) $this->value['seller_enquiry_reply_time'];
                        if ((int) $value > 0 && (int) $this->value['seller_call_delay_minutes'] + (int) $value >= $window) {
                            $fail('The first call time plus this must be less than the Seller Enquiry Reply Time.');
                        }
                    },
                ],
            ],
            [
                'value.seller_enquiry_reply_time.required' => 'Enter the seller reply time in minutes.',
                'value.seller_enquiry_reply_time.integer'  => 'Enter whole minutes, for example 60.',
                'value.seller_enquiry_reply_time.min'      => 'The seller reply time must be at least 1 minute.',
                'value.seller_enquiry_reply_time.max'      => 'The seller reply time can be at most 1440 minutes (24 hours).',
                'value.seller_call_delay_minutes.required' => 'Enter after how many minutes the seller should be called.',
                'value.seller_call_delay_minutes.integer'  => 'Enter whole minutes, for example 15.',
                'value.seller_call_delay_minutes.min'      => 'The call time must be at least 1 minute.',
                'value.seller_call_delay_minutes.lt'       => 'The call time must be less than the Seller Enquiry Reply Time.',
                'value.seller_call_retry_minutes.integer'  => 'Enter whole minutes, for example 5.',
                'value.seller_call_retry_minutes.min'      => 'Enter 0 or more minutes.',
            ]
        );

        try {
            foreach ($this->value as $key => $value) {
                WebsiteSetup::updateOrCreate(
                    ["key"      => $key],
                    [
                        "key"   => $key,
                        "value" => $this->value[$key],
                    ],
                );
            }

            $this->dispatch('alert',
                type: 'success',
                message: 'Setting has been updated successfully.'
            );

        } catch (\Throwable $th) {
            $this->dispatch('alert',
                type: 'error',
                message: 'Something went wrong !!'
            );
        }
    }
}
