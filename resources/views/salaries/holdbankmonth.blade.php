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
        <x-back-link :href="route('salaries.bankMonth', [$bank->id, \Carbon\Carbon::parse($month)->format('Y-m-d')])" :label="($bank->name ?? 'Bank') . ' · ' . \Carbon\Carbon::parse($month)->format('F Y')" />

        <div class="row">
            <div class="col-12">
                <h3 class="card-header"> <i class="icon-base bx bx-transfer-alt"></i> {{ $bank->name }}   @if (isset($month)) <strong> / For Month: {{  \Carbon\Carbon::parse($month)->format('F Y') }}</strong> @endif </h3>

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
                        <p class="mb-1"><strong> HOLD BANK NAME :  {{ strtoupper($bank->name) }}  </strong> </p> <br>
                        <h4 class="card-title mb-3 text-white"><strong> GH&#x20B5;  {{ number_format(\App\Support\SalaryBalance::sum($BankSalaries), 2) }} </strong> </h4> 
                        <h6 class="card-title mb-3 text-white"> TOTAL HOLD EMPLOYEES : GH&#x20B5; {{ $BankSalaries->count() }}  </h6>

                    </div>
                </div>
            </div>
        </div> <br>
        @endif
       
        <div class="card-header  ml-2  d-none d-lg-block">
                  @include('flash-messages')
        </div> <br>
      
        <!-- Table -->  
        <hr> <br>
        <div class="row">
            @include('partials.pay_priority_summary', ['rows' => $BankSalaries, 'held' => $BankSalaries, 'mode' => 'held'])
            <form action="/salariesDeleteMultiple" method="POST">
                @csrf
                    <div class="col-lg-12 mb-4">
                            <input type="hidden" name="action_type" id="salary_action_type" value="" />
                            <input class="form-check-input form-check-inline" type="checkbox" value="" id="options" />

                                <div class="form-check form-check-inline">
                                    
                                    @if(Auth::user()->canDo('payroll.pay'))
                                    <button class="btn btn-success" data-action="main" onclick="document.getElementById('salary_action_type').value='main'; return confirm('Kindly Confirm?')" type="submit"> <i class="icon-base bx bx-recycle"> </i> {{ __('Move to Main') }}</button>                   
                                    @endif
                            
                                </div>

                            
                        <div class="card">
                            <h5 class="card-header"> Salaries Paid via Banks  </h5>
                            <div class="card-body"> 
                            <div class="table-responsive text-nowrap">
                                @php $shiftInfo = \App\Support\SalaryShifts::forSalaries($BankSalaries); @endphp
                                @include('salaries._shifts_bar')
                                <table class="table table-hover" id="myTable">
                                    <thead class="table-dark">
                                        <tr>
                                            <th></th>
                                            <th>#</th>
                                            <th>PAY</th>
                                            <th>STAFF ID</th>
                                            <th>STATUS</th>
                                            <th> NAME </th>
                                            <th>SHIFT</th>
                                            <th>WORKED</th>
                                            <th>FIELD</th>
                                            <th> ROLE</th>
                                            <th>CLIENT</th>
                                            <th>LOCATION</th>
                                            <th>BRANCH CODE</th>
                                            <th>BRANCH</th>
                                            <th>ACCOUNT NUMBER</th>
                                            <th>  GH&#x20B5; NET SALARY</th>
                                            <th>CREATED BY</th>
                                            <th>UPDATED</th>
                                            <th>UPDATED BY</th>
                                            <th>PERIOD</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="table-border-bottom-0">
                                        @foreach($BankSalaries as $key => $salary)
                                        <tr>
                                            <td> <input class="checkBoxes form-check-input" type="checkbox" name="salary[]" value="{{ $salary->id }}" /> </td>
                                            <td> {{ $key + 1 }} </td>
                                            <td data-order="{{ (int) $salary->pay_priority }}" data-search="pay-{{ ['normal', 'priority', 'urgent'][(int) $salary->pay_priority] ?? 'normal' }}"><x-pay-priority :level="$salary->pay_priority" :reason="$salary->pay_priority_reason" /></td>
                                            <td> {{ employee_no($salary->employee?->id) }} </td>
                                                                                                                                        
                                                    @if($salary->payment_status == 'hold')
                                                        <td> <span class="badge bg-label-warning"> {{ $salary->payment_status }} </span> </td>
                                                    @else 
                                                        <td> <span class="badge bg-label-danger">  {{ $salary->payment_status }} </span> </td>
                                                    @endif

                                            <td> {{ strtoupper($salary->employee?->name) }} </td>
                                            <td data-order="{{ $shiftInfo[$salary->id]['shift'] ?? 'zz' }}">{!! \App\Support\SalaryShifts::badge($shiftInfo[$salary->id]['shift'] ?? null, $shiftInfo[$salary->id]['snapshot'] ?? true, $shiftInfo[$salary->id]['now'] ?? null) !!}</td>
                                            <td>{!! \App\Support\SalaryShifts::worked($shiftInfo[$salary->id]['worked'] ?? null, $shiftInfo[$salary->id]['shift'] ?? null) !!}</td>
                                            <td> {{ strtoupper($salary->field?->name) }} </td>
                                            <td> {{ strtoupper( $salary->employee?->role?->name) }} </td>
                                            <td> {{ $salary->client?->name || $salary->client?->business_name ? strtoupper($salary->client?->name) . strtoupper($salary->client?->business_name) :  strtoupper($salary->location) }} </td>
                                            <td> {{ strtoupper($salary?->location) }} </td>
                                            <td> {{ $salary->paymentInfo?->branch_code }} </td>
                                            <td> {{ strtoupper($salary->branch)}} </td>
                                            <td> {{ $salary->account_number }} </td>
                                            <td> {{ number_format($salary->toPay(), 2) }}{!! \App\Support\SalaryBalance::note($salary) !!} </td>
                                            <td> {{  $salary->user?->name }} </td>
                                            <td> {{$salary->updated_at->format('F l d, Y, H:i A')}} </td>
                                            <td> {{ $salary->user1?->name }} </td>
                                            <td> {{$salary->updated_at->diffForHumans()}} </td>
                                            <td>
                                                <div class="dropdown">
                                                    <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown">
                                                        <i class="icon-base bx bx-dots-vertical-rounded"></i>
                                                    </button>
                                                    <div class="dropdown-menu">
                                                        <a class="dropdown-item" href="{{url('salaries', $salary->id)}}"><i class="icon-base bx bxs-bullseye"></i> view</a>
                                                        <a class="dropdown-item" href="/salaries/{{$salary->id}}/edit"><i class="icon-base bx bx-edit-alt me-1"></i> Edit</a>

                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            </div>
                        </div>
                    </div>
            </form>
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
          order: [[2, 'desc']],   // PAY column: pay first, then pay early (rows arrive name-sorted; sort is stable)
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
                    Options: [10, 25, 50, 100], 
                },
                    {
                        extend: 'excelHtml5',
                        title:  "{{ $bank->name . ' BANK SALARY ' . \Carbon\Carbon::parse($month)->format('F Y')}}",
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

    <script>
        $(document).ready(function() {
            $('#options').change(function() {
                $('.checkBoxes').prop('checked', function(i, val) {
                    return !val;
                });
            });
        });
    </script>

        @include('partials.pay_priority_script', ['table' => '#myTable', 'col' => 2])

    @endsection
</x-hr-dashboard>