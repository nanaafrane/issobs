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
                <h3 class="card-header text-info"> <i class="icon-base bx bx-bxs-receipt"></i> Field Offices </h3>
            </div>
        </div><br>

        <div class="row">
            <div class="col-xxl-12 mb-6 order-0">
                <div style="background: #cbfcffff;" class="card">
                    <div class="d-flex align-items-start row">
                        <div class="col-sm-7">
                            <div class="card-body">
                                <h1>{{$LocationsCount}}</h1>
                                <h6 class="card-title  mb-3">TOTAL NUMBER OF LOCATIONS </h6>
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
                            <th> Bank</th>
                            <th>Account Number</th>
                            <th>Created By</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>

                        @foreach($Locations as $field)
                        <tr>
                            <td> {{$field?->id}} </td>
                            <td> @if($field->parent_field_id)<span class="text-muted">↳</span> @endif{{$field?->name}}
                                @if($field->parent)<div class="small text-muted">sub-office of {{ $field->parent->name }}</div>@endif</td>
                            <td> {{$field->bank?->name}}</td>
                            <td> {{$field->bank?->acc_number}}</td>
                            <td> {{$field->user?->name}}</td>
                            <td>
                                <div class="dropdown">
                                    <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown">
                                        <i class="icon-base bx bx-dots-vertical-rounded"></i>
                                    </button>
                                    <div class="dropdown-menu">
                                        <a class="dropdown-item" href="field/{{$field?->id}}/edit"><i class="icon-base bx bx-edit-alt me-1"></i> Edit</a>
                                        <form method="POST" action="{{ url('field', $field->id) }}" onsubmit="return confirm('Delete {{ addslashes($field->name) }}? Only possible when nothing belongs to it any more.')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="dropdown-item text-danger"><i class="icon-base bx bx-trash me-1"></i> Delete</button>
                                        </form>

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
                <h3 class="card-header text-info"> <i class="icon-base bx bx-bxs-receipt"></i> Add Field Office </h3>
                <br>

                <form method="POST" action="field">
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
                                placeholder="Field Office Name"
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
                    <div class="mt-3">
                        <label for="parent_field_id" class="form-label">Sub-office of <span class="text-muted">(optional)</span></label>
                        <select name="parent_field_id" id="parent_field_id" class="form-select @error('parent_field_id') is-invalid @enderror">
                            <option value="">None: a main office</option>
                            @foreach($parents as $p)
                                <option value="{{ $p->id }}" @selected((string) old('parent_field_id') === (string) $p->id)>{{ $p->name }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">A sub-office is run by its parent office's managers (as Shai Hills is by Tema).</div>
                        @error('parent_field_id')<span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>@enderror
                    </div>
                    <div class="mt-3">
                        <label for="bank_id" class="form-label">Bank <span class="text-muted">(optional)</span></label>
                        <select name="bank_id" id="bank_id" class="form-select @error('bank_id') is-invalid @enderror">
                            <option value="">No bank</option>
                            @foreach($banks as $b)
                                <option value="{{ $b->id }}" @selected((string) old('bank_id') === (string) $b->id)>{{ $b->name }}</option>
                            @endforeach
                        </select>
                        @error('bank_id')<span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>@enderror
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


    @endsection

</x-hr-dashboard>