@if($history->isNotEmpty())
<div class="card mt-4">
    <h6 class="card-header">Recent changes</h6>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th style="width: 14%">When</th><th style="width: 16%">By</th><th>What changed</th></tr></thead>
            <tbody>
            @foreach($history as $h)
                <tr>
                    <td class="small text-nowrap">{{ $h->created_at?->format('d M Y H:i') }}</td>
                    <td class="small">{{ $h->editor_name }}@if($h->department_name)<div class="text-muted">in {{ $h->department_name }} only</div>@endif</td>
                    <td class="small">
                        @forelse($h->lines as [$sign, $text])
                            <div class="{{ ['+' => 'text-success', '−' => 'text-danger', '=' => 'text-muted'][$sign] }}">{{ $sign }} {{ $text }}</div>
                        @empty
                            <span class="text-muted">—</span>
                        @endforelse
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
