<x-hr-dashboard>

    @section('css')
    <link rel="stylesheet" href="{{ asset('libs/datatables/2.3.5/css/dataTables.dataTables.css') }}" />
    <link rel="stylesheet" href="{{ asset('libs/datatables/buttons/3.2.5/css/buttons.dataTables.css') }}">    
    @endsection


  @section('side_nav')
    @include('partials.payroll_side_nav')
  @endsection


  @section('content')

  <!-- Content -->
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('salaries.salariesMonth', ['month' => \Carbon\Carbon::parse($month)->format('Y-m')])" :label="\Carbon\Carbon::parse($month)->format('F Y') . ' salaries'" />

        <div class="row">
            <div class="col-12">
                <h3 class="card-header"> <i class="icon-base bx bx-transfer-alt"></i> {{ $field->name }}   @if (isset($month)) <strong> / For Month: {{  \Carbon\Carbon::parse($month)->format('F Y') }}</strong> @endif </h3>

            </div>
        </div><br>

         @if((Auth::user()->canDo('payroll.view') || Auth::user()->canDo('payroll.reports')))
        <div class="row">
            <div class="col-lg-12 mb-4">
                <div  class="card h-100 bg-dark text-white">
                    <div class="card-body">
                        <div class="card-title d-flex align-items-start justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="{{ asset('img/icons/unicons/paypal.png') }}"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <p class="mb-1"><strong> FIELD OFFICE :  {{ strtoupper($field->name) }}  </strong> </p> <br>
                        <h4 class="card-title mb-3 text-white"><strong> GH&#x20B5;  {{ number_format($salariessDate->sum('amnt_ded_cof_start_date'), 2) }} </strong> </h4> <br>
                        <small class="fw-medium"> NET SALARY : GH&#x20B5; {{ number_format($salariessDate->sum('net_salary'), 2) }}  </small> <br>

                    </div>
                </div>
            </div>
        </div> <br>
        @endif

        <!-- Table -->  
        <hr> <br>
        <div class="row">
            <div class="col-lg-12 mb-4">
                <div class="card">
                    <h5 class="card-header"> Salaries Start Date  </h5>
                    <div class="card-body"> 
                    <div class="table-responsive text-nowrap">
                        <table class="table table-hover" id="myTable">
                            <thead class="table-dark">
                                <tr>
                                    <th>#</th>
                                    <th> Month </th>
                                    <th>EMP. ID</th>
                                    <th> EMPLOYEE NAME </th>
                                    <th>ROLE</th>
                                    <th> FIELD OFFICE </th>
                                    <th> CLIENT </th>
                                    <th>LOCATION</th>
                                    <th>GH&#x20B5; START DATE DED </th>
                                    <th>GH&#x20B5; NET SALARY</th>
                                </tr>
                            </thead>
                            <tbody class="table-border-bottom-0">
                                @foreach($salariessDate as $key => $sDate)
                                <tr>
                                    <td> {{ $key + 1 }} </td>
                                    <td> {{ $sDate->salary_month?->format('F, Y') }} </td>
                                    <td> {{$sDate->employee_id}} </td>
                                    <td> {{ strtoupper($sDate->employee->name) }} </td>
                                    <td> {{ $sDate->role?->name }} </td>
                                    <td> {{ $sDate->field->name }} </td>
                                    <td> {{ $sDate->client?->name }} {{ $sDate->client?->business_name }} </td>
                                    <td> {{ $sDate->location }} </td>
                                    <td> {{ number_format($sDate->amnt_ded_cof_start_date, 2) }} </td>
                                    <td> {{ number_format($sDate->net_salary, 2) }} </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    </div>
                </div>
            </div>
        </div>



    </div>
  <!-- / Content -->

  @endsection


    @section('scripts')

    <script src="{{ asset('libs/jquery/3.7.1/jquery.js') }}"></script>
    <script src="{{ asset('libs/datatables/2.3.5/js/dataTables.js') }}"></script>
    <script src="{{ asset('libs/datatables/buttons/3.2.5/js/dataTables.buttons.js') }}"></script>
    <script src="{{ asset('libs/datatables/buttons/3.2.5/js/buttons.dataTables.js') }}"></script>
    <script src="{{ asset('libs/datatables/buttons/3.2.5/js/buttons.html5.min.js') }}"></script>
    <script src="{{ asset('libs/datatables/buttons/3.2.5/js/buttons.colVis.min.js') }}"></script>
    <script src="{{ asset('libs/jszip/3.10.1/jszip.min.js') }}"></script>
    <script src="{{ asset('libs/pdfmake/0.2.7/pdfmake.min.js') }}"></script>
    <script src="{{ asset('libs/pdfmake/0.2.7/vfs_fonts.js') }}"></script>


    <script>
       
      new DataTable('#myTable', {
        //  dom: 'Blfrtip',
        //  stateSave: false,
        columnControl: [ ['search'] ],
        layout: {
            topStart: {
                buttons: [ 
                {
                     extend: 'pageLength',
                    text: 'Show',
                    className: 'btn btn-secondary',
                    Options: [10, 25, 50, 100, 250, 500, 1000, 2000], 
                },
                    {
                        extend: 'excelHtml5',
                        title:  "{{ $field->name . ' START DATE DEDUCTIONS ' . \Carbon\Carbon::parse($month)->format('F Y')}}",
                        className: 'btn btn-secondary',
                        exportOptions: {
                            columns: ':visible'
                        }
                    },
                ]
            }
        },
                
    });



    </script>

    @endsection
</x-hr-dashboard>