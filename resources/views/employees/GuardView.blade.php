<x-hr-dashboard>

    @section('css')
    <link rel="stylesheet" href="{{ asset('libs/datatables/2.3.3/css/dataTables.dataTables.css') }}" />
    <link rel="stylesheet" href="{{ asset('libs/datatables/buttons/3.2.4/css/buttons.dataTables.css') }}">

    <link href="{{ asset('libs/datatables/columncontrol/1.1.1/css/columnControl.dataTables.min.css') }}" rel="stylesheet">

    @endsection


  @section('side_nav')
    @include('partials.receipt_side_nav')
  @endsection


  @section('content')

  <!-- Content -->
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('client.index')" label="Clients" />

        <div class="row">
            <div class="col-12">
                <h3 class="card-header"> <i class="icon-base bx bxs-user-account"></i>  Security Guards </h3>
            </div>
        </div><br>


        @php
            $clientLabel = trim(($client?->name ?? '') . ' ' . ($client?->business_name ?? ''));
            $guardClientLabel = trim(($guards->first()?->client?->name ?? '') . ' ' . ($guards->first()?->client?->business_name ?? ''));
            $summaryClient = $clientLabel ?: $guardClientLabel ?: 'Client not assigned';
        @endphp

        <div class="row">
            <div class="col-xxl-12 mb-6 order-0">
                <div class="card bg-dark">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <p class="mb-1 text-white-50">Field Office</p>
                                <p class="mb-0 text-white"><strong>{{ strtoupper($guards[0]->field?->name ?? 'Field not assigned') }}</strong></p>
                            </div>
                            <div class="col-md-6 text-md-end">
                                <p class="mb-1 text-white-50">Client</p>
                                <p class="mb-0 text-white"><strong>{{ $summaryClient }}</strong></p>
                            </div>
                        </div>
                        <div class="text-center mt-4">
                            <h1 class="text-white mb-1">{{ count($guards) }}</h1>
                            <h6 class="card-title text-white mb-0">TOTAL NUMBER OF GUARDS</h6>
                        </div>
                    </div>
                </div>
            </div>
        </div> <br><br>

        <div class="card-header  ml-2  d-none d-lg-block">
            @include('flash-messages')
        </div>


          <div class="row">

            <form action="/employeesGuardReAassign"  method="POST">
              @csrf

              <input class="form-check-input form-check-inline" type="checkbox" value="" id="options" />

              <div class="form-check form-check-inline">
                  <select name="employees" class="form-select">
                      <option value=""> Select All </option>
                  </select>
              </div>

              <div class="form-check form-check-inline">
                <label class="form-label small mb-0" for="moved_from" title="The first day at the new client. Days before it stay on the old client's sheet.">Posted there from</label>
                <input type="date" name="moved_from" id="moved_from" class="form-control form-control-sm" value="{{ old('moved_from', now()->toDateString()) }}"
                       min="{{ now()->subMonthNoOverflow()->startOfMonth()->toDateString() }}" max="{{ now()->toDateString() }}" required>
              </div>

              <div class="form-check form-check-inline">
                <button class="btn btn-dark" type="submit" onclick="return confirm('Kindly Confirm?')"> <i class="icon-base bx bx-arrow-from-left"> </i> {{ __('Re-Assign') }}</button>
              </div>

              <div class="col">
                  <table id="myTable" class="display">
                      <thead>
                          <tr>
                              <th> </th>
                              <th>#</th>
                              <th> Employee ID </th>
                              <th>Name</th>
                              <th>Gender</th>
                              <th>Number</th>
                              <th>Role</th>
                              <th>Field Office</th>
                              <th>Client </th>
                              <th> Location </th>
                              <th>Status</th>
                              <th>Action</th>
                          </tr>
                      </thead>
                      <tbody>

                            @foreach ($guards->sortBy(fn ($employee) => $employee->status === 'Active' ? 0 : 1)->values() as $key => $employee )
                          <tr>
                              <td> <input class="checkBoxes form-check-input" type="checkbox" name="employees[{{ $key + 1 }}]" value="{{ $employee->id }}" /></td>
                              <td> {{ $key + 1 }} </td>
                              <td> {{ employee_no($employee->id) }}  </td>
                              <td>{{$employee->name}}  </td>
                              <td>{{ $employee->gender }}  </td>
                              <td>{{ $employee->phone_number }}  </td>
                              <td> {{ $employee->role?->name }}  </td>
                              <td> {{ $employee->field?->name }}   </td>

                                  <td>
                                      <a type="button" class="btn btn-sm btn-outline-secondary client-reassign-toggle" data-target="#client-panel-{{ $employee->id }}">
                                          Reassign
                                        </a>

                                      <div id="client-panel-{{ $employee->id }}" class="mt-2 d-none">
                                          <label class="small text-muted d-block mb-1">Reassign to</label>
                                          <select name="client_id[{{ $key + 1 }}]" class="form-select form-select-sm @error('client_id') is-invalid @enderror" id="client_id_{{ $employee->id }}">
                                              @foreach($clients as $client)
                                              <option  @if($client->id == $employee->client?->id) selected @endif  value="{{$client->id}}">{{$client->name}} {{$client->business_name}}</option>
                                              @endforeach
                                          </select>
                                      </div>
                                  </td>
                                  <td> <textarea type="text" name="location[{{ $key + 1 }}]" class="form-control"> {{ $employee->location }} </textarea> </td>
                              @if($employee->status == 'Active')
                              <td><span class="badge bg-label-success">{{$employee->status}}</span></td>
                              @else
                              <td><span class="badge bg-label-danger">{{$employee->status}}</span></td>
                              @endif
                              <td>
                                <div class="dropdown">
                                    <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown">
                                        <i class="icon-base bx bx-dots-vertical-rounded"></i>
                                    </button>
                                    <div class="dropdown-menu">
                                        <a class="dropdown-item" href="{{url('employees', $employee->id)}}"><i class="icon-base bx bxs-bullseye"></i> view</a>
                                        @if($employee->ho_status !== 'approved' || (Auth::user()->canDo('employees.edit') && Auth::user()->accessScope('employees.edit') === \App\Support\Access\Access::ALL))
                                        <a class="dropdown-item" href="{{url('employees', $employee->id)}}/edit"><i class="icon-base bx bx-edit-alt me-1"></i> Edit</a>
                                        @endif
                                        <hr>
                                        <a class="dropdown-item" href="{{url('employeesSalary', $employee->id)}}"><i class="icon-base bx bx-money-withdraw"></i> Salaries</a>
                                        <!-- <hr>
                                        @if ($employee->status == 'Active')
                                            <a class="dropdown-item" href="{{url('terminateEmployee', $employee->id )}}"><i class="icon-base bx bx-user-x me-1" onclick="return confirm('Kindly Confirm?')"></i> Terminate</a>
                                        @else
                                        <a class="dropdown-item" href="{{url('employeeReinstate', $employee->id )}}" onclick="return confirm('Kindly Confirm?')"><i class="icon-base bx bx-edit-alt me-1"></i>Re-Instate </a>
                                        @endif -->

                                    </div>
                                </div>
                              </td>
                          </tr>
                            @endforeach
                      </tbody>
                  </table>
              </form>

              </div>
          </div>
    </div>
  <!-- / Content -->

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
        document.addEventListener('DOMContentLoaded', function () {
            if (!$.fn.DataTable.isDataTable('#myTable')) {
                new DataTable('#myTable', {
                    responsive: true,
                    order: [[10, 'asc']],
                    columnControl: [['search']],
                    layout: {
                        topStart: {
                            buttons: [
                                {
                                    extend: 'pageLength',
                                    text: 'Show',
                                    className: 'btn btn-secondary',
                                    options: [10, 25, 50, 100, 250, 500, 1000, 2000]
                                },
                                {
                                    extend: 'excelHtml5',
                                    title: 'Employees',
                                    className: 'btn btn-secondary',
                                    exportOptions: {
                                        columns: ':visible'
                                    }
                                }
                            ]
                        }
                    }
                });
            }

            $('.client-reassign-toggle').on('click', function () {
                const target = $($(this).data('target'));
                target.toggleClass('d-none');
                $(this).text(target.hasClass('d-none') ? 'Reassign' : 'Hide');
            });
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
    @endsection
</x-hr-dashboard>