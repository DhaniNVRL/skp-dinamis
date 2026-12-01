@extends('admin.layouts.app-modern')

@section('title', 'Isi Tabel '.$table)

@section('content')
<div class="mx-auto max-w-[1600px] space-y-6">
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <a href="{{ route('admin.database.index') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-blue-600 hover:text-blue-800"><i class="fa-solid fa-arrow-left"></i>Kembali ke Daftar Tabel</a>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-4"><div><div class="flex items-center gap-3"><span class="flex h-11 w-11 items-center justify-center rounded-lg bg-blue-50 text-blue-600"><i class="fa-solid fa-table"></i></span><div><h1 class="text-2xl font-bold text-slate-900">{{ $table }}</h1><p class="mt-1 text-sm text-slate-500">Isi dan struktur tabel pada database aktif · hanya untuk dilihat.</p></div></div></div><div class="flex items-center gap-3">@include('admin.apps-set.partials.lock')<div class="rounded-xl bg-blue-50 px-5 py-3"><p class="text-xs font-semibold uppercase text-blue-600">Jumlah Isi</p><p class="mt-1 text-xl font-bold text-blue-900">{{ number_format($total, 0, ',', '.') }}</p></div></div></div>
    </section>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <nav aria-label="Tampilan tabel" class="flex gap-1 border-b border-slate-200 bg-slate-50 px-6">
            <a href="{{ route('admin.database.show', ['table' => $table]) }}" @if ($tab === 'browse') aria-current="page" @endif class="inline-flex items-center gap-2 border-b-2 px-4 py-4 text-sm font-semibold {{ $tab === 'browse' ? 'border-blue-600 bg-white text-blue-600' : 'border-transparent text-slate-600 hover:text-blue-600' }}"><i class="fa-solid fa-table-list"></i> Browse</a>
            <a href="{{ route('admin.database.show', ['table' => $table, 'tab' => 'structure']) }}" @if ($tab === 'structure') aria-current="page" @endif class="inline-flex items-center gap-2 border-b-2 px-4 py-4 text-sm font-semibold {{ $tab === 'structure' ? 'border-blue-600 bg-white text-blue-600' : 'border-transparent text-slate-600 hover:text-blue-600' }}"><i class="fa-solid fa-layer-group"></i> Structure</a>
        </nav>
        @if ($tab === 'browse')
        <div class="border-b border-slate-200 px-6 py-5"><h2 class="text-lg font-bold text-slate-900">Data Tabel</h2><p class="mt-1 text-sm text-slate-500">Menampilkan maksimal 25 baris per halaman.</p></div>
        <div class="mx-6 mt-5 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-700"><i class="fa-solid fa-circle-info mr-2"></i>Halaman ini hanya dapat dibaca. Kolom kredensial, data sesi sensitif, dan data biner disamarkan demi keamanan.</div>
        <div class="p-6"><div class="overflow-x-auto rounded-lg border border-slate-200"><table class="min-w-full divide-y divide-slate-200 text-sm"><thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500"><tr>@foreach ($columns as $column)<th class="whitespace-nowrap px-5 py-3">{{ $column['name'] }}</th>@endforeach</tr></thead><tbody class="divide-y divide-slate-100 bg-white">
            @forelse ($rows as $row)
                <tr class="align-top hover:bg-slate-50">
                    @foreach ($columns as $column)
                        <td class="min-w-[140px] max-w-md px-5 py-4 text-slate-700">
                            @if ($column['masked'])
                                <span class="rounded bg-slate-100 px-2 py-1 text-xs text-slate-500" title="Data sensitif atau biner tidak ditampilkan">Disamarkan</span>
                            @else
                                @php $value = $row->{$column['name']}; $text = $value === null ? null : (string) $value; @endphp
                                @if ($text === null)<span class="text-xs italic text-slate-400">NULL</span>
                                @elseif (mb_strlen($text) > 160)<details><summary class="cursor-pointer break-all text-blue-700">{{ \Illuminate\Support\Str::limit($text, 160) }}</summary><pre class="mt-2 max-h-80 max-w-md overflow-auto whitespace-pre-wrap break-all rounded bg-slate-50 p-3 text-xs">{{ $text }}</pre></details>
                                @else<span class="whitespace-pre-wrap break-words">{{ $text }}</span>@endif
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ max(1, count($columns)) }}" class="px-5 py-12 text-center text-slate-500">Tabel ini belum memiliki data.</td></tr>
            @endforelse
        </tbody></table></div>
        @if ($rows->hasPages())<div class="mt-5">{{ $rows->links() }}</div>@endif
        </div>
        @else
        <div class="border-b border-slate-200 px-6 py-5"><h2 class="text-lg font-bold text-slate-900">Struktur Tabel</h2><p class="mt-1 text-sm text-slate-500">Daftar kolom dan indeks pada tabel {{ $table }}.</p></div>
        <div class="mx-6 mt-5 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-700"><i class="fa-solid fa-circle-info mr-2"></i>Struktur dan indeks hanya dapat dilihat. Perubahan struktur belum tersedia.</div>
        <div class="space-y-6 p-6">
            <div class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">#</th><th class="px-5 py-3">Name</th><th class="px-5 py-3">Type</th><th class="px-5 py-3">Null</th><th class="px-5 py-3">Attributes</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @forelse ($columns as $column)
                        <tr class="hover:bg-slate-50"><td class="px-5 py-3 text-slate-500">{{ $loop->iteration }}</td><td class="px-5 py-3 font-medium text-slate-900">{{ $column['name'] }}</td><td class="px-5 py-3 text-slate-700">{{ $column['type'] ?: '—' }}</td><td class="px-5 py-3 text-slate-700">{{ $column['nullable'] ? 'Yes' : 'No' }}</td><td class="px-5 py-3 text-slate-700">{{ implode(', ', $column['attributes']) ?: '—' }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">Tidak ada informasi kolom.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div>
                <h3 class="mb-3 text-base font-bold text-slate-900">Indexes</h3>
                <div class="overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Action</th><th class="px-5 py-3">Keyname</th><th class="px-5 py-3">Type</th><th class="px-5 py-3">Unique</th><th class="px-5 py-3">Column</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                        @forelse ($indexes as $index)
                            <tr class="hover:bg-slate-50"><td class="whitespace-nowrap px-5 py-3 text-xs text-slate-400"><span title="Belum tersedia">Edit</span> · <span title="Belum tersedia">Rename</span> · <span title="Belum tersedia">Drop</span></td><td class="px-5 py-3 font-medium text-slate-900">{{ ($index['primary'] ?? false) ? 'PRIMARY' : $index['name'] }}</td><td class="px-5 py-3 text-slate-700">{{ strtoupper($index['type'] ?? '') ?: '—' }}</td><td class="px-5 py-3 text-slate-700">{{ ($index['unique'] ?? false) ? 'Yes' : 'No' }}</td><td class="px-5 py-3 text-slate-700">{{ implode(', ', $index['columns'] ?? []) ?: '—' }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">Tabel ini tidak memiliki indeks.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-xs text-slate-500">Aksi indeks ditampilkan sebagai informasi dan belum dapat digunakan.</p>
            </div>
        </div>
        @endif
    </section>
</div>
@endsection
