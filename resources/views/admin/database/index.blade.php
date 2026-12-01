@extends('admin.layouts.app-modern')

@section('title', 'Database')

@section('content')
<div class="mx-auto max-w-[1600px] space-y-6" x-data="{ search: '', names: @js($tables->pluck('name')->all()) }">
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-4"><span class="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-blue-600"><i class="fa-solid fa-database text-xl"></i></span><div><h1 class="text-2xl font-bold text-slate-900">Database</h1><p class="mt-1 text-sm text-slate-500">Daftar tabel pada database aplikasi yang sedang digunakan.</p></div></div>
            <div class="flex items-center gap-3">@include('admin.apps-set.partials.lock')<div class="rounded-xl bg-blue-50 px-5 py-3"><p class="text-xs font-semibold uppercase tracking-wide text-blue-600">Jumlah Tabel</p><p class="mt-1 text-xl font-bold text-blue-900">{{ number_format($tables->count(), 0, ',', '.') }}</p></div></div>
        </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 px-6 py-5"><div><h2 class="text-lg font-bold text-slate-900">Daftar Tabel</h2></div><div class="flex flex-wrap items-center gap-3"><span class="rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700">{{ number_format($tables->count(), 0, ',', '.') }} tabel</span>
            <div x-data="{ open: false }" @keydown.escape.window="open = false; if ($refs.backupPassword) $refs.backupPassword.value = ''">
                <button type="button" @click="open = true; $nextTick(() => $refs.backupPassword.focus())" class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700"><i class="fa-solid fa-file-arrow-down"></i>Unduh SQL</button>
                <div x-cloak x-show="open" @click.self="open = false; $refs.backupPassword.value = ''" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4">
                    <div role="dialog" aria-modal="true" aria-labelledby="backupPasswordTitle" class="w-full max-w-lg overflow-hidden rounded-xl bg-white shadow-xl">
                        <form action="{{ route('admin.database.export') }}" method="POST" @submit="setTimeout(() => { $refs.backupPassword.value = ''; open = false; }, 0)">
                            @csrf
                            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4"><h3 id="backupPasswordTitle" class="text-lg font-bold text-slate-900">Konfirmasi Unduh SQL</h3><button type="button" @click="open = false; $refs.backupPassword.value = ''" aria-label="Tutup" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark"></i></button></div>
                            <div class="space-y-4 p-6"><div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800"><i class="fa-solid fa-triangle-exclamation mr-2"></i>Jawab Pertanyaan ini</div><div><label for="backupPassword" class="mb-2 block text-sm font-semibold text-slate-700">Jawab Dulu</label><input id="backupPassword" x-ref="backupPassword" name="backup_password" type="password" required maxlength="255" autocomplete="off" placeholder="Siapa dia, siapa aku?" class="w-full rounded-lg border border-slate-300 px-4 py-2.5 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"></div></div>
                            <div class="flex justify-end gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4"><button type="button" @click="open = false; $refs.backupPassword.value = ''" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">Batal</button><button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700"><i class="fa-solid fa-download"></i>Unduh SQL</button></div>
                        </form>
                    </div>
                </div>
            </div>
        </div></div>
        <div class="p-6">
            <div class="mb-5 rounded-lg border border-slate-200 p-4"><label for="database-table-search" class="mb-2 block text-sm font-semibold text-slate-700">Cari Tabel</label><div class="relative max-w-lg"><i class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3 top-3.5 text-slate-400"></i><input id="database-table-search" type="search" x-model="search" placeholder="Ketik nama tabel..." class="w-full rounded-lg border border-slate-300 py-2.5 pl-10 pr-4 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"></div></div>
            <div class="overflow-x-auto rounded-lg border border-slate-200"><table class="w-full min-w-[760px] table-fixed divide-y divide-slate-200 text-sm"><colgroup><col style="width:10%"><col style="width:70%"><col style="width:10%"><col style="width:10%"></colgroup><thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">No</th><th class="px-5 py-3">Nama Tabel</th><th class="px-5 py-3">Jumlah Isi</th><th class="px-5 py-3 text-center">Aksi</th></tr></thead><tbody class="divide-y divide-slate-100 bg-white">
                @forelse ($tables as $table)
                    <tr x-show="$el.dataset.tableName.includes(search.trim().toLocaleLowerCase())" data-table-name="{{ mb_strtolower($table['name']) }}" class="hover:bg-slate-50"><td class="px-5 py-4 text-slate-500">{{ $loop->iteration }}</td><td class="px-5 py-4"><span class="inline-flex items-center gap-2 font-semibold text-slate-800"><i class="fa-solid fa-table text-blue-500"></i>{{ $table['name'] }}</span></td><td class="px-5 py-4">@if ($table['count'] !== null)<span class="inline-flex whitespace-nowrap rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">{{ number_format($table['count'], 0, ',', '.') }} data</span>@else<span class="text-xs text-amber-700">Tidak dapat dihitung</span>@endif</td><td class="px-5 py-4 text-center"><a href="{{ route('admin.database.show', ['table' => $table['name']]) }}" class="inline-flex whitespace-nowrap items-center gap-2 rounded-lg bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100"><i class="fa-regular fa-eye"></i>Lihat Isi</a></td></tr>
                @empty
                    <tr><td colspan="4" class="px-5 py-12 text-center text-slate-500">Tidak ada tabel yang tersedia.</td></tr>
                @endforelse
                <tr x-cloak x-show="search.trim() !== '' && !names.some(name => name.toLocaleLowerCase().includes(search.trim().toLocaleLowerCase()))"><td colspan="4" class="px-5 py-12 text-center text-slate-500">Tidak ada tabel yang cocok dengan pencarian.</td></tr>
            </tbody></table></div>
        </div>
    </section>
</div>
@endsection
