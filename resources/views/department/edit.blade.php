<x-hr-dashboard>


    @section('side_nav')
    @include('partials.side_nav')
    @endsection



    @section('content')

    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('departments.index')" label="Departments & roles" />

        <div class="row">
            <div class="col-12">
                <h3 class="card-header text-info"> <i class="icon-base bx bx-bxs-receipt"></i> Departments / <strong>Edit</strong> </h3>
            </div>
        </div><br>

        <div class="card-header  ml-2  d-none d-lg-block">
            @include('flash-messages')
        </div>

        <div class="row">
            <div class="col-md-4">
                <!-- <div class="card mb-4"> -->
                    <div class="card-body">
                        <form action="/departments/{{$department->id}}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="mb-3">
                                <label class="form-label" for="name">Department Name</label>
                                <input type="text" class="form-control" id="name" name="name" value="{{$department->name}}" required/>
                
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