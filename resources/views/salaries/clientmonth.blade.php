<x-hr-dashboard>

    @section('css')
    <link rel="stylesheet" href="{{ asset('libs/datatables/2.3.5/css/dataTables.dataTables.css') }}" />
    <link rel="stylesheet" href="{{ asset('libs/datatables/buttons/3.2.5/css/buttons.dataTables.css') }}">    
    <link href="{{ asset('libs/datatables/columncontrol/1.1.1/css/columnControl.dataTables.min.css') }}" rel="stylesheet">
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
                <h3 class="card-header"> <i class="icon-base bx bx-transfer-alt"></i> {{ $client->name }}{{ $client->business_name }}    @if (isset($month)) <strong> / For Month: {{  \Carbon\Carbon::parse($month)->format('F Y') }}</strong> @endif </h3>

            </div>
        </div><br>

         @if((Auth::user()->canDo('payroll.view') || Auth::user()->canDo('payroll.reports')))
        <div class="row">
            <div class="col-lg-6 mb-4">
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
                        <p class="mb-1"><strong> CLIENT NAME :  {{ strtoupper($client->name) }}   {{ strtoupper($client->business_name) }} </strong> </p> <br>
                        <h4 class="card-title mb-3 text-white"><strong> GH&#x20B5;  {{ number_format(\App\Support\SalaryBalance::sum($salariesClients), 2) }} </strong> </h4> <br>
                         <h6  class="card-title mb-3 text-white">TOTAL PENDING : GH&#x20B5;  {{ number_format(\App\Support\SalaryBalance::sum($ClientSalariespending), 2) }}   |   PENDING EMPLOYEES :  {{ $ClientSalariespending->count() }}  </h6> 
                        <h6  class="card-title mb-3 text-white"> TOTAL APPROVED : GH&#x20B5; {{ number_format(\App\Support\SalaryBalance::sum($ClientSalariesapproved), 2) }} |   APPROVED EMPLOYEES :  {{ $ClientSalariesapproved->count() }} </h6> 
                        <h6  class="card-title mb-3 text-white"> TOTAL HOLD : GH&#x20B5; {{ number_format(\App\Support\SalaryBalance::sum($ClientSalarieshold), 2) }}  |   HOLD EMPLOYEES :  {{ $ClientSalarieshold->count() }} </h6> <hr>
                        <h6  class="card-title mb-3 text-white"> OVERALL TOTAL  : GH&#x20B5; {{ number_format(\App\Support\SalaryBalance::sum($ClientSalariesAll), 2) }} |   OVERALL EMPLOYEES :  {{ $ClientSalariesAll->count() }} </h6>

                    </div>
                </div>
            </div>
            <div class="col-lg-6 mb-4">
                <div  class="card h-100 bg-dark text-white">
                    <div class="card-body text-end">
                        <div class="card-title d-flex align-items-end justify-content-between mb-4">
                            <div class="avatar flex-shrink-0">
                                <img
                                    src="{{ asset('img/icons/unicons/paypal.png') }}"
                                    alt="chart success"
                                    class="rounded" />
                            </div>
                        </div>
                        <h4 class="card-title mb-3 text-white"><strong> CASH : GH&#x20B5; {{ number_format(\App\Support\SalaryBalance::sum($salariesClients->where('payment_type', 'Cash')), 2) }}   |  {{ $salariesClients->where('payment_type', 'Cash')->count() }} </strong> </h4> <br>
                        <h4 class="card-title mb-3 text-white"><strong> BANK : GH&#x20B5;  {{ number_format(\App\Support\SalaryBalance::sum($salariesClients->where('payment_type', 'Bank')), 2) }} |  {{ $salariesClients->where('payment_type', 'Bank')->count() }} </strong> </h4> <br>
                        <hr>
                        <h6 class="card-title mb-3 text-white"><strong> CASH HOLD : GH&#x20B5; {{ number_format(\App\Support\SalaryBalance::sum($ClientSalarieshold->where('payment_type', 'Cash')), 2) }} | {{ $ClientSalarieshold->where('payment_type', 'Cash')->count() }} </strong> </h6> <br>
                        <h6 class="card-title mb-3 text-white"><strong> BANK HOLD : GH&#x20B5; {{ number_format(\App\Support\SalaryBalance::sum($ClientSalarieshold->where('payment_type', 'Bank')), 2) }} | {{ $ClientSalarieshold->where('payment_type', 'Bank')->count() }} </strong> </h6> <br>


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
            @include('partials.pay_priority_summary', ['rows' => $salariesClients, 'held' => $ClientSalarieshold, 'holdUrl' => url('salariesClientHoldMonth/' . $client->id . '/' . \Carbon\Carbon::parse($month)->format('Y-m-d'))])
            <form action="/salariesDeleteMultiple" method="POST">
                @csrf
                    <div class="col-lg-12 mb-4">
                        <input type="hidden" name="action_type" id="salary_action_type" value="" />
                        <input class="form-check-input form-check-inline" type="checkbox" value="" id="options" />
                        @include('salaries._funds_bar', ['month' => $month, 'channel' => null])
@php $payListMap = \App\Support\PayList::statusMap($salariesClients); $budgetMap = \App\Support\SalaryBudget::map($salariesClients); $unapproved = \App\Support\SalaryUnapproval::latest($salariesClients->where('payment_status', 'pending')->pluck('id')); @endphp
                       @if(\App\Support\PayList::canSave(Auth::user()))
                           <button class="btn btn-success" data-action="save" onclick="document.getElementById('salary_action_type').value='save';" type="submit"> <i class="icon-base bx bx-list-plus"> </i> {{ __('Save to pay list') }}</button>
                            <button class="btn btn-outline-primary ms-1" data-action="budget" onclick="document.getElementById('salary_action_type').value='budget';" type="submit" title="Choose guards before funding, to know how much to fund. No funds needed; nothing is reserved or paid."> <i class="icon-base bx bx-calculator"> </i> <span>Save to budget</span></button>
                       @endif
                       @if(Auth::user()->canDo('payroll.pay'))
                        <div class="form-check form-check-inline">
                            <button class="btn btn-danger m-4" data-action="hold" onclick="document.getElementById('salary_action_type').value='hold'; return confirm('Kindly Confirm?')" type="submit"> <i class="icon-base bx bx-bxs-file-plus"> </i> {{ __(' Hold') }}</button>
                        </div>
                        @endif
                        @include('salaries._unapprove', ['actionField' => 'salary_action_type'])
                        <div class="card">
                            <h5 class="card-header"> Client Employee Salaries  </h5>
                            <div class="card-body"> 
                            <div class="table-responsive text-nowrap">
                                @php $shiftInfo = \App\Support\SalaryShifts::forSalaries($salariesClients); @endphp
                                @include('salaries._shifts_bar')
                                <table class="display" id="myTable">
                                    <thead class="table-border-bottom-0">
                                        <tr>

                                            <th></th>
                                            <th>#</th>
                                            <th>PAY</th>
                                            <th>Staff ID</th>
                                        <th>Status</th>
                                        <th>Hold Reason</th>
                                        <th>Month</th>
                                        <th>Name</th>
                                        <th>SHIFT</th>
                                        <th>WORKED</th>
                                        <th> Department </th>
                                        <th> Role</th>
                                        <th> Field </th>
                                        <th> Emp. Type </th>
                                        <th> Client </th>
                                        <th> Location </th>
                                        <th> Inv. Status </th>
                                        <th> SSNIT No.</th>
                                        <th> TIN No.</th>
                                        <th> Payment Type</th>
                                        <th> Bank Name </th>
                                        <th> Branch </th>
                                        <th> Account No.</th>
                                        <th> Basic Salary</th>
                                        <th> Allowances</th>
                                        <th> airtime_allowance</th>
                                        <th> overtime</th>
                                        <th> reimbursements </th>
                                        <th> transport_allowance</th>
                                        <th> ssnit_tier2_5</th>
                                        <th> ssnit_tier2_5d</th>
                                        <th> tax</th>
                                        <th> ssnit_tier1_0_5</th>
                                        <th> welfare </th>
                                        <th> maintenance</th>
                                        <th> absent</th>
                                        <th> boot</th>
                                        <th> iou</th>
                                        <th> hostel</th>
                                        <th> insurance</th>
                                        <th> reprimand</th>
                                        <th> scouter </th>
                                        <th> raincoat </th>
                                        <th> meal </th>
                                        <th> loan </th>
                                        <th> walkin </th>
                                        <th> amnt_ded_cof_start_date</th>
                                        <th> other_deductions</th>
                                        <th> gross_salary </th>
                                        <th> total_deductions</th>
                                        <th> net_salary </th>
                                            <th>CREATED BY</th>
                                            <th>UPDATED</th>
                                            <th>UPDATED BY</th>
                                            <th>PERIOD</th>
                                            <th>ACTION</th>
                                        </tr>
                                    </thead>
                                    <tbody class="table-border-bottom-0">
                                        @foreach($salariesClients as $key => $salary)
                                        <tr>
                                            <td> <input class="checkBoxes form-check-input" type="checkbox" name="salary[]" value="{{ $salary->id }}" data-net="{{ $salary->toPay() }}" data-channel="{{ \App\Support\SalaryFunding::channelOf($salary) }}" data-status="{{ $salary->payment_status }}" data-list="{{ $payListMap[$salary->id] ?? '' }}" />@if(isset($payListMap[$salary->id]))<span class="badge rounded-pill ms-1" style="background:{{ $payListMap[$salary->id] === 'confirmed' ? '#dcfce7;color:#166534' : '#e0e7ff;color:#3730a3' }}">{{ ucfirst($payListMap[$salary->id]) }}</span>@elseif(isset($budgetMap[$salary->id]) && $salary->payment_status === 'pending')<span class="badge rounded-pill ms-1" style="background:#fef3c7;color:#92400e">Budget</span>@endif </td>
                                            <td> {{ $key + 1 }} </td>
                                            <td data-order="{{ (int) $salary->pay_priority }}" data-search="pay-{{ ['normal', 'priority', 'urgent'][(int) $salary->pay_priority] ?? 'normal' }}"><x-pay-priority :level="$salary->pay_priority" :reason="$salary->pay_priority_reason" /></td>
                                            <td> {{ employee_no($salary->employee?->id) }} </td>

                                                    @if ($salary->payment_status == 'pending')
                                                    <td>    <span class="badge bg-label-info"> {{ $salary->payment_status }} </span> <br> {{ $salary->status2 }} <br> {{$salary->approval_date?->format('F l d, Y')}} <br> {{  $salary->user2?->name }} {!! \App\Support\SalaryUnapproval::hint($unapproved[$salary->id] ?? null) !!} </td>
                                                    @elseif($salary->payment_status == 'hold')
                                                    <td> <span class="badge bg-label-warning"> {{ $salary->payment_status }} </span> </td>
                                                    @elseif($salary->payment_status == 'rejected')
                                                    <td> <span class="badge bg-label-danger"> {{ $salary->payment_status }} </span> </td>
                                                    @else
                                                    <td>  <br>  <span class="badge bg-label-success"> {{ $salary->payment_status }} </span> <br> {{ $salary->status2 }} <br> {{$salary->approval_date?->format('F l d, Y')}} <br> {{  $salary->user2?->name }}  </td>
                                                    @endif
                                                    <td> <textarea type="text" name="hold_reason[{{ $salary->id }}]" class="form-control"> {{ $salary?->hold_reason }} </textarea> </td>
                                                    <td> {{$salary->salary_month?->format('F, Y')}} </td>
                                                    <td> {{ strtoupper($salary->employee?->name) }} </td>
                                                    <td data-order="{{ $shiftInfo[$salary->id]['shift'] ?? 'zz' }}">{!! \App\Support\SalaryShifts::badge($shiftInfo[$salary->id]['shift'] ?? null, $shiftInfo[$salary->id]['snapshot'] ?? true, $shiftInfo[$salary->id]['now'] ?? null) !!}</td>
                                                    <td>{!! \App\Support\SalaryShifts::worked($shiftInfo[$salary->id]['worked'] ?? null, $shiftInfo[$salary->id]['shift'] ?? null) !!}</td>
                                                    <td> {{ $salary->department?->name }} </td>
                                                    <td> {{ $salary->role?->name }} </td>
                                                    <td> {{ $salary->field?->name }} </td>
                                                    <td> {{ $salary->employee?->worker_type }} </td>
                                                    <td> {{ $salary->client?->name }} {{ $salary->client?->business_name }}</td>
                                                    <td> {{ $salary->location }} </td>
                                                    <td> {{ $salary->client?->invoices()->whereBetween('invoice_month', \App\Support\PayrollMonth::span($month))->pluck('status') }} </td>
                                                    <td> {{$salary->employee?->ssnit_number}}</td>
                                                    <td> {{$salary->employee?->tin_number}}</td>
                                                    <td> {{$salary->payment_type}}</td>
                                                    <td> {{$salary->bank?->name}}</td>
                                                    <td> {{$salary->branch}}</td>
                                                    <td> {{$salary->account_number}}</td>
                                                    <td> {{$salary->basic_salary}}</td>
                                                    <td> {{$salary->allowances}}</td>
                                                    <td> {{$salary->airtime_allowance}}</td>
                                                    <td> {{$salary->overtime}}</td>
                                                    <td> {{$salary->reimbursements}}</td>
                                                    <td> {{$salary->transport_allowance}}</td>
                                                    <td> {{$salary->ssnit_tier2_5}}</td>
                                                    <td> {{$salary->ssnit_tier2_5d}}</td>   
                                                    <td> {{$salary->tax}} </td>                            
                                                    <td> {{$salary->ssnit_tier1_0_5}} </td>                            
                                                    <td> {{$salary->welfare}} </td>                            
                                                    <td> {{$salary->maintenance}} </td>                            
                                                    <td> {{$salary->absent}} </td>                            
                                                    <td> {{$salary->boot}} </td>                            
                                                    <td> {{$salary->iou}} </td>                            
                                                    <td> {{$salary->hostel}} </td>                            
                                                    <td> {{$salary->insurance}} </td>                            
                                                    <td> {{$salary->reprimand}} </td>                            
                                                    <td> {{$salary->scouter}} </td>                            
                                                    <td> {{$salary->raincoat}} </td>                            
                                                    <td> {{$salary->meal}} </td>                            
                                                    <td> {{$salary->loan}} </td>                            
                                                    <td> {{$salary->walkin}} </td>                            
                                                    <td> {{$salary->amnt_ded_cof_start_date}} </td>                            
                                                    <td> {{$salary->other_deductions}} </td>                            
                                                    <td> {{$salary->gross_salary}} </td>                            
                                                    <td> {{$salary->total_deductions}} </td>                            
                                                    <td> {{ number_format($salary->toPay(), 2, '.', '') }}{!! \App\Support\SalaryBalance::note($salary) !!} </td>  


                                            <td>{{  $salary->user?->name }}</td>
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

    <script src="{{ asset('libs/datatables/columncontrol/1.1.1/js/dataTables.columnControl.min.js') }}"></script>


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
                    Options: [10, 25, 50, 100, 250, 500, 1000, 2000], 
                },
                    {
                        extend: 'excelHtml5',
                        title:  "{{ $client->name.  $client->business_name . ' CASH SALARIES ' . \Carbon\Carbon::parse($month)->format('F Y')}}",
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