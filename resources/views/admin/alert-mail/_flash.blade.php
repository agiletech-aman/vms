@foreach (['success' => ['success', 'ri-checkbox-circle-line'], 'error' => ['danger', 'ri-close-circle-line']] as $key => [$cls, $icon])
    @if (session($key))
        <div class="alert alert-{{ $cls }} alert-dismissible fade show d-flex align-items-center gap-2 py-2">
            <i class="{{ $icon }} fs-5"></i><div>{{ session($key) }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
@endforeach
