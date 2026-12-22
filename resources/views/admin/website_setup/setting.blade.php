<div>
    @section('title', config('app.name') . ' | ' . $page_title)
    <div class="row">
        <div class="col-12 grid-margin">
            <div class="card">
                <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h4>{{ $page_title }}</h4>
                </div>
                <form wire:submit.prevent="updateSetting()">
                    <div class="card-body">
                        <div class="row">
                            <div class="col-xl-4 col-sm-6 mb-3">
                                <div class="form-group">
                                    <div class="bz-toggle-row">
                                        <span class="bz-toggle-row__label">
                                            <label for="enquiry_send_to_seller">Enquiry Send to Seller</label>
                                            <span class="input-label-secondary cursor-pointer" data-bs-toggle="tooltip" data-bs-placement="top" title="It enable product enquiry automatically send to seller.">
                                                <i class="bi bi-info-circle"></i>
                                            </span>
                                        </span>
                                        <div class="form-check form-switch">
                                            <input type="checkbox" id="enquiry_send_to_seller" class="form-check-input" wire:model="value.enquiry_send_to_seller" {{$value['enquiry_send_to_seller'] == true ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-xl-4 col-sm-6 mb-3">
                                <div class="form-group">
                                    <div class="bz-toggle-row">
                                        <span class="bz-toggle-row__label">
                                            <label for="enquiry_send_to_transporter">Enquiry Send to Transporter</label>
                                            <span class="input-label-secondary cursor-pointer" data-bs-toggle="tooltip" data-bs-placement="top" title="It enable product enquiry automatically send to transporter.">
                                                <i class="bi bi-info-circle"></i>
                                            </span>
                                        </span>
                                        <div class="form-check form-switch">
                                            <input type="checkbox" id="enquiry_send_to_transporter" class="form-check-input" wire:model="value.enquiry_send_to_transporter" {{$value['enquiry_send_to_transporter'] == true ? 'checked' : ''}}>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-xl-4 col-sm-6 mb-3">
                                <label for="seller_enquiry_reply_time" class="form-label">Seller Enquiry Reply Time (Min)
                                    <span class="input-label-secondary cursor-pointer" data-bs-toggle="tooltip" data-bs-placement="right" title="How long sellers can submit rates on a new RFQ (the live bidding window), in minutes. Applies to RFQs raised after you save.">
                                        <i class="bi bi-info-circle"></i>
                                    </span>
                                </label>
                                <input type="number" min="1" max="1440" step="1" class="form-control @error('value.seller_enquiry_reply_time') is-invalid @enderror" placeholder="Seller Enquiry Reply Time (Min)" id="seller_enquiry_reply_time" wire:model="value.seller_enquiry_reply_time">
                                @error('value.seller_enquiry_reply_time') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            </div>

                            <div class="col-xl-4 col-sm-6 mb-3">
                                <label for="seller_call_delay_minutes" class="form-label">AI Call to Seller After (Min)
                                    <span class="input-label-secondary cursor-pointer" data-bs-toggle="tooltip" data-bs-placement="right" title="How many minutes after the enquiry reaches a seller to call them, if they have not entered a price. Must be less than the Seller Enquiry Reply Time; leave a few minutes for the call itself.">
                                        <i class="bi bi-info-circle"></i>
                                    </span>
                                </label>
                                <input type="number" min="1" max="1439" step="1" class="form-control @error('value.seller_call_delay_minutes') is-invalid @enderror" placeholder="AI Call to Seller After (Min)" id="seller_call_delay_minutes" wire:model="value.seller_call_delay_minutes">
                                @error('value.seller_call_delay_minutes') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            </div>

                            <div class="col-xl-4 col-sm-6 mb-3">
                                <label for="seller_call_retry_minutes" class="form-label">Call Again If Not Answered (Min)
                                    <span class="input-label-secondary cursor-pointer" data-bs-toggle="tooltip" data-bs-placement="right" title="How many minutes after an unanswered or busy call to call the seller once more, if they still have not entered a price and bidding is open. Leave blank or 0 for no second call.">
                                        <i class="bi bi-info-circle"></i>
                                    </span>
                                </label>
                                <input type="number" min="0" max="1438" step="1" class="form-control @error('value.seller_call_retry_minutes') is-invalid @enderror" placeholder="0 = no second call" id="seller_call_retry_minutes" wire:model="value.seller_call_retry_minutes">
                                @error('value.seller_call_retry_minutes') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-xl-4 col-sm-6 mb-3">
                                <div class="form-group">
                                    <div class="bz-toggle-row">
                                        <span class="bz-toggle-row__label">
                                            <label for="seller_call_enabled">AI Call to Seller</label>
                                            <span class="input-label-secondary cursor-pointer" data-bs-toggle="tooltip" data-bs-placement="top" title="Calls sellers who have not entered a price and records the price they confirm on the call. A seller who has already entered a price is never called.">
                                                <i class="bi bi-info-circle"></i>
                                            </span>
                                        </span>
                                        <div class="form-check form-switch">
                                            <input type="checkbox" id="seller_call_enabled" class="form-check-input" wire:model="value.seller_call_enabled" {{$value['seller_call_enabled'] == true ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                    @unless ($call_service_ready)
                                        <small class="text-muted">The calling service is not connected yet, so no calls will be made. Add the SARVAM_* values to .env.</small>
                                    @endunless
                                </div>
                            </div>
                        </div>
                        <hr>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="minimum_balance_for_enquiry" class="form-label">Minimum Balance For Enquiry
                                    <span class="input-label-secondary cursor-pointer" data-bs-toggle="tooltip" data-bs-placement="right" title="The minimum balance required to make an enquiry.">
                                        <i class="bi bi-info-circle"></i>
                                    </span>
                                </label>
                                <input type="number" class="form-control" placeholder="Minimum Balance For Enquiry" id="minimum_balance_for_enquiry" wire:model="value.minimum_balance_for_enquiry">

                            </div>

                            <div class="col-md-4 mb-3">
                                <label for="order_token_amount" class="form-label">Order Token Amount (%)
                                    <span class="input-label-secondary cursor-pointer" data-bs-toggle="tooltip" data-bs-placement="right" title="The percentage of the order amount required as a token.">
                                        <i class="bi bi-info-circle"></i>
                                    </span>
                                </label>
                                <input type="number" class="form-control" placeholder="Order Token Amount (%)" id="order_token_amount" wire:model="value.order_token_amount">

                            </div>
                        </div>
                        <hr>
                        <div class="row">
                            <div class="col-xl-4 col-sm-6 mb-3">
                                <div class="form-group">
                                    <div class="bz-toggle-row">
                                        <span class="bz-toggle-row__label">
                                            <label for="customer_quality_check_visibility">Customer Quality Check Visibility</label>
                                            <span class="input-label-secondary cursor-pointer" data-bs-toggle="tooltip" data-bs-placement="top" title="It enable product order quality check visible to customer.">
                                                <i class="bi bi-info-circle"></i>
                                            </span>
                                        </span>
                                        <div class="form-check form-switch">
                                            <input type="checkbox" id="customer_quality_check_visibility" class="form-check-input" wire:model="value.customer_quality_check_visibility" {{$value['customer_quality_check_visibility'] == true ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <hr>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="master_otp" class="form-label">Master OTP
                                    <span class="input-label-secondary cursor-pointer" data-bs-toggle="tooltip" data-bs-placement="right" title="The OTP required for master access.">
                                        <i class="bi bi-info-circle"></i>
                                    </span>
                                </label>
                                <input type="number" class="form-control" placeholder="Master OTP" id="master_otp" wire:model="value.master_otp">

                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <div class="col-md-6">
                            <x-submit-btn text="Update" />
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
