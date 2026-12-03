<x-hr-dashboard>

    @section('css')
    <link rel="stylesheet" href="{{ asset('libs/datatables/2.3.3/css/dataTables.dataTables.css') }}" />
    <link rel="stylesheet" href="{{ asset('libs/datatables/buttons/3.2.4/css/buttons.dataTables.css') }}">
    @endsection

    @section('side_nav')
    @include('partials.side_nav')
    @endsection



    @section('content')

    <div class="container-xxl flex-grow-1 container-p-y">

        <div class="row">
            <div class="col-12">
                <h3 class="card-header text-info"> <i class="icon-base bx bx-bxs-receipt"></i> Departments & Roles </h3>
            </div>
        </div><br>

        <div class="row">
            <div class="col-xxl-6 mb-6 order-0">
                <div style="background: #cbfcffff;" class="card">
                    <div class="d-flex align-items-start row">
                        <div class="col-sm-7">
                            <div class="card-body">
                                <h1>{{$departmentsCount}}</h1>
                                <h6 class="card-title  mb-3">TOTAL NUMBER OF DEPARTMENTS </h6>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xxl-6 mb-6 order-0">
                <div style="background: #cbfcffff;" class="card">
                    <div class="d-flex align-items-start row">
                        <div class="col-sm-7">
                            <div class="card-body">
                                <h1>{{$rolesCount}}</h1>
                                <h6 class="card-title  mb-3">TOTAL NUMBER OF ROLES </h6>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div> <br> <br>

        <div class="card-header  ml-2  d-none d-lg-block">
            @include('flash-messages')
        </div>



        <div class="row">
            <div class="col-8">
                <table id="myTable" class="display">
                    <thead>
                        <tr>
                            <th> # ID.</th>
                            <th> Name</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>

                        @foreach($departments as $department)
                        <tr>
                            <td> {{$department?->id}} </td>
                            <td> {{$department?->name}}
                                @if($department?->key)
                                    <span class="badge bg-label-secondary ms-1" title="The system relies on this department (key: {{ $department->key }}). Renaming it is fine; it keeps working.">Standard</span>
                                @endif
                            </td>
                            <td>
                                <div class="dropdown">
                                    <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown">
                                        <i class="icon-base bx bx-dots-vertical-rounded"></i>
                                    </button>
                                    <div class="dropdown-menu">
                                        <a class="dropdown-item" href="departments/{{$department?->id}}/edit"><i class="icon-base bx bx-edit-alt me-1"></i> Edit</a>


                                    </div>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>

            </div>

            <div class="col-4">
                <br>
                <h3 class="card-header text-info"> <i class="icon-base bx bxs-buildings"></i> Add Department </h3>
                <br>

                <form method="POST" action="departments">
                    @csrf
                    <div class="row">
                        <div class="col mb-0">
                            <label for="name" class="form-label"> {{ __('Name') }}</label>
                            <input
                                type="text"
                                name="name"
                                id="name"
                                class="form-control @error('name') is-invalid @enderror"
                                value="{{ old('name')}}"
                                placeholder="Department Name"
                                required
                                autocomplete="name"
                                autofocus>

                            @error('name')
                            <span class="invalid-feedback" role="alert">
                                <strong>{{ $message }}</strong>
                            </span>
                            @enderror


                        </div>

                    </div>

                    <br>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-info d-grid w-100">{{ __('Add') }}</button>
                    </div>
                </form>
            </div>
        </div>
        <br><hr><br>

        <div class="row">
            <div class="col-8">
                <table id="myTable1" class="display">
                    <thead>
                        <tr>
                            <th> # ID.</th>
                            <th> Name</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>

                        @foreach($roles as $role)
                        <tr>
                            <td> {{$role?->id}} </td>
                            <td> {{$role?->name}}
                                @if($role?->key)
                                    <span class="badge bg-label-secondary ms-1" title="The system relies on this role (key: {{ $role->key }}). Renaming it is fine; it keeps working.">Standard</span>
                                @endif
                            </td>
                            <td>
                                <div class="dropdown">
                                    <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown">
                                        <i class="icon-base bx bx-dots-vertical-rounded"></i>
                                    </button>
                                    <div class="dropdown-menu">
                                        <a class="dropdown-item" href="role/{{$role?->id}}/edit"><i class="icon-base bx bx-edit-alt me-1"></i> Edit</a>
                                        @can('manage-access')
                                        <a class="dropdown-item" href="{{ route('access.role', $role) }}"><i class="icon-base bx bx-lock-open-alt me-1"></i> Permissions</a>
                                        @endcan

                                    </div>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>

            </div>

            <div class="col-4">
                <br>
                <h3 class="card-header text-info"> <i class="icon-base bx bxs-buildings"></i> Add Role </h3>
                <br>

                <form method="POST" action="role">
                    @csrf
                    <div class="row">
                        <div class="col mb-0">
                            <label for="name" class="form-label"> {{ __('Name') }}</label>
                            <input
                                type="text"
                                name="name"
                                id="name"
                                class="form-control @error('name') is-invalid @enderror"
                                value="{{ old('name')}}"
                                placeholder="Role Name"
                                required
                                autocomplete="name"
                                autofocus>

                            @error('name')
                            <span class="invalid-feedback" role="alert">
                                <strong>{{ $message }}</strong>
                            </span>
                            @enderror


                        </div>

                    </div>

                    <br>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-info d-grid w-100">{{ __('Add') }}</button>
                    </div>
                </form>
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

    <script>
        new DataTable('#myTable1', {
            responsive: true,
           
            //             layout: {
            //     topStart: {
            //         buttons: ['excelHtml5']
            //     }
            // }


        });
    </script>

    @endsection

</x-hr-dashboard>