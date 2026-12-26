<x-hr-dashboard>

    @section('css')
    <link rel="stylesheet" href="{{ asset('libs/datatables/2.3.5/css/dataTables.dataTables.css') }}" />
    <!-- <link rel="stylesheet" href="{{ asset('libs/datatables/buttons/3.2.5/css/buttons.dataTables.css') }}">     -->
    <link href="{{ asset('libs/datatables/columncontrol/1.1.1/css/columnControl.dataTables.min.css') }}" rel="stylesheet">

    <link rel="stylesheet" href="{{ asset('libs/datatables/fixedheader/4.0.5/css/fixedHeader.dataTables.css') }}">
    <link rel="stylesheet" href="{{ asset('libs/datatables/fixedcolumns/5.0.5/css/fixedColumns.dataTables.css') }}">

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
                        <p class="mb-1"><strong> BANK NAME :  {{ strtoupper($bank->name) }}  </strong> </p> <br>
                        <h4 class="card-title mb-3 text-white"><strong> GH&#x20B5;  {{ number_format(\App\Support\SalaryBalance::sum($BankSalaries), 2) }} </strong> </h4> <br>
                        <h6  class="card-title mb-3 text-white">TOTAL PENDING : GH&#x20B5;  {{ number_format(\App\Support\SalaryBalance::sum($BankSalariespending), 2) }}   |   PENDING EMPLOYEES :  {{ $BankSalariespending->count() }}  </h6> 
                        <h6  class="card-title mb-3 text-white"> TOTAL APPROVED : GH&#x20B5; {{ number_format(\App\Support\SalaryBalance::sum($BankSalariesapproved), 2) }} |   APPROVED EMPLOYEES :  {{ $BankSalariesapproved->count() }} </h6> 
                        <h6  class="card-title mb-3 text-white"> TOTAL HOLD : GH&#x20B5; {{ number_format(\App\Support\SalaryBalance::sum($BankSalarieshold), 2) }}  |   HOLD EMPLOYEES :  {{ $BankSalarieshold->count() }} </h6> <hr>
                        <h6  class="card-title mb-3 text-white"> OVERALL TOTAL  : GH&#x20B5; {{ number_format(\App\Support\SalaryBalance::sum($BankSalariesAll), 2) }} |   OVERALL EMPLOYEES :  {{ $BankSalariesAll->count() }} </h6>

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
            @include('partials.pay_priority_summary', ['rows' => $BankSalaries, 'held' => $BankSalarieshold, 'holdUrl' => route('salaries.bankholdMonth', [$bank->id, \Carbon\Carbon::parse($month)->format('Y-m-d')])])
            @include('partials.invoice_status_summary', ['rows' => $BankSalaries, 'clientPayments' => $clientPayments, 'month' => $month])
            <form action="/salariesDeleteMultiple" method="POST" id="salaryMonthForm">
                @csrf
                    <div class="col-lg-12 mb-4">
                            <input type="hidden" name="action_type" id="action_type" value="" />
                            <input class="form-check-input form-check-inline" type="checkbox" value="" id="options" />

                        @include('salaries._funds_bar', ['month' => $month, 'channel' => 'bank'])
@php $payListMap = \App\Support\PayList::statusMap($BankSalaries); @endphp
                            <div class="form-check form-check-inline">
                                 @if(\App\Support\PayList::canSave(Auth::user()))
                                     <button class="btn btn-success" data-action="save" onclick="document.getElementById('action_type').value='save';" type="submit"> <i class="icon-base bx bx-list-plus"> </i> {{ __('Save to pay list') }}</button>
                            <button class="btn btn-outline-primary ms-1" data-action="budget" onclick="document.getElementById('action_type').value='budget';" type="submit" title="Choose guards before funding, to know how much to fund. No funds needed; nothing is reserved or paid."> <i class="icon-base bx bx-calculator"> </i> <span>Save to budget</span></button>
                                 @endif
                                 @include('salaries._unapprove', ['actionField' => 'action_type'])
                                @if(Auth::user()->canDo('payroll.print'))
                                {{-- The guards the table lists now: the script adds its search and filters. --}}
                                <a href="{{ route('salaries.bankMonthData', [$bank->id, \Carbon\Carbon::parse($month)->format('Y-m-d'), 'export' => 'bank']) }}" id="bankFile" class="btn btn-dark m-4" title="The Excel file for the bank, of the guards that match the search and filters"> <i class="icon-base bx bx-spreadsheet"> </i> Salary file for this bank</a>
                                @endif
                            </div>

                            
                        <div class="card">
                            <h5 class="card-header"> Salaries Paid via Banks  </h5>
                            <div class="card-body"> 
                            <div class="table-responsive text-nowrap">
                                @php $shiftInfo = \App\Support\SalaryShifts::forSalaries($BankSalaries); @endphp
                                @include('salaries._shifts_bar')
                                <table class="display" id="myTable">
                                    <thead class="table-border-bottom-0">
                                        <tr>
                                            <th></th>
                                            <th>#</th>
                                            <th>PAY</th>
                                            <th>STAFF ID</th>
                                            <th>STATUS</th>
                                            <th>CATEGORY</th>
                                            <th> NAME </th>
                                            <th>SHIFT</th>
                                            <th>WORKED</th>
                                            <th>FIELD</th>
                                            <th> ROLE</th>
                                            <th>CLIENT</th>
                                            <th>CLIENT INVOICE</th>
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
                                        {{-- Rows come from the server a page at a time (SalaryMonthTable): searching and paging keep ticks. --}}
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
    <script src="{{ asset('libs/datatables/fixedheader/4.0.5/js/dataTables.fixedHeader.js') }}"></script>
    <script src="{{ asset('libs/datatables/fixedheader/4.0.5/js/fixedHeader.dataTables.js') }}"></script>
    <script src="{{ asset('libs/datatables/columncontrol/1.1.1/js/dataTables.columnControl.min.js') }}"></script>

    @include('partials.dt_compact')
    <script>
        // Server-side: the server searches, sorts and sends one page at a time (SalaryMonthTable).
        // Ticks are kept across pages and searches (salaries._kept_ticks).
        var salaryDataUrl = @json(route('salaries.bankMonthData', [$bank->id, \Carbon\Carbon::parse($month)->format('Y-m-d')]));
        // Every guard that matches the search and filters: 'csv' (this table) or 'bank' (the bank's salary file).
        function downloadList(kind) {
            var p = $.extend({}, salaryTable.ajax.params(), { export: kind, start: 0, length: -1 });
            window.location.href = salaryDataUrl + '?' + $.param(p);
        }
        $('#bankFile').on('click', function (e) { e.preventDefault(); downloadList('bank'); });
        var salaryTable = new DataTable('#myTable', {
            serverSide: true,
            processing: true,
            // Only the columns in use: DataTables' full request is too long a URL for the live server (partials/dt_compact).
            ajax: DtCompact.ajax({ url: salaryDataUrl, full: true }),
            searchDelay: 350,
            order: [[2, 'desc']],   // PAY column: pay first, then pay early, then by name
            pageLength: 50,
            lengthMenu: [[25, 50, 100, 250, 500, -1], [25, 50, 100, 250, 500, 'All']],
            columnDefs: [{ targets: [0, 1, 22], orderable: false, searchable: false }],
            columnControl: [['search']],
            language: { processing: 'Loading…' },
            scrollX: true,
            scrollCollapse: true,
            fixedHeader: { header: true, footer: true },
            layout: {
                topStart: ['pageLength', function () {
                    var b = document.createElement('button');
                    b.type = 'button'; b.className = 'btn btn-sm btn-outline-secondary ms-2';
                    b.innerHTML = '<i class="icon-base bx bx-download"></i> Excel (all matching)';
                    b.title = 'Every guard that matches the search and filters, as a CSV for Excel';
                    b.addEventListener('click', function () { downloadList('csv'); });
                    return b;
                }]
            }
        });
    </script>

        @include('salaries._kept_ticks', ['table' => '#myTable', 'form' => '#salaryMonthForm'])
        @include('partials.pay_priority_script', ['table' => '#myTable', 'col' => 2])
        @include('partials.invoice_status_script', ['table' => '#myTable', 'col' => 12])

    @endsection
</x-hr-dashboard>