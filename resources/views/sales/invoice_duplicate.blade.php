<x-sales-dashboard>

    @section('side_nav')
        @include('partials.receipt_side_nav')
    @endsection

    @section('content')
    <div class="content-wrapper">
        <div class="container-xxl flex-grow-1 container-p-y">
            <x-back-link :href="route('invoice.show', $invoice->id)" :label="'Invoice ' . invoice_no($invoice->id)" />
            <div class="row">
                <div class="col-12">
                    <h3 class="card-header text-primary"><i class="icon-base bx bx-receipt text-primary me-2"></i> Invoice <i class="icon-base bx bx-right-arrow-alt mx-1 text-muted"></i> Duplicate </h3>
                </div>
            </div>

            <div class="card-header ml-2 d-none d-lg-block">
                @include('flash-messages')
            </div>

            <section class="py-3 py-md-5">
                <div class="row justify-content-center">
                    <div class="col-12 col-lg-9 col-xl-8 col-xxl-7">
                        <div class="row gy-3 mb-3">
                            <div class="col-6">
                                <h2 class="text-uppercase text-endx m-0 text-danger">Duplicate Invoice</h2>
                            </div>
                            <div class="col-6">
                                <a class="d-block text-end">
                                    <img width="150px" src="{{ \App\Support\Company::logoUrl() }}" class="img-fluid" alt="ISSOBS logo">
                                </a>
                            </div>
                            <div class="col-12" style="margin-top: -70px;">
                                <h4 class="text-danger">From</h4>
                                <address>
                                    <strong>{{ company('legal_name') }}</strong><br>
                                    @foreach (\App\Support\Company::addressLines() as $addressLine){{ $addressLine }}<br>@endforeach
                                    @if (company('tin'))TIN : {{ company('tin') }}<br>@endif
                                    TEL : {{$invoice->client->field->number}}, {{ company('phone') }}.<br>
                                    @if (company('email'))EMAIL : {{ company('email') }}. <br>@endif
                                    @if (company('invoice_email'))EMAIL : {{ company('invoice_email') }}.@endif
                                </address>
                            </div>
                        </div>

                        <form method="POST" action="{{ route('invoice.storeDuplicate', ['invoice' => $invoice->id]) }}">
                            {!! \App\Support\SubmissionGuard::field() !!}
                            @csrf
                            <div class="row mb-3">
                                <div class="col-12 col-sm-6 col-md-8">
                                    <h4 class="text-danger">Bill To</h4>
                                    <address>
                                        <select name="client_id" class="form-select @error('client_id') is-invalid @enderror" id="client_id" required>
                                            <option selected disabled>Select</option>
                                            @foreach($clients as $client)
                                                <option @if($client->id == $invoice->client?->id) selected @endif value="{{$client->id}}">{{$client->name}} {{$client->business_name}}</option>
                                            @endforeach
                                        </select>
                                        @error('client_id')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                        @enderror
                                    </address>
                                </div>
                                <div class="col-12 col-sm-6 col-md-4">
                                    <h5 style="background: #f00d0dff;" class="row text-white">
                                        <span class="col-12">Inv #: New Copy</span>
                                    </h5>
                                    <address>
                                        
                                    </address>
                                </div>
                            </div>

                            <hr />

                            <div class="row">
                                <div class="col-6">
                                    <h6 class="card-header">Due Date</h6>
                                    <div class="input-group">
                                        <input value="{{ Carbon\Carbon::parse($invoice->due_date)?->addMonth()?->format('Y-m-d\TH:i') }}" name="due_date" type="datetime-local" class="form-control" required>
                                    </div>
                                </div>
                                <div class="col-3"></div>
                                <div class="col-3">
                                    <h6 class="card-header"> Invoice Month </h6>
                                    <div class="input-group">
                                        <input name="invoice_month" type="month" value="{{ Carbon\Carbon::parse($invoice->invoice_month)?->addMonth()?->format('Y-m') }}" class="form-control" required>
                                    </div>
                                </div>
                            </div> <br>
                            <hr />

                            <div class="row">
                                <div class="col-md-4 form-check form-switch">
                                    <input name="vat_standard" class="form-check-input" type="checkbox" id="vat_standard" >
                                    <label class="form-check-label" for="vat_standard"> VAT 20% STANDARD RATE </label>
                                </div>
                                <div class="col-md-4 form-check form-switch">
                                    <input name="vat_standard_21" class="form-check-input" type="checkbox" id="vat_standard_21">
                                    <label class="form-check-label" for="vat_standard_21"> VAT 21% STANDARD RATE </label>
                                </div>
                                <div class="col-md-4" style="padding-left: 250px;">
                                    <a id="add" href="javascript:void(0);" class="btn btn-danger text-white" role="button">+</a>
                                </div>
                            </div>
                            <br>

                            <div id="product_form">
                                @foreach($invoice_data as $key => $data)
                                <div class="row invoice-row">
                                    <div class="col-2">
                                        <h5 class="card-header"> Services </h5>
                                        <select name="service[]" class="form-select service" required>
                                            @foreach($services as $service)
                                            <option @if ($data->service_name == $service->name) selected @endif value="{{$service->name}}">{{$service->name}}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-3">
                                        <h5 class="card-header">Description</h5>
                                        <textarea name="description[]" class="form-control description" placeholder="Description" rows="1" required>{{$data->description}}</textarea>
                                    </div>
                                    <div class="col-2">
                                        <h5 class="card-header">Quantity</h5>
                                        <div class="input-group">
                                            <input type="number" name="quantity[]" value="{{$data->quantity}}" class="form-control quantity" step="any" placeholder="Quantity" required>
                                        </div>
                                    </div>
                                    <div class="col-2">
                                        <h5 class="card-header">Unit Price</h5>
                                        <div class="input-group">
                                            <input type="number" name="unit_price[]" value="{{$data->unit_price}}" class="form-control unit_price" step="any" placeholder="GH&#8373;" required>
                                        </div>
                                    </div>
                                    <div class="col-2">
                                        <h5 class="card-header">Amount</h5>
                                        <div class="input-group">
                                            <input type="number" name="amount[]" value="{{$data->amount}}" class="form-control amount" step="any" placeholder="GH&#8373;" readonly>
                                        </div>
                                    </div>
                                    <div class="col-1 d-flex align-items-end">
                                        <a href="javascript:void(0);" class="btn btn-danger btn_remove w-100 text-white" role="button">-</a>
                                    </div>
                                </div>
                                @endforeach

                                <div id="invoice_row_template" class="d-none">
                                    <div class="row invoice-row">
                                        <div class="col-2">
                                            <h5 class="card-header"> Services </h5>
                                            <select name="service[]" class="form-select service" required disabled>
                                                <option selected disabled>Select</option>
                                                @foreach($services as $service)
                                                <option value="{{$service->name}}">{{$service->name}}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-3">
                                            <h5 class="card-header">Description</h5>
                                            <textarea name="description[]" class="form-control description" placeholder="Description" rows="1" required disabled></textarea>
                                        </div>
                                        <div class="col-2">
                                            <h5 class="card-header">Quantity</h5>
                                            <div class="input-group">
                                                <input type="number" name="quantity[]" class="form-control quantity" placeholder="Quantity" step="any" required disabled>
                                            </div>
                                        </div>
                                        <div class="col-2">
                                            <h5 class="card-header">Unit Price</h5>
                                            <div class="input-group">
                                                <input type="number" name="unit_price[]" class="form-control unit_price" placeholder="GH&#8373;" step="any" required disabled>
                                            </div>
                                        </div>
                                        <div class="col-2">
                                            <h5 class="card-header">Amount</h5>
                                            <div class="input-group">
                                                <input type="number" name="amount[]" class="form-control amount" placeholder="GH&#8373;" step="any" readonly disabled>
                                            </div>
                                        </div>
                                        <div class="col-1 d-flex align-items-end">
                                            <a href="javascript:void(0);" class="btn btn-danger btn_remove w-100 text-white" role="button">-</a>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div style="padding-top: 30px;" class="row">
                                <div class="col-12">
                                    <button type="submit" id="submit" class="btn btn-danger btn-lg btn-block" data-loading onclick="return confirm('Kindly confirm duplicate invoice?')"> Create Duplicate </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </section>
        </div>
    </div>
    @endsection

    @section('scripts')
    <script>
        function updateRowAmount(row) {
            var quantity = parseFloat(row.find('.quantity').val()) || 0;
            var unitPrice = parseFloat(row.find('.unit_price').val()) || 0;
            row.find('.amount').val((quantity * unitPrice).toFixed(2));
        }

        $(document).ready(function() {
            $('#vat_standard_21').change(function() {
                if ($(this).is(':checked')) {
                    $('#vat_standard').not(this).prop('checked', false);
                } else {
                    $('#vat_standard').prop('checked', true);
                }
            });

            $('#add').click(function(event) {
                event.preventDefault();
                var newRow = $('#invoice_row_template .invoice-row').clone();
                newRow.find('input, select, textarea').prop('disabled', false);
                $('#product_form').prepend(newRow);
                toggleRemoveButtons();
            });

            $(document).on('input', '.quantity, .unit_price', function() {
                var row = $(this).closest('.invoice-row');
                updateRowAmount(row);
            });

            $(document).on('click', '.btn_remove', function(event) {
                event.preventDefault();
                $(this).closest('.invoice-row').remove();
                toggleRemoveButtons();
            });

            function toggleRemoveButtons() {
                var rowCount = $('#product_form .invoice-row').length;
                $('#product_form .btn_remove').each(function() {
                    $(this).toggle(rowCount > 1);
                });
            }

            toggleRemoveButtons();
        });
    </script>
    @endsection
</x-sales-dashboard>
