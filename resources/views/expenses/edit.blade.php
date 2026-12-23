<x-sales-dashboard>

    @section('css')
    <link rel="stylesheet" href="{{ asset('libs/datatables/2.3.3/css/dataTables.dataTables.css') }}" />
    <link rel="stylesheet" href="{{ asset('libs/datatables/buttons/3.2.4/css/buttons.dataTables.css') }}">

    <link href="{{ asset('libs/datatables/columncontrol/1.1.1/css/columnControl.dataTables.min.css') }}" rel="stylesheet">
    @endsection


    @section('side_nav')
        @include('partials.bank_side_nav')
    @endsection

@section('content')
    <div class="content-wrapper">
        <div class="container-xxl flex-grow-1 container-p-y">
            <x-back-link :href="route('expense.show', $expense)" :label="'Expense #' . $expense->id" />

                <h4 class="mb-4">Edit expense #{{ $expense->id }}</h4>
                <div class="alert alert-info py-2 small">Saving sends it through approval again.</div>
                @include('expenses._errors')
            
                <form action="{{ route('expense.update', $expense) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    @include('expenses._form')
                </form>

        </div>
    </div>
    @endsection


</x-sales-dashboard>