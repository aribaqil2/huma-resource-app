{{-- Satu simpul pohon organisasi: hanya nama/jabatan/departemen/cabang. --}}
<ul class="list-unstyled ms-3 border-start ps-3 mb-2">
    <li>
        <strong>{{ $node['employee']->fullname }}</strong>
        <span class="text-muted">
            — {{ $node['employee']->position ?: 'Karyawan' }}
            @if ($node['employee']->department)
                · {{ $node['employee']->department->name }}
            @endif
            @if ($node['employee']->branch)
                · Cabang {{ $node['employee']->branch }}
            @endif
        </span>
        @foreach ($node['children'] as $child)
            @include('organization._node', ['node' => $child])
        @endforeach
    </li>
</ul>
