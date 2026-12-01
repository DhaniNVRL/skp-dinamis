@extends('layouts.app-role-modern')

@section('title', 'Berkas Operasional')

@section('content')
<div class="mx-auto max-w-7xl space-y-6">
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-start gap-4"><span class="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-blue-600"><i class="fa-solid fa-folder-open text-lg"></i></span><div><h1 class="text-2xl font-bold text-slate-900">Berkas Operasional</h1><p class="mt-1 text-sm text-slate-500">Lihat berkas kegiatan yang sudah dilengkapi oleh admin.</p></div></div>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="font-bold text-slate-900">Daftar Berkas</h2><p class="mt-1 text-sm text-slate-500">BA berstatus lengkap dari seluruh activity yang menugaskan Anda.</p></div><span class="rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700">{{ number_format($documents->total()) }} berkas</span></div>
        <form method="GET" action="{{ route('surveyor.operasional.index') }}" class="mt-5 flex flex-wrap gap-2"><label for="operationalSearch" class="sr-only">Cari activity, unit, group, atau nomor surat</label><input id="operationalSearch" name="search" value="{{ $filters['search'] ?? '' }}" type="search" placeholder="Cari activity, unit, group, atau nomor surat..." class="min-w-0 flex-1 rounded-lg border border-slate-300 px-4 py-2.5 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"><button class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700"><i class="fa-solid fa-magnifying-glass mr-2"></i>Cari</button><a href="{{ route('surveyor.operasional.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Reset</a></form>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 text-sm"><thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Activity</th><th class="px-5 py-3">Unit / Group</th><th class="px-5 py-3">Berkas</th><th class="px-5 py-3">No. Surat E-Office</th><th class="px-5 py-3">Tanggal Kegiatan</th><th class="px-5 py-3 text-center">Aksi</th></tr></thead><tbody class="divide-y divide-slate-100">
        @forelse ($documents as $document)
            @php
                $baReady = $document->activity && filled($document->activity->company_name) && filled($document->activity->description) && $document->signatory && in_array($document->signature_type, ['cap', 'non-cap'], true) && collect(['letter_number', 'surveyors', 'locations', 'start_date', 'end_date', 'signatory_id', 'signature_type', 'signatory_position'])->every(fn ($field) => filled($document->{$field}));
            @endphp
            <tr><td class="px-5 py-4 text-slate-700">{{ $document->activity?->name ?? '-' }}</td><td class="px-5 py-4"><p class="font-semibold text-slate-900">{{ $document->unit->name }}</p><p class="mt-1 text-xs text-slate-500">{{ $document->unit->group?->name ?? '-' }}</p></td><td class="px-5 py-4"><span class="inline-flex items-center gap-2 rounded-lg bg-indigo-50 px-3 py-2 text-xs font-semibold text-indigo-700"><i class="fa-regular fa-file-pdf"></i>BA Pelaksanaan</span></td><td class="px-5 py-4 text-slate-600">{{ $document->letter_number ?: '-' }}</td><td class="whitespace-nowrap px-5 py-4 text-slate-600">{{ $document->start_date?->format('d-m-Y') ?? '-' }} s.d. {{ $document->end_date?->format('d-m-Y') ?? '-' }}</td><td class="px-5 py-4"><div class="flex justify-center gap-2">@if ($baReady)<a href="{{ route('surveyor.operasional.pdf', [$document->unit_id, 'view']) }}" target="_blank" rel="noopener" class="rounded-lg bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100"><i class="fa-regular fa-eye mr-1"></i>View</a><a href="{{ route('surveyor.operasional.pdf', [$document->unit_id, 'download']) }}" class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700"><i class="fa-solid fa-download mr-1"></i>Download</a>@else<span class="text-xs text-amber-700">BA belum siap; hubungi admin.</span>@endif</div></td></tr>
        @empty
            <tr><td colspan="6" class="px-5 py-14 text-center text-slate-500"><i class="fa-regular fa-folder-open mb-3 block text-2xl text-slate-300"></i>Belum ada berkas BA lengkap yang ditugaskan kepada Anda.</td></tr>
        @endforelse
        </tbody></table></div>
        @if ($documents->hasPages())<div class="border-t border-slate-200 px-5 py-4">{{ $documents->links() }}</div>@endif
    </section>
</div>
@endsection
