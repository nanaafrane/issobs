<x-hr-dashboard>


    @section('side_nav')
    @include('partials.side_nav')
    @endsection



    @section('content')

    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('field.index')" label="Field offices" />

        <div class="row">
            <div class="col-12">
                <h3 class="card-header text-info"> <i class="icon-base bx bx-bxs-receipt"></i> Field Office / <strong>Edit</strong></h3>
            </div>
        </div><br>

        <div class="card-header  ml-2  d-none d-lg-block">
            @include('flash-messages')
        </div>

        <div class="row">
            <div class="col-md-4">
                <!-- <div class="card mb-4"> -->
                    <div class="card-body">
                        <form action="{{url('field', $field?->id)}}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="mb-3">
                                <label class="form-label" for="name">Field Name</label>
                                <input type="text" class="form-control" id="name" name="name" value="{{$field?->name}}" required/>
                
                            </div>
                            <div class="mb-3 ">
                              <label for="bank_id" class="form-label"> <strong> {{ __('Bank') }} * </strong>  </label>
                                <select name="bank_id" class="form-select @error('bank_id') is-invalid @enderror" id="bank_id" >
                                    <option value="">No bank</option>
                                    @foreach($banks as $bank)
                                    <option value="{{$bank->id}}" @selected((string) old('bank_id', $field->bank_id) === (string) $bank->id)>{{$bank->name}}</option>
                                    @endforeach
                                </select>
                                @error('bank_id')
                                  <span class="invalid-feedback" role="alert">
                                      <strong>{{ $message }}</strong>
                                  </span>
                                @enderror
                            </div>
                            <div class="mb-3">
                                <label for="parent_field_id" class="form-label">Sub-office of</label>
                                @if($hasChildren)
                                    <input type="text" class="form-control" value="None: it has sub-offices of its own" disabled>
                                @else
                                    <select name="parent_field_id" id="parent_field_id" class="form-select @error('parent_field_id') is-invalid @enderror">
                                        <option value="">None: a main office</option>
                                        @foreach($parents as $p)
                                            <option value="{{ $p->id }}" @selected((string) old('parent_field_id', $field->parent_field_id) === (string) $p->id)>{{ $p->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('parent_field_id')<span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>@enderror
                                @endif
                            </div>
                            <button type="submit" class="btn btn-info d-grid w-100">Update</button>
                        </form>
                    </div>
                <!-- </div> -->
            </div>
        </div>

    </div>
    @endsection



</x-hr-dashboard>