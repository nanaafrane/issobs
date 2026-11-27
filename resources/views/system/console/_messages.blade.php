@foreach(['success' => 'success', 'info' => 'info', 'error' => 'danger'] as $key => $style)
  @if(session($key))
    <div class="alert alert-{{ $style }} alert-dismissible" role="alert">{{ session($key) }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>
  @endif
@endforeach
@if($errors->any())
  <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif
