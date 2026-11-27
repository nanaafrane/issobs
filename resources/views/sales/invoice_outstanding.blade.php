<x-sales-dashboard>
    @section('side_nav')
        @include('partials.receipt_side_nav')
    @endsection

    @section('css')
    <link rel="stylesheet" href="{{ asset('libs/datatables/2.3.3/css/dataTables.dataTables.css') }}" />
    <link rel="stylesheet" href="{{ asset('libs/datatables/buttons/3.2.4/css/buttons.dataTables.css') }}">
    <link href="{{ asset('libs/datatables/columncontrol/1.1.1/css/columnControl.dataTables.min.css') }}" rel="stylesheet">
    @endsection

    @section('content')

    <div class="container-xxl flex-grow-1 container-p-y">

        <div class="row">
            <div class="col-12">
                <h3 class="card-header text-primary"> <i class="icon-base bx bx-receipt text-primary me-2"></i> Invoices Outstanding   @if (isset($month)) <strong> / For Month: {{  \Carbon\Carbon::parse($month)->format('F Y') }}</strong> @endif </h3>
            </div>
        </div><br>

        @if(isset($invoiceTotal) && isset($invoiceCount))
        <div class="row mb-4">
            <div class="col-lg-12 col-md-6 mb-4 mb-md-0">
                <div  class="card h-100 bg-danger text-white">
                    <div class="card-body">
                            <p class="mb-1"><strong> INVOICES </strong> </p>
                            <h4 class="card-title mb-3 text-white"><strong> GH&#x20B5; {{ number_format($invoiceTotal, 2) }}  </strong> </h4>
                            <small class="fw-medium"> TOTAL INVOICES GENERATED : {{ $invoiceCount }}  </small><br>
                            <small class="fw-medium"><strong>  PART PAY'T OUTSTANDING : &#x20B5;{{ number_format($reportPinvoices->sum('balance'),2) }} </strong> </small><br>
                            <small class="fw-medium"> <strong>  PART PAY'T INVOICES : {{ count($reportPinvoices) }} </strong> </small>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if(Auth::user()->hasRole(['Invoice','Finance Manager']))
        <div class="row">
            <div class="col-lg-3">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <p class="mb-1"><strong> ACCRA </strong> </p>
                        <h4 class="card-title mb-3"><strong>&#x20B5;{{number_format($accraTotal,2)}} </strong> </h4>
                        <small class="fw-medium"> <strong>  TOTAL INVOICES : {{$accraCount}}</strong> </small> <br>
                        <small class="fw-medium"><strong>  PART PAY'T OUTSTANDING : &#x20B5;{{ number_format($accraPcount->sum('balance'),2) }} </strong> </small><br>
                        <small class="fw-medium"> <strong>  NUMBER OF INVOICES : {{ count($accraPcount) }} </strong> </small>
                    </div>
                </div>
            </div>

            <div class="col-lg-3">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <p class="mb-1"><strong> BOTWE </strong></p>
                        <h4 class="card-title mb-3"><strong>&#x20B5;{{number_format($botweTotal,2)}}</strong> </h4>
                        <small class="fw-medium">  <strong> TOTAL INVOICES : {{$botweCount}} </strong> </small> <br>
                        <small class="fw-medium"><strong>  PART PAY'T OUTSTANDING : &#x20B5;{{ number_format($botwePcount->sum('balance'),2) }} </strong> </small><br>
                        <small class="fw-medium"> <strong> NUMBER OF INVOICES : {{ count($botwePcount) }} </strong>  </small>
                    </div>
                </div>
            </div>


            <div class="col-lg-3">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>

                        </div>
                        <p class="mb-1"><strong> SHAIHILLS </strong></p>
                        <h4 class="card-title mb-3"><strong>&#x20B5;{{number_format($shyhillsTotal,2)}} </strong> </h4>
                        <small class="fw-medium"> <strong>TOTAL INVOICES :  {{$shyhillsCount}} </strong> </small><br>
                        <small class="fw-medium"> <strong> PART PAY'T OUTSTANDING : &#x20B5;{{ number_format($shyhillsPcount->sum('balance'),2) }}  </strong>  </small><br>
                        <small class="fw-medium"> <strong> NUMBER OF INVOICES : {{ count($shyhillsPcount) }} </strong>  </small>
                    </div>
                </div>
            </div>
            <div class="col-lg-3">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>

                        </div>
                        <p class="mb-1"><strong> TEMA </strong></p>
                        <h4 class="card-title mb-3"><strong>&#x20B5;{{number_format($temaTotal,2)}} </strong> </h4>
                        <small class="fw-medium"><strong> TOTAL INVOICES :  {{$temaCount}} </strong> </small> <br>
                        <small class="fw-medium"> <strong> PART PAY'T OUTSTANDING : &#x20B5;{{ number_format($temaPcount->sum('balance'),2) }} </strong>  </small><br>
                        <small class="fw-medium"> <strong>  NUMBER OF INVOICES : {{ count($temaPcount) }} </strong> </small>
                    </div>
                </div>
            </div>



            <div class="col-lg-3 m-3">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    class="rounded" />
                            </div>

                        </div>
                        <p class="mb-1">TAKORADI</p>
                        <h4 class="card-title mb-3"> <strong>  &#x20B5; {{number_format($takoradiTotal,2)}} </strong></h4>
                        <small class="fw-medium"><strong> TOTAL INVOICES : {{$takoradiCount}} </strong> </small> <br>
                        <small class="fw-medium"> <strong>  PART PAY'T OUTSTANDING : &#x20B5;{{ number_format($takoradiPcount->sum('balance'),2) }}  </strong></small><br>
                        <small class="fw-medium"> <strong>  NUMBER OF INVOICES : {{ count($takoradiPcount) }} </strong> </small>
                    </div>
                </div>
            </div>

            <div class="col-lg-3 m-3">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    class="rounded" />
                            </div>

                        </div>
                        <p class="mb-1"> <strong> KOFORIDUA </strong> </p>
                        <h4 class="card-title mb-3"><strong> &#x20B5;{{number_format($koforiduaTotal,2)}} </strong></h4>
                        <small class="fw-medium"> <strong>  TOTAL INVOICES : {{$koforiduaCount}} </strong> </small><br>
                        <small class="fw-medium"> <strong> PART PAY'T OUTSTANDING : &#x20B5;{{ number_format($koforiduaPcount->sum('balance'),2) }} </strong>  </small><br>
                        <small class="fw-medium"><strong>  NUMBER OF INVOICES : {{ count($koforiduaPcount) }} </strong> </small>
                    </div>
                </div>
            </div>


            <div class="col-lg-3 m-3">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    class="rounded" />
                            </div>

                        </div>
                        <p class="mb-1"><strong> KUMASI </strong> </p>
                        <h4 class="card-title mb-3"> <strong> &#x20B5;{{number_format($kumasiTotal,2)}}  </strong></h4>
                        <small class="fw-medium"> <strong> TOTAL INVOICES : {{$kumasiCount}} </strong> </small> <br>
                        <small class="fw-medium"> <strong>  PART PAY'T OUTSTANDING : &#x20B5;{{ number_format($kumasiPcount->sum('balance'),2) }} </strong> </small><br>
                        <small class="fw-medium"><strong>  NUMBER OF INVOICES : {{ count($kumasiPcount) }} </strong> </small>
                    </div>
                </div>
            </div>

        </div>
        @elseif(Auth::user()->field?->name == 'Accra')
        <div class="row">
            <div class="col-xxl-12 mb-6 order-0">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <p class="mb-1"><strong> ACCRA </strong> </p>
                        <h4 class="card-title mb-3"><strong>&#x20B5;{{number_format($accraTotal,2)}} </strong> </h4>
                        <small class="fw-medium"> TOTAL INVOICES : <strong> {{$accraCount}}</strong> </small>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if(Auth::user()->field?->name == 'Botwe')
        <div class="row">
            <div class="col-xxl-12 mb-6 order-0">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <p class="mb-1"><strong> BOTWE </strong> </p>
                        <h4 class="card-title mb-3"><strong>&#x20B5;{{number_format($botweTotal,2)}} </strong> </h4>
                        <small class="fw-medium"> TOTAL INVOICES : <strong> {{$botweCount}}</strong> </small>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if(Auth::user()->field?->name == 'Tema')
        <div class="row">
            <div class="col-xxl-6 mb-6 order-0">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <p class="mb-1"><strong> SHAIHILLS </strong> </p>
                        <h4 class="card-title mb-3"><strong>&#x20B5;{{number_format($shyhillsTotal,2)}} </strong> </h4>
                        <small class="fw-medium"> TOTAL INVOICES : <strong> {{$shyhillsCount}}</strong> </small>
                    </div>
                </div>
            </div>
            <div class="col-xxl-6 mb-6 order-0">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <p class="mb-1"><strong> TEMA </strong> </p>
                        <h4 class="card-title mb-3"><strong>&#x20B5;{{number_format($temaTotal,2)}} </strong> </h4>
                        <small class="fw-medium"> TOTAL INVOICES : <strong> {{$temaCount}}</strong> </small>
                    </div>
                </div>
            </div>
        </div>
        @endif


        @if(Auth::user()->field?->name == 'Takoradi')
        <div class="row">
            <div class="col-xxl-12 mb-6 order-0">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <p class="mb-1"><strong> TAKORADI </strong> </p>
                        <h4 class="card-title mb-3"><strong>&#x20B5;{{number_format($takoradiTotal,2)}} </strong> </h4>
                        <small class="fw-medium"> TOTAL INVOICES : <strong> {{$takoradiCount}}</strong> </small>
                    </div>
                </div>
            </div>
        </div>
        @endif


        @if(Auth::user()->field?->name == 'Koforidua')
        <div class="row">
            <div class="col-xxl-12 mb-6 order-0">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <p class="mb-1"><strong> KOFORIDUA </strong> </p>
                        <h4 class="card-title mb-3"><strong>&#x20B5;{{number_format($koforiduaTotal,2)}} </strong> </h4>
                        <small class="fw-medium"> TOTAL INVOICES : <strong> {{$koforiduaCount}}</strong> </small>
                    </div>
                </div>
            </div>
        </div>
        @endif


        @if(Auth::user()->field?->name == 'Kumasi')
        <div class="row">
            <div class="col-xxl-12 mb-6 order-0">
                <div style="background: #ffe0e0ff; " class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <p class="mb-1"><strong> KUMASI </strong> </p>
                        <h4 class="card-title mb-3"><strong>&#x20B5;{{number_format($kumasiTotal,2)}} </strong> </h4>
                        <small class="fw-medium"> TOTAL INVOICES : <strong> {{$kumasiCount}}</strong> </small>
                    </div>
                </div>
            </div>
        </div>
        @endif
        <br><br>


        <div class="nav-align-top">
            <ul class="nav nav-pills mb-4 nav-fill" role="tablist">

                <li class="nav-item">
                    <button
                        type="button"
                        class="nav-link"
                        role="tab"
                        data-bs-toggle="tab"
                        data-bs-target="#navs-pills-justified-0-30"
                        aria-controls="navs-pills-justified-0-30"
                        aria-selected="true">
                        <span class="d-none d-sm-inline-flex align-items-center">
                            <i class="icon-base bx bx-home icon-sm me-1_5"></i>0-30 Days
                            <span class="badge rounded-pill bg-danger ms-1_5"> 
                               
                                @if(Auth::user()->hasRole(['Invoice','Finance Manager']))
                                    {{ $reportInvoicesAging['0-30 days']->count() }} 
                                 @elseif(Auth::user()->field?->name == 'Accra')
                                    {{ $accraAging['0-30 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Botwe')
                                 {{ $botweAging['0-30 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Tema')
                                 {{ $temaAging['0-30 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Takoradi')
                                 {{ $takoradiAging['0-30 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Koforidua')
                                 {{ $koforiduaAging['0-30 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Kumasi')
                                 {{ $kumasiAging['0-30 days']->count() }}
                                @endif
                            </span>
                        </span>
                        <i class="icon-base bx bx-home icon-sm d-sm-none"></i>
                    </button>
                </li>
                <li class="nav-item">

                    <button
                        type="button"
                        class="nav-link"
                        role="tab"
                        data-bs-toggle="tab"
                        data-bs-target="#navs-pills-justified-31-60"
                        aria-controls="navs-pills-justified-31-60"
                        aria-selected="true">
                        <span class="d-none d-sm-inline-flex align-items-center">
                            <i class="icon-base bx bx-home icon-sm me-1_5"></i> 31-60 Days
                            <span class="badge rounded-pill bg-danger ms-1_5">
                                @if(Auth::user()->hasRole(['Invoice','Finance Manager']))
                                    {{ $reportInvoicesAging['31-60 days']->count() }}
                                 @elseif(Auth::user()->field?->name == 'Accra')
                                    {{ $accraAging['31-60 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Botwe')
                                 {{ $botweAging['31-60 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Tema')
                                 {{ $temaAging['31-60 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Takoradi')
                                 {{ $takoradiAging['31-60 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Koforidua')
                                 {{ $koforiduaAging['31-60 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Kumasi')
                                 {{ $kumasiAging['31-60 days']->count() }}
                                @endif
                            </span>
                        </span>
                        <i class="icon-base bx bx-home icon-sm d-sm-none"></i>
                    </button>

                </li>
                <li class="nav-item">

                    <button
                        type="button"
                        class="nav-link"
                        role="tab"
                        data-bs-toggle="tab"
                        data-bs-target="#navs-pills-justified-61-90"
                        aria-controls="navs-pills-justified-61-90"
                        aria-selected="true">
                        <span class="d-none d-sm-inline-flex align-items-center">
                            <i class="icon-base bx bx-home icon-sm me-1_5"></i> 61-90 Days
                            <span class="badge rounded-pill bg-danger ms-1_5"> 
                               
                                @if(Auth::user()->hasRole(['Invoice','Finance Manager']))
                                    {{ $reportInvoicesAging['61-90 days']->count() }} 
                                 @elseif(Auth::user()->field?->name == 'Accra')
                                    {{ $accraAging['61-90 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Botwe')
                                 {{ $botweAging['61-90 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Tema')
                                 {{ $temaAging['61-90 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Takoradi')
                                 {{ $takoradiAging['61-90 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Koforidua')
                                 {{ $koforiduaAging['61-90 days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Kumasi')
                                 {{ $kumasiAging['61-90 days']->count() }}
                                @endif
                            </span>
                        </span>
                        <i class="icon-base bx bx-home icon-sm d-sm-none"></i>
                    </button>

                </li>
                <li class="nav-item">

                    <button
                        type="button"
                        class="nav-link"
                        role="tab"
                        data-bs-toggle="tab"
                        data-bs-target="#navs-pills-justified-90plus"
                        aria-controls="navs-pills-justified-90plus"
                        aria-selected="true">
                        <span class="d-none d-sm-inline-flex align-items-center">
                            <i class="icon-base bx bx-home icon-sm me-1_5"></i>90+ Days
                            <span class="badge rounded-pill bg-danger ms-1_5"> 
                                
                                @if(Auth::user()->hasRole(['Invoice','Finance Manager']))
                                   {{ $reportInvoicesAging['90+ days']->count() }}
                                 @elseif(Auth::user()->field?->name == 'Accra')
                                    {{ $accraAging['90+ days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Botwe')
                                 {{ $botweAging['90+ days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Tema')
                                 {{ $temaAging['90+ days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Takoradi')
                                 {{ $takoradiAging['90+ days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Koforidua')
                                 {{ $koforiduaAging['90+ days']->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Kumasi')
                                 {{ $kumasiAging['90+ days']->count() }}
                                @endif
                            </span>
                        </span>
                        <i class="icon-base bx bx-home icon-sm d-sm-none"></i>
                    </button>

                </li>

                <li class="nav-item">
                    <button
                        type="button"
                        class="nav-link"
                        role="tab"
                        data-bs-toggle="tab"
                        data-bs-target="#navs-pills-justified-all"
                        aria-controls="navs-pills-justified-all"
                        aria-selected="true">
                        <span class="d-none d-sm-inline-flex align-items-center">
                            <i class="icon-base bx bx-home icon-sm me-1_5"></i>All
                            <span class="badge rounded-pill bg-danger ms-1_5"> 
                               
                                @if(Auth::user()->hasRole(['Invoice','Finance Manager']))
                                   {{ $reportInvoices->count() }} 
                                 @elseif(Auth::user()->field?->name == 'Accra')
                                    {{ $accra->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Botwe')
                                 {{ $botwe->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Tema')
                                 {{ $tema->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Takoradi')
                                 {{ $takoradi->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Koforidua')
                                 {{ $koforidua->count() }}
                                @endif

                                @if(Auth::user()->field?->name == 'Kumasi')
                                 {{ $kumasi->count() }}
                                @endif
                            </span>
                        </span>
                        <i class="icon-base bx bx-home icon-sm d-sm-none"></i>
                    </button>
                </li>


            </ul>
            <div class="tab-content">   

                <div class="tab-pane fade" id="navs-pills-justified-0-30" role="tabpanel">
                    <div class="table-responsive text-nowrap">
                        <table id="myTable030" class="display">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Invoice No.</th>
                                    <th>Invoice Month</th>
                                    <th>Client Name</th>
                                    <th>Client Status</th>
                                    <th>Phone No.</th>
                                    <th> Field Office </th>
                                    <th> Staff </th>
                                    <th>Date Created</th>
                                    <th>Due Date</th>
                                    <th>Service </th>
                                    <th> Description</th>
                                    <th> Gurds </th>
                                    <th> Rate </th>
                                    <th> Invoice Value </th>
                                    <th>Paid</th>
                                    <th>Balance</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>

                                @if(Auth::user()->hasRole(['Invoice','Finance Manager']))
                                @foreach($reportInvoicesAging['0-30 days'] as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @elseif(Auth::user()->field?->name == 'Accra')
                                @foreach($accraAging['0-30 days'] as $key => $invoice)
                                <tr>
                                        <td> {{$key +1 }} </td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @endif


                                @if(Auth::user()->field?->name == 'Botwe')
                                @foreach($botweAging['0-30 days'] as $key => $invoice)
                                <tr>
                                        <td> {{$key +1 }} </td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @endif


                                @if(Auth::user()->field?->name == 'Tema')
                                @foreach($temaAging['0-30 days'] as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @endif


                                @if(Auth::user()->field?->name == 'Takoradi')
                                @foreach($takoradiAging['0-30 days'] as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @endif


                                @if(Auth::user()->field?->name == 'Koforidua')
                                @foreach($koforiduaAging['0-30 days'] as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @endif


                                @if(Auth::user()->field?->name == 'Kumasi')
                                @foreach($kumasiAging['0-30 days'] as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @endif


                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="tab-pane fade" id="navs-pills-justified-31-60" role="tabpanel">
                        <div class="table-responsive text-nowrap">
                            <table id="myTable3160" class="display">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Invoice No.</th>
                                        <th>Invoice Month</th>
                                        <th>Client Name</th>
                                        <th>Client Status</th>
                                        <th>Phone No.</th>
                                        <th> Field Office </th>
                                        <th> Staff </th>
                                        <th>Date Created</th>
                                        <th>Due Date</th>
                                        <th>Service </th>
                                        <th> Description</th>
                                        <th> Gurds </th>
                                        <th> Rate </th>
                                        <th> Invoice Value </th>
                                        <th>Paid</th>
                                        <th>Balance</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>

                                    @if(Auth::user()->hasRole(['Invoice','Finance Manager']))
                                    @foreach($reportInvoicesAging['31-60 days'] as $key => $invoice)
                                    <tr>
                                            <td>{{$key +1 }}</td>
                                            <td> FWSSi{{$invoice->id}} </td>
                                            <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                            @if ($invoice->client->name === $invoice->client->business_name)
                                            <td> {{$invoice->client->business_name}} </td>
                                            @else
                                            <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                            @endif
                                            <td>
                                                @if($invoice->client?->status == 'terminated')
                                                <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                                @else
                                                <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                                @endif
                                            </td>
                                            <td> {{$invoice->client->phone_number}} </td>
                                            <td> {{$invoice->client->field->name}} </td>
                                            <td> {{$invoice->user->name}} </td>
                                            <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                            <td> {{$invoice->due_date->diffForHumans()}} </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                    @foreach ( $invoice->invoice_data as $num => $service )
                                                        {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                    @endforeach
                                                @else
                                                    @foreach ( $invoice->invoice_data as $service )
                                                        {{ $service->service_name }} 
                                                    @endforeach
                                                @endif

                                            </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $des => $description )
                                                
                                                    {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $description )
                                                
                                                    {{ $description->description }}
                                                    
                                                @endforeach
                                            
                                                @endif
                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $guad => $guards )
                                                
                                                    {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @else
                                                @foreach ( $invoice->invoice_data as $guards )
                                                
                                                    {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @endif


                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $rat => $rate )
                                                
                                                    {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $rate )
                                                
                                                    GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                    
                                                @endforeach
                                            
                                                @endif

                                            </td>

                                            <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                            @if ($invoice->status == 'completed')
                                            <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                            @elseif($invoice->status == 'uncompleted')
                                            <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                            @else
                                            <td> GH&#x20B5; 0.00 </td>
                                            @endif

                                            @if ($invoice->status == 'unpaid')
                                            <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                            @else
                                            <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                            @endif


                                            @if($invoice->status == 'completed')
                                            <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                            @else
                                            <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                            @endif
                                            <td>
                                                <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                    <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                                </a>
                                            </td>
                                    </tr>
                                    @endforeach
                                    @elseif(Auth::user()->field?->name == 'Accra')
                                    @foreach($accraAging['31-60 days'] as $key => $invoice)
                                    <tr>
                                            <td>{{$key +1 }}</td>
                                            <td> FWSSi{{$invoice->id}} </td>
                                            <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                            @if ($invoice->client->name === $invoice->client->business_name)
                                            <td> {{$invoice->client->business_name}} </td>
                                            @else
                                            <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                            @endif
                                            <td>
                                                @if($invoice->client?->status == 'terminated')
                                                <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                                @else
                                                <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                                @endif
                                            </td>
                                            <td> {{$invoice->client->phone_number}} </td>
                                            <td> {{$invoice->client->field->name}} </td>
                                            <td> {{$invoice->user->name}} </td>
                                            <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                            <td> {{$invoice->due_date->diffForHumans()}} </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                    @foreach ( $invoice->invoice_data as $num => $service )
                                                        {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                    @endforeach
                                                @else
                                                    @foreach ( $invoice->invoice_data as $service )
                                                        {{ $service->service_name }} 
                                                    @endforeach
                                                @endif

                                            </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $des => $description )
                                                
                                                    {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $description )
                                                
                                                    {{ $description->description }}
                                                    
                                                @endforeach
                                            
                                                @endif
                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $guad => $guards )
                                                
                                                    {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @else
                                                @foreach ( $invoice->invoice_data as $guards )
                                                
                                                    {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @endif


                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $rat => $rate )
                                                
                                                    {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $rate )
                                                
                                                    GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                    
                                                @endforeach
                                            
                                                @endif

                                            </td>

                                            <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                            @if ($invoice->status == 'completed')
                                            <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                            @elseif($invoice->status == 'uncompleted')
                                            <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                            @else
                                            <td> GH&#x20B5; 0.00 </td>
                                            @endif

                                            @if ($invoice->status == 'unpaid')
                                            <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                            @else
                                            <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                            @endif


                                            @if($invoice->status == 'completed')
                                            <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                            @else
                                            <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                            @endif
                                            <td>
                                                <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                    <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                                </a>
                                            </td>
                                    </tr>
                                    @endforeach
                                    @endif


                                    @if(Auth::user()->field?->name == 'Botwe')
                                    @foreach($botweAging['31-60 days'] as $key => $invoice)
                                    <tr>
                                            <td>{{$key +1 }}</td>
                                            <td> FWSSi{{$invoice->id}} </td>
                                            <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                            @if ($invoice->client->name === $invoice->client->business_name)
                                            <td> {{$invoice->client->business_name}} </td>
                                            @else
                                            <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                            @endif
                                            <td>
                                                @if($invoice->client?->status == 'terminated')
                                                <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                                @else
                                                <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                                @endif
                                            </td>
                                            <td> {{$invoice->client->phone_number}} </td>
                                            <td> {{$invoice->client->field->name}} </td>
                                            <td> {{$invoice->user->name}} </td>
                                            <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                            <td> {{$invoice->due_date->diffForHumans()}} </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                    @foreach ( $invoice->invoice_data as $num => $service )
                                                        {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                    @endforeach
                                                @else
                                                    @foreach ( $invoice->invoice_data as $service )
                                                        {{ $service->service_name }} 
                                                    @endforeach
                                                @endif

                                            </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $des => $description )
                                                
                                                    {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $description )
                                                
                                                    {{ $description->description }}
                                                    
                                                @endforeach
                                            
                                                @endif
                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $guad => $guards )
                                                
                                                    {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @else
                                                @foreach ( $invoice->invoice_data as $guards )
                                                
                                                    {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @endif


                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $rat => $rate )
                                                
                                                    {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $rate )
                                                
                                                    GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                    
                                                @endforeach
                                            
                                                @endif

                                            </td>

                                            <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                            @if ($invoice->status == 'completed')
                                            <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                            @elseif($invoice->status == 'uncompleted')
                                            <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                            @else
                                            <td> GH&#x20B5; 0.00 </td>
                                            @endif

                                            @if ($invoice->status == 'unpaid')
                                            <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                            @else
                                            <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                            @endif


                                            @if($invoice->status == 'completed')
                                            <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                            @else
                                            <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                            @endif
                                            <td>
                                                <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                    <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                                </a>
                                            </td>
                                    </tr>
                                    @endforeach
                                    @endif


                                    @if(Auth::user()->field?->name == 'Tema')
                                    @foreach($temaAging['31-60 days'] as $key => $invoice)
                                    <tr>
                                            <td>{{$key +1 }}</td>
                                            <td> FWSSi{{$invoice->id}} </td>
                                            <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                            @if ($invoice->client->name === $invoice->client->business_name)
                                            <td> {{$invoice->client->business_name}} </td>
                                            @else
                                            <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                            @endif
                                            <td>
                                                @if($invoice->client?->status == 'terminated')
                                                <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                                @else
                                                <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                                @endif
                                            </td>
                                            <td> {{$invoice->client->phone_number}} </td>
                                            <td> {{$invoice->client->field->name}} </td>
                                            <td> {{$invoice->user->name}} </td>
                                            <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                            <td> {{$invoice->due_date->diffForHumans()}} </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                    @foreach ( $invoice->invoice_data as $num => $service )
                                                        {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                    @endforeach
                                                @else
                                                    @foreach ( $invoice->invoice_data as $service )
                                                        {{ $service->service_name }} 
                                                    @endforeach
                                                @endif

                                            </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $des => $description )
                                                
                                                    {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $description )
                                                
                                                    {{ $description->description }}
                                                    
                                                @endforeach
                                            
                                                @endif
                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $guad => $guards )
                                                
                                                    {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @else
                                                @foreach ( $invoice->invoice_data as $guards )
                                                
                                                    {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @endif


                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $rat => $rate )
                                                
                                                    {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $rate )
                                                
                                                    GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                    
                                                @endforeach
                                            
                                                @endif

                                            </td>

                                            <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                            @if ($invoice->status == 'completed')
                                            <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                            @elseif($invoice->status == 'uncompleted')
                                            <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                            @else
                                            <td> GH&#x20B5; 0.00 </td>
                                            @endif

                                            @if ($invoice->status == 'unpaid')
                                            <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                            @else
                                            <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                            @endif


                                            @if($invoice->status == 'completed')
                                            <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                            @else
                                            <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                            @endif
                                            <td>
                                                <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                    <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                                </a>
                                            </td>
                                    </tr>
                                    @endforeach
                                    @endif


                                    @if(Auth::user()->field?->name == 'Takoradi')
                                    @foreach($takoradiAging['31-60 days'] as $key => $invoice)
                                    <tr>
                                            <td>{{$key +1 }}</td>
                                            <td> FWSSi{{$invoice->id}} </td>
                                            <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                            @if ($invoice->client->name === $invoice->client->business_name)
                                            <td> {{$invoice->client->business_name}} </td>
                                            @else
                                            <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                            @endif
                                            <td>
                                                @if($invoice->client?->status == 'terminated')
                                                <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                                @else
                                                <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                                @endif
                                            </td>
                                            <td> {{$invoice->client->phone_number}} </td>
                                            <td> {{$invoice->client->field->name}} </td>
                                            <td> {{$invoice->user->name}} </td>
                                            <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                            <td> {{$invoice->due_date->diffForHumans()}} </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                    @foreach ( $invoice->invoice_data as $num => $service )
                                                        {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                    @endforeach
                                                @else
                                                    @foreach ( $invoice->invoice_data as $service )
                                                        {{ $service->service_name }} 
                                                    @endforeach
                                                @endif

                                            </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $des => $description )
                                                
                                                    {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $description )
                                                
                                                    {{ $description->description }}
                                                    
                                                @endforeach
                                            
                                                @endif
                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $guad => $guards )
                                                
                                                    {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @else
                                                @foreach ( $invoice->invoice_data as $guards )
                                                
                                                    {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @endif


                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $rat => $rate )
                                                
                                                    {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $rate )
                                                
                                                    GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                    
                                                @endforeach
                                            
                                                @endif

                                            </td>

                                            <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                            @if ($invoice->status == 'completed')
                                            <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                            @elseif($invoice->status == 'uncompleted')
                                            <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                            @else
                                            <td> GH&#x20B5; 0.00 </td>
                                            @endif

                                            @if ($invoice->status == 'unpaid')
                                            <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                            @else
                                            <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                            @endif


                                            @if($invoice->status == 'completed')
                                            <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                            @else
                                            <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                            @endif
                                            <td>
                                                <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                    <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                                </a>
                                            </td>
                                    </tr>
                                    @endforeach
                                    @endif


                                    @if(Auth::user()->field?->name == 'Koforidua')
                                    @foreach($koforiduaAging['31-60 days'] as $key => $invoice)
                                    <tr>
                                            <td>{{$key +1 }}</td>
                                            <td> FWSSi{{$invoice->id}} </td>
                                            <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                            @if ($invoice->client->name === $invoice->client->business_name)
                                            <td> {{$invoice->client->business_name}} </td>
                                            @else
                                            <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                            @endif
                                            <td>
                                                @if($invoice->client?->status == 'terminated')
                                                <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                                @else
                                                <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                                @endif
                                            </td>
                                            <td> {{$invoice->client->phone_number}} </td>
                                            <td> {{$invoice->client->field->name}} </td>
                                            <td> {{$invoice->user->name}} </td>
                                            <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                            <td> {{$invoice->due_date->diffForHumans()}} </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                    @foreach ( $invoice->invoice_data as $num => $service )
                                                        {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                    @endforeach
                                                @else
                                                    @foreach ( $invoice->invoice_data as $service )
                                                        {{ $service->service_name }} 
                                                    @endforeach
                                                @endif

                                            </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $des => $description )
                                                
                                                    {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $description )
                                                
                                                    {{ $description->description }}
                                                    
                                                @endforeach
                                            
                                                @endif
                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $guad => $guards )
                                                
                                                    {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @else
                                                @foreach ( $invoice->invoice_data as $guards )
                                                
                                                    {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @endif


                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $rat => $rate )
                                                
                                                    {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $rate )
                                                
                                                    GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                    
                                                @endforeach
                                            
                                                @endif

                                            </td>

                                            <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                            @if ($invoice->status == 'completed')
                                            <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                            @elseif($invoice->status == 'uncompleted')
                                            <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                            @else
                                            <td> GH&#x20B5; 0.00 </td>
                                            @endif

                                            @if ($invoice->status == 'unpaid')
                                            <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                            @else
                                            <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                            @endif


                                            @if($invoice->status == 'completed')
                                            <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                            @else
                                            <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                            @endif
                                            <td>
                                                <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                    <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                                </a>
                                            </td>
                                    </tr>
                                    @endforeach
                                    @endif


                                    @if(Auth::user()->field?->name == 'Kumasi')
                                    @foreach($kumasiAging['31-60 days'] as $key => $invoice)
                                    <tr>
                                            <td>{{$key +1 }}</td>
                                            <td> FWSSi{{$invoice->id}} </td>
                                            <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                            @if ($invoice->client->name === $invoice->client->business_name)
                                            <td> {{$invoice->client->business_name}} </td>
                                            @else
                                            <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                            @endif
                                            <td>
                                                @if($invoice->client?->status == 'terminated')
                                                <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                                @else
                                                <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                                @endif
                                            </td>
                                            <td> {{$invoice->client->phone_number}} </td>
                                            <td> {{$invoice->client->field->name}} </td>
                                            <td> {{$invoice->user->name}} </td>
                                            <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                            <td> {{$invoice->due_date->diffForHumans()}} </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                    @foreach ( $invoice->invoice_data as $num => $service )
                                                        {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                    @endforeach
                                                @else
                                                    @foreach ( $invoice->invoice_data as $service )
                                                        {{ $service->service_name }} 
                                                    @endforeach
                                                @endif

                                            </td>
                                        
                                        
                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $des => $description )
                                                
                                                    {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $description )
                                                
                                                    {{ $description->description }}
                                                    
                                                @endforeach
                                            
                                                @endif
                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $guad => $guards )
                                                
                                                    {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @else
                                                @foreach ( $invoice->invoice_data as $guards )
                                                
                                                    {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                    
                                                @endforeach
                                            
                                                </ol>
                                                @endif


                                            </td>

                                            <td>
                                                @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $rat => $rate )
                                                
                                                    {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                    
                                                @endforeach
                                            
                                                @else
                                                @foreach ( $invoice->invoice_data as $rate )
                                                
                                                    GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                    
                                                @endforeach
                                            
                                                @endif

                                            </td>

                                            <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                            @if ($invoice->status == 'completed')
                                            <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                            @elseif($invoice->status == 'uncompleted')
                                            <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                            @else
                                            <td> GH&#x20B5; 0.00 </td>
                                            @endif

                                            @if ($invoice->status == 'unpaid')
                                            <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                            @else
                                            <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                            @endif


                                            @if($invoice->status == 'completed')
                                            <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                            @else
                                            <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                            @endif
                                            <td>
                                                <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                    <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                                </a>
                                            </td>
                                    </tr>
                                    @endforeach
                                    @endif


                                </tbody>
                            </table>
                        </div>
                </div>


                <div class="tab-pane fade" id="navs-pills-justified-61-90" role="tabpanel">
                    <div class="table-responsive text-nowrap">
                        <table id="myTable6190" class="display">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Invoice No.</th>
                                    <th>Invoice Month</th>
                                    <th>Client Name</th>
                                    <th>Client Status</th>
                                    <th>Phone No.</th>
                                    <th> Field Office </th>
                                    <th> Staff </th>
                                    <th>Date Created</th>
                                    <th>Due Date</th>
                                    <th>Service </th>
                                    <th> Description</th>
                                    <th> Gurds </th>
                                    <th> Rate </th>
                                    <th> Invoice Value </th>
                                    <th>Paid</th>
                                    <th>Balance</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>

                                @if(Auth::user()->hasRole(['Invoice','Finance Manager']))
                                @foreach($reportInvoicesAging['61-90 days'] as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @elseif(Auth::user()->field?->name == 'Accra')
                                @foreach($accraAging['61-90 days'] as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @endif


                                @if(Auth::user()->field?->name == 'Botwe')
                                @foreach($botweAging['61-90 days'] as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @endif


                                @if(Auth::user()->field?->name == 'Tema')
                                @foreach($temaAging['61-90 days'] as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @endif


                                @if(Auth::user()->field?->name == 'Takoradi')
                                @foreach($takoradiAging['61-90 days'] as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @endif


                                @if(Auth::user()->field?->name == 'Koforidua')
                                @foreach($koforiduaAging['61-90 days'] as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @endif


                                @if(Auth::user()->field?->name == 'Kumasi')
                                @foreach($kumasiAging['61-90 days'] as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client->name === $invoice->client->business_name)
                                        <td> {{$invoice->client->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                        @endif
                                        <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client->phone_number}} </td>
                                        <td> {{$invoice->client->field->name}} </td>
                                        <td> {{$invoice->user->name}} </td>
                                        <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                                @endif


                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="tab-pane fade" id="navs-pills-justified-90plus" role="tabpanel">
                    <div class="table-responsive text-nowrap">
                    <table id="myTable90" class="display">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Invoice No.</th>
                                <th>Invoice Month</th>
                                <th>Client Name</th>
                                <th>Client Status</th>
                                <th>Phone No.</th>
                                <th> Field Office </th>
                                <th> Staff </th>
                                <th>Date Created</th>
                                <th>Due Date</th>
                                <th>Service </th>
                                <th> Description</th>
                                <th> Gurds </th>
                                <th> Rate </th>
                                <th> Invoice Value </th>
                                <th>Paid</th>
                                <th>Balance</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>

                            @if(Auth::user()->hasRole(['Invoice','Finance Manager']))
                            @foreach($reportInvoicesAging['90+ days'] as $key => $invoice)
                            <tr>
                                    <td>{{$key +1 }}</td>
                                    <td> FWSSi{{$invoice->id}} </td>
                                    <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                    @if ($invoice->client->name === $invoice->client->business_name)
                                    <td> {{$invoice->client->business_name}} </td>
                                    @else
                                    <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                    @endif

                                    <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                    </td>
                                    <td> {{$invoice->client->phone_number}} </td>
                                    <td> {{$invoice->client->field->name}} </td>
                                    <td> {{$invoice->user->name}} </td>
                                    <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                    <td> {{$invoice->due_date->diffForHumans()}} </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $num => $service )
                                                {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                            @endforeach
                                        @else
                                            @foreach ( $invoice->invoice_data as $service )
                                                {{ $service->service_name }} 
                                            @endforeach
                                        @endif

                                    </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $des => $description )
                                        
                                            {{  $des +1  }}. {{ $description->description }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $description )
                                        
                                            {{ $description->description }}
                                            
                                        @endforeach
                                    
                                        @endif
                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $guad => $guards )
                                        
                                            {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @else
                                        @foreach ( $invoice->invoice_data as $guards )
                                        
                                            {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @endif


                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $rat => $rate )
                                        
                                            {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $rate )
                                        
                                            GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                            
                                        @endforeach
                                    
                                        @endif

                                    </td>

                                    <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                    @if ($invoice->status == 'completed')
                                    <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                    @elseif($invoice->status == 'uncompleted')
                                    <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                    @else
                                    <td> GH&#x20B5; 0.00 </td>
                                    @endif

                                    @if ($invoice->status == 'unpaid')
                                    <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                    @else
                                    <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                    @endif


                                    @if($invoice->status == 'completed')
                                    <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                    @else
                                    <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                    @endif
                                    <td>
                                        <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                            <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                        </a>
                                    </td>
                            </tr>
                            @endforeach
                            @elseif(Auth::user()->field?->name == 'Accra')
                            @foreach($accraAging['90+ days'] as $key => $invoice)
                            <tr>
                                    <td>{{$key +1 }}</td>
                                    <td> FWSSi{{$invoice->id}} </td>
                                    <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                    @if ($invoice->client->name === $invoice->client->business_name)
                                    <td> {{$invoice->client->business_name}} </td>
                                    @else
                                    <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                    @endif

                                    <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                    </td>
                                    <td> {{$invoice->client->phone_number}} </td>
                                    <td> {{$invoice->client->field->name}} </td>
                                    <td> {{$invoice->user->name}} </td>
                                    <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                    <td> {{$invoice->due_date->diffForHumans()}} </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $num => $service )
                                                {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                            @endforeach
                                        @else
                                            @foreach ( $invoice->invoice_data as $service )
                                                {{ $service->service_name }} 
                                            @endforeach
                                        @endif

                                    </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $des => $description )
                                        
                                            {{  $des +1  }}. {{ $description->description }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $description )
                                        
                                            {{ $description->description }}
                                            
                                        @endforeach
                                    
                                        @endif
                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $guad => $guards )
                                        
                                            {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @else
                                        @foreach ( $invoice->invoice_data as $guards )
                                        
                                            {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @endif


                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $rat => $rate )
                                        
                                            {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $rate )
                                        
                                            GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                            
                                        @endforeach
                                    
                                        @endif

                                    </td>

                                    <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                    @if ($invoice->status == 'completed')
                                    <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                    @elseif($invoice->status == 'uncompleted')
                                    <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                    @else
                                    <td> GH&#x20B5; 0.00 </td>
                                    @endif

                                    @if ($invoice->status == 'unpaid')
                                    <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                    @else
                                    <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                    @endif


                                    @if($invoice->status == 'completed')
                                    <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                    @else
                                    <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                    @endif
                                    <td>
                                        <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                            <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                        </a>
                                    </td>
                            </tr>
                            @endforeach
                            @endif


                            @if(Auth::user()->field?->name == 'Botwe')
                            @foreach($botweAging['90+ days'] as $key => $invoice)
                            <tr>
                                    <td>{{$key +1 }}</td>
                                    <td> FWSSi{{$invoice->id}} </td>
                                    <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                    @if ($invoice->client->name === $invoice->client->business_name)
                                    <td> {{$invoice->client->business_name}} </td>
                                    @else
                                    <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                    @endif

                                    <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                    </td>
                                    <td> {{$invoice->client->phone_number}} </td>
                                    <td> {{$invoice->client->field->name}} </td>
                                    <td> {{$invoice->user->name}} </td>
                                    <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                    <td> {{$invoice->due_date->diffForHumans()}} </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $num => $service )
                                                {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                            @endforeach
                                        @else
                                            @foreach ( $invoice->invoice_data as $service )
                                                {{ $service->service_name }} 
                                            @endforeach
                                        @endif

                                    </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $des => $description )
                                        
                                            {{  $des +1  }}. {{ $description->description }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $description )
                                        
                                            {{ $description->description }}
                                            
                                        @endforeach
                                    
                                        @endif
                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $guad => $guards )
                                        
                                            {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @else
                                        @foreach ( $invoice->invoice_data as $guards )
                                        
                                            {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @endif


                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $rat => $rate )
                                        
                                            {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $rate )
                                        
                                            GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                            
                                        @endforeach
                                    
                                        @endif

                                    </td>

                                    <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                    @if ($invoice->status == 'completed')
                                    <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                    @elseif($invoice->status == 'uncompleted')
                                    <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                    @else
                                    <td> GH&#x20B5; 0.00 </td>
                                    @endif

                                    @if ($invoice->status == 'unpaid')
                                    <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                    @else
                                    <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                    @endif


                                    @if($invoice->status == 'completed')
                                    <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                    @else
                                    <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                    @endif
                                    <td>
                                        <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                            <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                        </a>
                                    </td>
                            </tr>
                            @endforeach
                            @endif


                            @if(Auth::user()->field?->name == 'Tema')
                            @foreach($temaAging['90+ days'] as $key => $invoice)
                            <tr>
                                    <td>{{$key +1 }}</td>
                                    <td> FWSSi{{$invoice->id}} </td>
                                    <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                    @if ($invoice->client->name === $invoice->client->business_name)
                                    <td> {{$invoice->client->business_name}} </td>
                                    @else
                                    <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                    @endif

                                    <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                    </td>
                                    <td> {{$invoice->client->phone_number}} </td>
                                    <td> {{$invoice->client->field->name}} </td>
                                    <td> {{$invoice->user->name}} </td>
                                    <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                    <td> {{$invoice->due_date->diffForHumans()}} </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $num => $service )
                                                {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                            @endforeach
                                        @else
                                            @foreach ( $invoice->invoice_data as $service )
                                                {{ $service->service_name }} 
                                            @endforeach
                                        @endif

                                    </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $des => $description )
                                        
                                            {{  $des +1  }}. {{ $description->description }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $description )
                                        
                                            {{ $description->description }}
                                            
                                        @endforeach
                                    
                                        @endif
                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $guad => $guards )
                                        
                                            {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @else
                                        @foreach ( $invoice->invoice_data as $guards )
                                        
                                            {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @endif


                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $rat => $rate )
                                        
                                            {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $rate )
                                        
                                            GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                            
                                        @endforeach
                                    
                                        @endif

                                    </td>

                                    <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                    @if ($invoice->status == 'completed')
                                    <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                    @elseif($invoice->status == 'uncompleted')
                                    <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                    @else
                                    <td> GH&#x20B5; 0.00 </td>
                                    @endif

                                    @if ($invoice->status == 'unpaid')
                                    <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                    @else
                                    <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                    @endif


                                    @if($invoice->status == 'completed')
                                    <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                    @else
                                    <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                    @endif
                                    <td>
                                        <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                            <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                        </a>
                                    </td>
                            </tr>
                            @endforeach
                            @endif


                            @if(Auth::user()->field?->name == 'Takoradi')
                            @foreach($takoradiAging['90+ days'] as $key => $invoice)
                            <tr>
                                    <td>{{$key +1 }}</td>
                                    <td> FWSSi{{$invoice->id}} </td>
                                    <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                    @if ($invoice->client->name === $invoice->client->business_name)
                                    <td> {{$invoice->client->business_name}} </td>
                                    @else
                                    <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                    @endif

                                    <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                    </td>
                                    <td> {{$invoice->client->phone_number}} </td>
                                    <td> {{$invoice->client->field->name}} </td>
                                    <td> {{$invoice->user->name}} </td>
                                    <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                    <td> {{$invoice->due_date->diffForHumans()}} </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $num => $service )
                                                {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                            @endforeach
                                        @else
                                            @foreach ( $invoice->invoice_data as $service )
                                                {{ $service->service_name }} 
                                            @endforeach
                                        @endif

                                    </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $des => $description )
                                        
                                            {{  $des +1  }}. {{ $description->description }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $description )
                                        
                                            {{ $description->description }}
                                            
                                        @endforeach
                                    
                                        @endif
                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $guad => $guards )
                                        
                                            {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @else
                                        @foreach ( $invoice->invoice_data as $guards )
                                        
                                            {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @endif


                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $rat => $rate )
                                        
                                            {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $rate )
                                        
                                            GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                            
                                        @endforeach
                                    
                                        @endif

                                    </td>

                                    <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                    @if ($invoice->status == 'completed')
                                    <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                    @elseif($invoice->status == 'uncompleted')
                                    <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                    @else
                                    <td> GH&#x20B5; 0.00 </td>
                                    @endif

                                    @if ($invoice->status == 'unpaid')
                                    <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                    @else
                                    <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                    @endif


                                    @if($invoice->status == 'completed')
                                    <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                    @else
                                    <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                    @endif
                                    <td>
                                        <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                            <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                        </a>
                                    </td>
                            </tr>
                            @endforeach
                            @endif


                            @if(Auth::user()->field?->name == 'Koforidua')
                            @foreach($koforiduaAging['90+ days'] as $key => $invoice)
                            <tr>
                                    <td>{{$key +1 }}</td>
                                    <td> FWSSi{{$invoice->id}} </td>
                                    <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                    @if ($invoice->client->name === $invoice->client->business_name)
                                    <td> {{$invoice->client->business_name}} </td>
                                    @else
                                    <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                    @endif

                                    <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                    </td>
                                    <td> {{$invoice->client->phone_number}} </td>
                                    <td> {{$invoice->client->field->name}} </td>
                                    <td> {{$invoice->user->name}} </td>
                                    <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                    <td> {{$invoice->due_date->diffForHumans()}} </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $num => $service )
                                                {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                            @endforeach
                                        @else
                                            @foreach ( $invoice->invoice_data as $service )
                                                {{ $service->service_name }} 
                                            @endforeach
                                        @endif

                                    </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $des => $description )
                                        
                                            {{  $des +1  }}. {{ $description->description }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $description )
                                        
                                            {{ $description->description }}
                                            
                                        @endforeach
                                    
                                        @endif
                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $guad => $guards )
                                        
                                            {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @else
                                        @foreach ( $invoice->invoice_data as $guards )
                                        
                                            {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @endif


                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $rat => $rate )
                                        
                                            {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $rate )
                                        
                                            GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                            
                                        @endforeach
                                    
                                        @endif

                                    </td>

                                    <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                    @if ($invoice->status == 'completed')
                                    <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                    @elseif($invoice->status == 'uncompleted')
                                    <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                    @else
                                    <td> GH&#x20B5; 0.00 </td>
                                    @endif

                                    @if ($invoice->status == 'unpaid')
                                    <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                    @else
                                    <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                    @endif


                                    @if($invoice->status == 'completed')
                                    <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                    @else
                                    <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                    @endif
                                    <td>
                                        <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                            <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                        </a>
                                    </td>
                            </tr>
                            @endforeach
                            @endif


                            @if(Auth::user()->field?->name == 'Kumasi')
                            @foreach($kumasiAging['90+ days'] as $key => $invoice)
                            <tr>
                                    <td>{{$key +1 }}</td>
                                    <td> FWSSi{{$invoice->id}} </td>
                                    <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                    @if ($invoice->client->name === $invoice->client->business_name)
                                    <td> {{$invoice->client->business_name}} </td>
                                    @else
                                    <td> {{$invoice->client->name}} {{$invoice->client->business_name}} </td>
                                    @endif

                                    <td>
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                    </td>
                                    <td> {{$invoice->client->phone_number}} </td>
                                    <td> {{$invoice->client->field->name}} </td>
                                    <td> {{$invoice->user->name}} </td>
                                    <td> {{$invoice->created_at->format('F l d, Y, H:i A')}} </td>
                                    <td> {{$invoice->due_date->diffForHumans()}} </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $num => $service )
                                                {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                            @endforeach
                                        @else
                                            @foreach ( $invoice->invoice_data as $service )
                                                {{ $service->service_name }} 
                                            @endforeach
                                        @endif

                                    </td>
                                
                                
                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $des => $description )
                                        
                                            {{  $des +1  }}. {{ $description->description }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $description )
                                        
                                            {{ $description->description }}
                                            
                                        @endforeach
                                    
                                        @endif
                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $guad => $guards )
                                        
                                            {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @else
                                        @foreach ( $invoice->invoice_data as $guards )
                                        
                                            {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                            
                                        @endforeach
                                    
                                        </ol>
                                        @endif


                                    </td>

                                    <td>
                                        @if (count($invoice->invoice_data) > 1)
                                        @foreach ( $invoice->invoice_data as $rat => $rate )
                                        
                                            {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                            
                                        @endforeach
                                    
                                        @else
                                        @foreach ( $invoice->invoice_data as $rate )
                                        
                                            GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                            
                                        @endforeach
                                    
                                        @endif

                                    </td>

                                    <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                    @if ($invoice->status == 'completed')
                                    <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                    @elseif($invoice->status == 'uncompleted')
                                    <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                    @else
                                    <td> GH&#x20B5; 0.00 </td>
                                    @endif

                                    @if ($invoice->status == 'unpaid')
                                    <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                    @else
                                    <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                    @endif


                                    @if($invoice->status == 'completed')
                                    <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                    @else
                                    <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                    @endif
                                    <td>
                                        <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                            <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                        </a>
                                    </td>
                            </tr>
                            @endforeach
                            @endif


                        </tbody>
                    </table>
                    </div>
                </div>

                <div class="tab-pane fade" id="navs-pills-justified-all" role="tabpanel">
                    <div class="table-responsive text-nowrap">
                    <table id="myTableall" class="display">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Invoice No.</th>
                                <th>Invoice Month</th>
                                <th>Client Name</th>
                                <th>Client Status</th>
                                <th>Phone No.</th>
                                <th> Field Office </th>
                                <th> Staff </th>
                                <th>Date Created</th>
                                <th>Due Date</th>
                                <th>Service </th>
                                <th> Description</th>
                                <th> Gurds </th>
                                <th> Rate </th>
                                <th> Invoice Value </th>
                                <th>Paid</th>
                                <th>Balance</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>

                            @if(Auth::user()->hasRole(['Invoice','Finance Manager']))
                                @foreach($reportInvoices as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client?->name === $invoice->client?->business_name)
                                        <td> {{$invoice->client?->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client?->name}} {{$invoice->client?->business_name}} </td>
                                        @endif
                                        <td> 
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client?->phone_number}} </td>
                                        <td> {{$invoice->client?->field?->name}} </td>
                                        <td> {{$invoice->user?->name}} </td>
                                        <td> {{$invoice->created_at?->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date?->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                            @elseif(Auth::user()->field?->name == 'Accra')
                                @foreach($accra as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client?->name === $invoice->client?->business_name)
                                        <td> {{$invoice->client?->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client?->name}} {{$invoice->client?->business_name}} </td>
                                        @endif
                                        <td> 
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client?->phone_number}} </td>
                                        <td> {{$invoice->client?->field?->name}} </td>
                                        <td> {{$invoice->user?->name}} </td>
                                        <td> {{$invoice->created_at?->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date?->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                            @endif


                            @if(Auth::user()->field?->name == 'Botwe')
                                @foreach($botwe as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client?->name === $invoice->client?->business_name)
                                        <td> {{$invoice->client?->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client?->name}} {{$invoice->client?->business_name}} </td>
                                        @endif
                                        <td> 
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client?->phone_number}} </td>
                                        <td> {{$invoice->client?->field?->name}} </td>
                                        <td> {{$invoice->user?->name}} </td>
                                        <td> {{$invoice->created_at?->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date?->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                            @endif


                            @if(Auth::user()->field?->name == 'Tema')
                                @foreach($tema as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client?->name === $invoice->client?->business_name)
                                        <td> {{$invoice->client?->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client?->name}} {{$invoice->client?->business_name}} </td>
                                        @endif
                                        <td> 
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client?->phone_number}} </td>
                                        <td> {{$invoice->client?->field?->name}} </td>
                                        <td> {{$invoice->user?->name}} </td>
                                        <td> {{$invoice->created_at?->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date?->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                            @endif


                            @if(Auth::user()->field?->name == 'Takoradi')
                                @foreach($takoradi as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client?->name === $invoice->client?->business_name)
                                        <td> {{$invoice->client?->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client?->name}} {{$invoice->client?->business_name}} </td>
                                        @endif
                                        <td> 
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client?->phone_number}} </td>
                                        <td> {{$invoice->client?->field?->name}} </td>
                                        <td> {{$invoice->user?->name}} </td>
                                        <td> {{$invoice->created_at?->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date?->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                            @endif


                            @if(Auth::user()->field?->name == 'Koforidua')
                                @foreach($koforidua as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client?->name === $invoice->client?->business_name)
                                        <td> {{$invoice->client?->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client?->name}} {{$invoice->client?->business_name}} </td>
                                        @endif
                                        <td> 
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client?->phone_number}} </td>
                                        <td> {{$invoice->client?->field?->name}} </td>
                                        <td> {{$invoice->user?->name}} </td>
                                        <td> {{$invoice->created_at?->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date?->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>   
                                @endforeach
                            @endif


                            @if(Auth::user()->field?->name == 'Kumasi')
                                @foreach($kumasi as $key => $invoice)
                                <tr>
                                        <td>{{$key +1 }}</td>
                                        <td> FWSSi{{$invoice->id}} </td>
                                        <td> {{ $invoice->invoice_month?->format('F, Y') }}</td>
                                        @if ($invoice->client?->name === $invoice->client?->business_name)
                                        <td> {{$invoice->client?->business_name}} </td>
                                        @else
                                        <td> {{$invoice->client?->name}} {{$invoice->client?->business_name}} </td>
                                        @endif
                                        <td> 
                                            @if($invoice->client?->status == 'terminated')
                                            <span class="badge bg-label-danger">{{ $invoice->client?->status }}</span>
                                            @else
                                            <span class="badge bg-label-success">{{ $invoice->client?->status }}</span>
                                            @endif
                                        </td>
                                        <td> {{$invoice->client?->phone_number}} </td>
                                        <td> {{$invoice->client?->field?->name}} </td>
                                        <td> {{$invoice->user?->name}} </td>
                                        <td> {{$invoice->created_at?->format('F l d, Y, H:i A')}} </td>
                                        <td> {{$invoice->due_date?->diffForHumans()}} </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                                @foreach ( $invoice->invoice_data as $num => $service )
                                                    {{  $num +1  }}.  {{ $service->service_name }} <br> <br>
                                                @endforeach
                                            @else
                                                @foreach ( $invoice->invoice_data as $service )
                                                    {{ $service->service_name }} 
                                                @endforeach
                                            @endif

                                        </td>
                                    
                                    
                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $des => $description )
                                            
                                                {{  $des +1  }}. {{ $description->description }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $description )
                                            
                                                {{ $description->description }}
                                                
                                            @endforeach
                                        
                                            @endif
                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $guad => $guards )
                                            
                                                {{  $guad +1  }}.  {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} <br> <br>
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @else
                                            @foreach ( $invoice->invoice_data as $guards )
                                            
                                                {{ $guards->counts_as_guards ? $guards->quantity : '— (deduction)' }} 
                                                
                                            @endforeach
                                        
                                            </ol>
                                            @endif


                                        </td>

                                        <td>
                                            @if (count($invoice->invoice_data) > 1)
                                            @foreach ( $invoice->invoice_data as $rat => $rate )
                                            
                                                {{  $rat +1  }}. GH&#x20B5; {{number_format($rate->unit_price, 2) }} <br> <br>
                                                
                                            @endforeach
                                        
                                            @else
                                            @foreach ( $invoice->invoice_data as $rate )
                                            
                                                GH&#x20B5; {{number_format($rate->unit_price, 2) }}
                                                
                                            @endforeach
                                        
                                            @endif

                                        </td>

                                        <td> GH&#x20B5; {{number_format($invoice->total,2)}} </td>
                                        @if ($invoice->status == 'completed')
                                        <td> GH&#x20B5;{{ number_format($invoice->total, 2)}} </td>
                                        @elseif($invoice->status == 'uncompleted')
                                        <td> GH&#x20B5;{{ number_format($invoice->total - $invoice->balance, 2)}} </td>
                                        @else
                                        <td> GH&#x20B5; 0.00 </td>
                                        @endif

                                        @if ($invoice->status == 'unpaid')
                                        <td> GH&#x20B5; {{number_format($invoice?->total,2)}} </td> 
                                        @else
                                        <td> GH&#x20B5; {{number_format($invoice?->balance,2)}} </td> 
                                        @endif


                                        @if($invoice->status == 'completed')
                                        <td><span class="badge bg-label-success">{{$invoice->status}}</span></td>
                                        @else
                                        <td><span class="badge bg-label-danger">{{$invoice->status}}</span></td>
                                        @endif
                                        <td>
                                            @if(\App\Support\Access\Reach::url('/invoice/' . $invoice->id))
                                            <a href="{{url('invoice', $invoice->id)}}" class="btn btn-danger">
                                                <i class="icon-base bx bx-bullseye text-primary me-2"></i>
                                            </a>
                                            @endif
                                        </td>
                                </tr>
                                @endforeach
                            @endif


                        </tbody>
                    </table>
                    </div>
                </div>

            </div>

        </div>

    <br><br><br><br>
    @endsection


    @section('scripts')

    <script src="{{ asset('libs/jquery/3.7.1/jquery.js') }}"></script>
    <script src="{{ asset('libs/datatables/2.3.3/js/dataTables.js') }}"></script>
    <script src="{{ asset('libs/datatables/buttons/3.2.4/js/dataTables.buttons.js') }}"></script>
    <script src="{{ asset('libs/datatables/buttons/3.2.4/js/buttons.dataTables.js') }}"></script>
    <script src="{{ asset('libs/jszip/3.10.1/jszip.min.js') }}"></script>
    <script src="{{ asset('libs/pdfmake/0.2.7/pdfmake.min.js') }}"></script>
    <script src="{{ asset('libs/pdfmake/0.2.7/vfs_fonts.js') }}"></script>
    <script src="{{ asset('libs/datatables/buttons/3.2.4/js/buttons.html5.min.js') }}"></script>

    <script src="{{ asset('libs/datatables/columncontrol/1.1.1/js/dataTables.columnControl.min.js') }}"></script>


    <script>


        new DataTable('#myTableall', {
            responsive: true,

            layout: {
              topStart: {
                buttons: [ 
                {
                     extend: 'pageLength',
                    text: 'Show',
                    className: 'btn btn-secondary',
                    Options: [10, 25, 50, 100, 500], 
                },
                    {
                        extend: 'excelHtml5',
                        title: 'Receipts',
                        className: 'btn btn-secondary',
                        exportOptions: {
                            columns: ':visible'
                        }
                    },
                    'colvis'
                ]
            }

            },
            columnControl: [
                ['search']
            ]
        });


        new DataTable('#myTable030', {
            responsive: true,

            layout: {
              topStart: {
                buttons: [ 
                {
                     extend: 'pageLength',
                    text: 'Show',
                    className: 'btn btn-secondary',
                    Options: [10, 25, 50, 100, 500], 
                },
                    {
                        extend: 'excelHtml5',
                        title: 'Receipts',
                        className: 'btn btn-secondary',
                        exportOptions: {
                            columns: ':visible'
                        }
                    },
                    'colvis'
                ]
            }

            },
            columnControl: [
                ['search']
            ]
        });


        new DataTable('#myTable3160', {
            responsive: true,

            layout: {
              topStart: {
                buttons: [ 
                {
                     extend: 'pageLength',
                    text: 'Show',
                    className: 'btn btn-secondary',
                    Options: [10, 25, 50, 100, 500], 
                },
                    {
                        extend: 'excelHtml5',
                        title: 'Receipts',
                        className: 'btn btn-secondary',
                        exportOptions: {
                            columns: ':visible'
                        }
                    },
                    'colvis'
                ]
            }

            },
            columnControl: [
                ['search']
            ]
        });

        new DataTable('#myTable6190', {
            responsive: true,

            layout: {
              topStart: {
                buttons: [ 
                {
                     extend: 'pageLength',
                    text: 'Show',
                    className: 'btn btn-secondary',
                    Options: [10, 25, 50, 100, 500], 
                },
                    {
                        extend: 'excelHtml5',
                        title: 'Receipts',
                        className: 'btn btn-secondary',
                        exportOptions: {
                            columns: ':visible'
                        }
                    },
                    'colvis'
                ]
            }

            },
            columnControl: [
                ['search']
            ]
        });


        new DataTable('#myTable90', {
            responsive: true,

            layout: {
              topStart: {
                buttons: [ 
                {
                     extend: 'pageLength',
                    text: 'Show',
                    className: 'btn btn-secondary',
                    Options: [10, 25, 50, 100, 500], 
                },
                    {
                        extend: 'excelHtml5',
                        title: 'Receipts',
                        className: 'btn btn-secondary',
                        exportOptions: {
                            columns: ':visible'
                        }
                    },
                    'colvis'
                ]
            }

            },
            columnControl: [
                ['search']
            ]
        });

    </script>


    @endsection

</x-sales-dashboard>