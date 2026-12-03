<x-sales-dashboard>

    @section('css')
    <link rel="stylesheet" href="{{asset('vendor/css/datatables.css')}}" />
    @endsection

    @section('side_nav')
    <!-- Menu -->
  @include('partials.side_nav')
    <!-- / Menu -->
    @endsection



    @section('content')

    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span><i class="bx bx-info-circle me-1"></i> This list is being retired. What each client owes is now worked out from their receipts — see
                <strong>Aged receivables</strong> and each client's <strong>statement of account</strong>.</span>
            <a class="btn btn-sm btn-primary" href="{{ route('receivables.aged') }}">Open aged receivables</a>
        </div>


        <div class="row">
            <div class="col-6">
                <h3 class="card-header text-info"> <i class="icon-base bx bx-bxs-receipt"></i> Transactions {{ Auth::user()->field->name }} </h3>
            </div>
        </div><br>
        <br>
        <!-- end of cards -->


        <div class="row g-6">
            <div class="col-xl-12">
                <div class="nav-align-top">
                    {{-- One tab per office the user may see (every office for head office, else theirs and
                         its sub-offices): App\Support\Offices, so new offices appear automatically. --}}
                    <ul class="nav nav-pills mb-4 nav-fill" role="tablist">
                        @foreach($offices as $office)
                        <li class="nav-item mb-1 mb-sm-0">
                            <button
                                type="button"
                                class="nav-link {{ $loop->first ? 'active' : '' }}"
                                role="tab"
                                data-bs-toggle="tab"
                                data-bs-target="#navs-pills-justified-office-{{ $office->id }}"
                                aria-controls="navs-pills-justified-office-{{ $office->id }}"
                                aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                                <span class="d-none d-sm-inline-flex align-items-center">
                                    <i class="icon-base bx bx-home icon-sm me-1_5"></i>{{ $office->name }}
                                    <span class="badge rounded-pill bg-danger ms-1_5">{{ $office->count }}</span>
                                </span>
                                <i class="icon-base bx bx-home icon-sm d-sm-none"></i>
                            </button>
                        </li>
                        @endforeach
                    </ul>

                    <div class="tab-content">
                        @foreach($offices as $office)
                        <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="navs-pills-justified-office-{{ $office->id }}" role="tabpanel">
                            <div class="table-responsive">
                                <table class="display office-transactions">
                                    <thead>
                                        <tr>
                                            <th>Invoice No.</th>
                                            <th>Receipt No.</th>
                                            <th>Client Name</th>
                                            <th>Business Name </th>
                                            <th>Invoice Amount </th>
                                            <th>Receipt Amount</th>
                                            <th> Date </th>
                                            <th>Balance</th>
                                            <th> Status </th>
                                        </tr>
                                    </thead>
                                    <tbody class="table-border-bottom-0">
                                        @foreach($office->rows as $transaction)
                                        <tr>
                                            <td> {{ invoice_no($transaction->invoice_id) }} </td>
                                            <td> {{ receipt_no($transaction->receipt_id) }} </td>
                                            <td> {{$transaction->client?->name}} </td>
                                            <td> {{$transaction->client?->business_name}} </td>
                                            <td> GH&#8373; {{$transaction->invoice_amount}} </td>
                                            <td> GH&#8373;{{$transaction->receipt_amount}} </td>
                                            <td> {{$transaction->created_at?->diffForHumans()}} </td>
                                            <td> {{$transaction->balance}} </td>
                                            @if($transaction->status == 'completed')
                                            <td> <span class="badge bg-label-success"> {{$transaction->status}} </span> </td>
                                            @else
                                            <td> <span class="badge bg-label-danger"> {{$transaction->status}} </span> </td>
                                            @endif
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>


    </div>
    @endsection

    @section('scripts')

    <script src="{{asset('vendor/js/datatables.js')}}"></script>
    <script>
        document.querySelectorAll('table.office-transactions').forEach(function (t) { new DataTable(t); });
    </script>
    @endsection
</x-sales-dashboard>