<x-sales-dashboard>

    @section('css')
    <link rel="stylesheet" href="{{ asset('libs/datatables/2.3.3/css/dataTables.dataTables.css') }}" />
    <link rel="stylesheet" href="{{ asset('libs/datatables/buttons/3.2.4/css/buttons.dataTables.css') }}">
    @endsection



    @section('side_nav')
    <!-- Menu -->
  @include('partials.side_nav')
    <!-- / Menu -->
    @endsection




    @section('content')

    <div class="container-xxl flex-grow-1 container-p-y">

        <div class="row">
            <div class="col-12">
                <h3 class="card-header text-danger"> <i class="icon-base bx bx-bxs-receipt"></i> All Collections </h3>
            </div>
        </div><br>

        @if(Auth::user()->seesEveryOffice('receipts'))
        <div class="row">
            @foreach($offices as $office)
            <div class="col-lg-2">
                <div style="background: crimson; color: white;" class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <p class="mb-1"><strong> {{ $office->label }} </strong> </p>
                        <h4 class="card-title mb-3 text-white"><strong>GH&#x20B5;{{number_format($office->total, 2)}} </strong> </h4>
                        <small class="fw-medium"> TOTAL COLLECTIONS : <strong> {{$office->count}}</strong> </small>
                    </div>
                </div>
            </div>
            @endforeach

        </div>
        @elseif(isset($mine))
        <div class="row">
            <div class="col-xxl-12 mb-6 order-0">
                <div style="background: crimson; color: white;" class="card h-100">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="img/icons/unicons/paypal.png"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <p class="mb-1"><strong> {{ $mine->label }} </strong> </p>
                        <h4 class="card-title mb-3 text-white"><strong>GH&#x20B5;;{{number_format($mine->total, 2)}} </strong> </h4>
                        <small class="fw-medium"> TOTAL COLLECTIONS : <strong> {{$mine->count}}</strong> </small>
                    </div>
                </div>
            </div>
        </div>
        @endif
        <br><br>

        <div class="row">
            <div class="col">
                <table id="myTable" class="display">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Period</th>
                            <th>Cash Amount</th>
                            <th>Momo Amount</th>
                            <th>Cheque Amount </th>
                            <th> Transfer Amount </th>
                            <th>Status</th>
                            <th>Exp id</th>
                            <th>Expense Amount</th>
                            <th> Total_Amount </th>
                            <th>Date Created</th>
                            <th>Branch</th>
                        </tr>
                    </thead>
                    <tbody>

                        @if(Auth::user()->seesEveryOffice('receipts'))
                        @foreach($collections as $collection)
                        <tr>
                            <td> {{$collection->id}}</td>
                            <td> {{$collection->created_at->diffForHumans()}}</td>
                            <td>GH&#x20B5; {{number_format($collection->cash_amount, 2)}}</td>
                            <td>GH&#x20B5; {{number_format($collection->momo_amount, 2)}}</td>
                            <td>GH&#x20B5; {{number_format($collection->cheque_amount, 2)}}</td>
                            <td>GH&#x20B5; {{number_format($collection->transfer_amount, 2)}}</td>

                            @if($collection->status == 'Deposited')
                            <td><span class="badge bg-label-success">{{$collection->status}}</span></td>
                            @else
                            <td><span class="badge bg-label-danger">{{$collection->status}}</span></td>
                            @endif

                            <td> {{$collection->expenses_id}} </td>
                            <td>GH&#x20B5; {{number_format($collection->expenses_amount, 2)}} </td>
                            <td>GH&#x20B5; {{number_format($collection->total_amount, 2)}}</td>
                            <td> {{$collection->created_at->format('l F d, Y, H:i A')}}</td>
                            <td> {{$collection->field?->name}} </td>
                        </tr>
                        @endforeach
                        @elseif(isset($mine))
                        @foreach($mine->rows as $collection)
                        <tr>
                            <td> {{$collection->id}}</td>
                            <td> {{$collection->created_at->diffForHumans()}}</td>
                            <td>GH&#x20B5; {{number_format($collection->cash_amount, 2)}}</td>
                            <td>GH&#x20B5; {{number_format($collection->momo_amount, 2)}}</td>
                            <td>GH&#x20B5; {{number_format($collection->cheque_amount, 2)}}</td>
                            <td>GH&#x20B5; {{number_format($collection->transfer_amount, 2)}}</td>

                            @if($collection->status == 'Deposited')
                            <td><span class="badge bg-label-success">{{$collection->status}}</span></td>
                            @else
                            <td><span class="badge bg-label-danger">{{$collection->status}}</span></td>
                            @endif

                            <td> {{$collection->expenses_id}} </td>
                            <td>GH&#x20B5; {{number_format($collection->expenses_amount, 2)}} </td>
                            <td>GH&#x20B5; {{number_format($collection->total_amount, 2)}}</td>
                            <td> {{$collection->created_at->format('l F d, Y, H:i A')}}</td>
                            <td> {{$collection->field?->name}} </td>
                        </tr>
                        @endforeach
                        @endif
                    </tbody>
                </table>

            </div>
        </div>
    </div>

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


    <script>
        new DataTable('#myTable', {
            responsive: true,

            layout: {
                topStart: {
                    buttons: ['excelHtml5', 'pdfHtml5']
                }
            }
        });
    </script>


    @endsection

</x-sales-dashboard>