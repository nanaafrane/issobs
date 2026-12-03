<!doctype html>

<html>

  @php
      $user = Auth::user();
  @endphp
  
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0" />

    <title></title>

    <meta name="description" content="" />

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="{{asset('img/favicon/favicon.ico')}}" />

    <!-- Fonts -->
    <link rel="stylesheet" href="{{ asset('libs/fonts/public-sans/public-sans.css') }}" />

    <link rel="stylesheet" href="{{asset('vendor/fonts/iconify-icons.css')}}" />

    <!-- Core CSS -->
    <!-- build:css assets/vendor/css/theme.css  -->

    <link rel="stylesheet" href="{{asset('vendor/css/core.css')}}" />
    <link rel="stylesheet" href="{{asset('css/demo.css')}}" />

    <!-- Vendors CSS -->

    <link rel="stylesheet" href="{{asset('vendor/libs/perfect-scrollbar/perfect-scrollbar.css')}}" />

    <!-- endbuild -->

    <link rel="stylesheet" href="{{asset('vendor/libs/apex-charts/apex-charts.css')}}" />

    <!-- Page CSS -->

    <!-- Helpers -->
    <script src="{{asset('vendor/js/helpers.js')}}"></script>
    <!--! Template customizer & Theme config files MUST be included after core stylesheets and helpers.js in the <head> section -->

    <!--? Config:  Mandatory theme config file contain global vars & default theme options, Set your preferred theme option in this file.  -->

    <script src="{{asset('js/config.js')}}"></script>
</head>

<body>
    <!-- Layout wrapper -->
    <div class="layout-wrapper layout-content-navbar">

        <div style="background: #fbfbfbff;" class="layout-container">


    @include('partials.side_nav')



            <!-- Layout container -->

            <!-- Content wrapper -->
            <div class="content-wrapper">
                <div id="printContent" class="content-wrapper">
                <div class="watermarked"> 
                    <div class="container-xxl flex-grow-1 container-p-y">
                    <div class="card-header  ml-2  d-none d-lg-block">
                        @include('flash-messages')
                        @include('partials.opening_banner')
                    </div>
                        <!-- Invoice 1 - Bootstrap Brain Component -->
                        <section class="py-3 py-md-5">
                            <div class="row justify-content-center">
                                <div style="margin-top: -40px;" class="col-12 col-lg-9 col-xl-8 col-xxl-7">
                                    <div class="row gy-3 mb-3">
                                        <div class="col-6">
                                            <h2 class="text-uppercase text-endx m-0 text-danger">Invoice</h2>
                                        </div>
                                        <div class="col-6">
                                            <a class="d-block text-end">
                                                <img width="150px" src="{{ \App\Support\Company::logoUrl() }}" class="img-fluid" alt="BootstrapBrain Logo" width="135" height="44">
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
                                    <div class="row mb-3">
                                        <div class="col-12 col-sm-6 col-md-8">
                                            <h4 class="text-danger">Bill To</h4>
                                            <address>
                                                <strong>{{$invoice->client->name}}</strong><br>
                                                <strong> Business Name : {{$invoice->client->business_name}}, </strong> <br>
                                                Location: {{$invoice->client->address}},<br>
                                                {{$invoice->client->field->name}},<br>
                                                Phone: {{$invoice->client->phone_number}}, {{$invoice->client->phone_number1}}<br>
                                            </address>
                                        </div>
                                        <div class="col-12 col-sm-6 col-md-4">
                                            <h5 style="background: #f00d0dff;" class="row text-white">
                                                <span class="col-12">Inv #: {{ $invoice->displayNumber() }}</span>
                                            </h5>
                                            <address>
                                                <span class="card-header">  Date Of Invoice : </span>
                                                <span class="col-6"> {{ $invoice->isOpening() ? $invoice->invoice_month?->format('M Y') . ' (old system)' : $invoice->created_at->format('d/m/Y') }} </span> <br>

                                                <span class="card-header"> Due For Payment : </span>
                                                <span class="col-6">{{$invoice->due_date->format('d/m/Y')}} </span>

                                            </address>
                                        </div>

                                    </div>

                                    <div class="table-responsive text-normal-dark">
                                        <table class="table table-bordered">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>#</th>
                                                    <th>Description</th>
                                                    <th>Quantity</th>
                                                    <th>Unit Price</th>
                                                    <th>Amount</th>
                                                </tr>
                                            </thead>
                                            <tbody class="table-border-bottom-0">

                                                @foreach($invoice_data as $index => $data)
                                                <tr>
                                                    <td> <strong>{{$index + 1}}</strong></td>
                                                    <td>
                                                        <h6 class="mb-1">{{$data->service_name}}</h6>
                                                        <span class="fs-7"> <strong>{{$data->description}}</strong></span>
                                                    </td>
                                                    <td><strong> {{$data->quantity}}</strong> </td>
                                                    <td> <strong> GH&#8373; {{number_format($data->unit_price, 2)}} </strong> </td>
                                                    <td><strong> GH&#8373; {{number_format($data->amount, 2)}}</strong> </td>
                                                    @endforeach
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    <div class="row mb-3">
                                        <div class="col-12 col-sm-6 col-md-8">
                                            <address class="mt-5">
                                                <!-- <span><strong><small> Bank Details</small> </strong> </span><br>
                                                <span><small> <strong> Bank : {{  strtoupper($invoice->client?->field?->bank?->name) }} </strong> </small> </span><br>
                                                <span><small> <strong> A/C Name. : {{ company('legal_name') }} </strong> </small> </span><br>
                                                <span> <small> <strong> A/C No. : {{ $invoice->client?->field?->bank?->acc_number }} </strong> </small> </span><br>
                                                <span> <small> <strong> Branch : {{  $invoice->client?->field?->bank?->branch }} </strong> </small> </span><br><br> -->
                                                <!-- <hr class="text-dark"> -->
                                                <span><strong> <small> MoMo Details </small> </strong> </span><br>
                                                <span> <small> <strong> MoMo No. : {{ company('momo_number') }} </strong> </small> </span><br>
                                                <span> <small> <strong> MoMo Name : {{ company('momo_name') }} </strong> </small> </span><br>
                                            </address>
                                        </div>
                                        <div class="col-12 col-sm-6 col-md-4 text-end">
                                            <address>
                                                <h6><strong>Sub Amount : GH&#8373; {{number_format($invoice->sub_amount, 2) }}</strong> </h6>
                                                <h6> NHIL (2.5%) : GH&#8373; {{number_format($invoice->nhil, 2) }}</h6>
                                                <h6>GETFUND (2.5%) : GH&#8373; {{ number_format($invoice->getfund, 2) }}</h6>
                                                @if ($invoice->chrl > 0.00 && isset($invoice->chrl))
                                                <h6> CHRL (1%) : GH&#8373; {{number_format($invoice->chrl, 2) }}</h6>
                                                @endif
                                               
                                                @if ($invoice->sub_total > 0.00 && isset($invoice->sub_total))
                                                <h6><strong> SUB TOTAL : GH&#8373; {{ number_format($invoice->sub_total, 2) }} </strong> </h6>
                                                @endif
                                               
                                                <h6>VAT (15%) : GH&#8373; {{number_format($invoice->vat_amount, 2) }}</h6>
                                                <h6><strong>GRAND TOTAL: GH&#8373; {{number_format($invoice->total, 2) }}</strong></h6>
                                            </address>
                                        </div>
                                    </div>
                                    <hr>
                                    <div class="row mb-3">
                                        <div class="col-12 float-end">
                                            <address>
                                                <h6><strong>WITHHOLDING TAX 7.5 % : GH&#8373; {{number_format($invoice->wht_amount, 2) }} </strong> </h6>
                                                <h6><strong> AMOUNT AFTER WTH : GH&#8373; {{number_format($invoice->amount_received, 2) }} </strong></h6>
                                                <h6><strong> 7 % VAT AMOUNT : GH&#8373; {{ number_format($invoice->vat7_value, 2) }} </strong></h6>
                                                <h6><strong> AMOUNT AFTER 7 % VAT : GH&#8373; {{number_format($invoice->vat7_amount, 2) }} </strong></h6>
                                                <h6><strong> OTHER DEDUCTIONS : GH&#8373; {{ number_format($invoice->dAmount, 2) }} </strong> </h6>
                                                <h6><strong> PAYMENT STATUS :  {{ $invoice->status }} </strong> </h6>
                                            </address>
                                        </div>
                                    </div>

                                    <h5><small> Invoice created by {{$invoice->user->name}} on {{$invoice->created_at->format('F l d, Y, H:i A')}} and updated by {{$invoice->user1?->name}} at {{$invoice->updated_at->format('F l d, Y, H:i A')}} </small></h5>
                                </div>
                        </section>
                    </div>
                </div>
                </div>

                <div class="content-backdrop fade"></div>

                <!-- Content wrapper -->

                <!-- / Layout page -->
            </div>

            <!-- Overlay -->
            <div class="layout-overlay layout-menu-toggle"></div>
        </div>
        <!-- / Layout wrapper -->
        @if($invoice->status != 'completed' && $invoice->status != 'uncompleted' && Auth::user()->canDo('invoices.edit'))
        <div class="buy-now">
            <a style="margin-bottom: 75px;" href="/invoice/{{$invoice->id}}/edit" class="btn btn-danger btn-buy-now"> <i class="icon-base bx bx-edit-alt me-2 text-primary"></i> Edit</a>
        </div>
        @endif
        <div class="buy-now">
            <button id="print"
                class="btn btn-danger btn-buy-now"> <i class="icon-base bx bxs-printer"></i> Print Invoice</button>
        </div>
        <script src="{{ asset('libs/jquery/3.7.1/jquery.min.js') }}"></script>
        <script>
            $(document).ready(function() {
                $('#print').on('click', function() {
                    $.ajax({
                        url: '/printInvoice/{{$invoice->id}}', // The route to your dedicated print view
                        method: 'GET',
                        success: function(response) {
                            var printWindow = window.open('url', '_parent');
                            var originalContents = $('body').html();
                            printWindow.document.write(response);
                            printWindow.print();
                            $('body').html(originalContents);
                        },
                        error: function(xhr, status, error) {
                            console.error("Error fetching print content:", error);
                        }
                    });
                });
            });
        </script>

        <script src="{{asset('vendor/libs/jquery/jquery.js')}}"></script>

        <script src="{{asset('vendor/libs/popper/popper.js')}}"></script>
        <script src="{{asset('vendor/js/bootstrap.js')}}"></script>

        <script src="{{asset('vendor/libs/perfect-scrollbar/perfect-scrollbar.js')}}"></script>

        <script src="{{asset('vendor/js/menu.js')}}"></script>

        <!-- endbuild -->

        <!-- Vendors JS -->
        <script src="{{asset('vendor/libs/apex-charts/apexcharts.js')}}"></script>

        <!-- Main JS -->

        <script src="{{asset('js/main.js')}}"></script>

        <!-- Page JS -->
        <script src="{{asset('js/dashboards-analytics.js')}}"></script>



</body>

</html>