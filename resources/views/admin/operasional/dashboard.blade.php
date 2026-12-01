@extends('admin.layouts.app-modern')

@section('title', 'Dashboard Kegiatan')

@section('content')
<div class="w-full space-y-6" x-data="{ search: '', group: '', status: '', units: @js($units->map(fn ($unit) => ['name' => mb_strtolower($unit->name), 'group' => (string) $unit->group_id, 'status' => $documents->get($unit->id)?->status ?? 'unavailable'])->values()) }">
    @include('admin.operasional.partials.surveyor-options')
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <a href="{{ route('admin.operasional.index', ['tab' => 'dokumen']) }}" class="inline-flex items-center gap-2 text-sm font-semibold text-blue-600 hover:text-blue-800"><i class="fa-solid fa-arrow-left"></i>Kembali ke Daftar Kegiatan</a>
        <div class="mt-4 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Dashboard Kegiatan</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $activity->name }}</p>
            </div>
            <span class="rounded-xl bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700">{{ number_format($units->count()) }} Unit</span>
        </div>
    </section>

    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3"><h2 class="text-lg font-bold text-slate-900">Daftar Unit</h2><a href="{{ route('admin.operasional.documents.bulk', $activity) }}" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"><i class="fa-solid fa-layer-group mr-2"></i>Input Beberapa Unit</a></div>
        <p class="mt-1 text-sm text-slate-500">Pilih group atau cari unit untuk melihat daftar unit pada kegiatan ini.</p>
        @if ($errors->any())<div role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <div class="mt-5 grid gap-4 rounded-xl border border-slate-200 p-4 md:grid-cols-3">
            <label class="block text-sm font-semibold text-slate-700" for="unitSearch">Cari Unit
                <input id="unitSearch" type="search" x-model.debounce.200ms="search" placeholder="Cari Unit" class="mt-2 w-full rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-normal focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
            </label>
            <label class="block text-sm font-semibold text-slate-700" for="groupFilter">Group
                <select id="groupFilter" x-model="group" class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-normal focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                    <option value="">Semua Group</option>
                    @foreach ($groups as $group)<option value="{{ $group->id }}">{{ $group->name }}</option>@endforeach
                </select>
            </label>
            <label class="block text-sm font-semibold text-slate-700" for="documentStatus">Kelengkapan Dokumen
                <select id="documentStatus" x-model="status" class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-normal focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                    <option value="">Semua Status</option>
                    <option value="unavailable">Belum tersedia</option>
                    <option value="draft">Draft</option>
                    <option value="complete">Lengkap</option>
                </select>
            </label>
        </div>
        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500"><tr><th class="px-4 py-3">No</th><th class="px-4 py-3">Unit</th><th class="px-4 py-3">Group</th><th class="px-4 py-3">Kelengkapan Dokumen</th><th class="px-4 py-3 text-center">Aksi</th></tr></thead>
                    @foreach ($units as $unit)
                        @php $document = $documents->get($unit->id); $unitStatus = $document?->status ?? 'unavailable'; @endphp
                        <tbody x-data="{ inputOpen: @js((string) old('records.0.unit_id') === (string) $unit->id && $errors->any()), detailOpen: false }" x-show="(!group || group === @js((string) $unit->group_id)) && (!status || status === @js($unitStatus) || (status === 'draft' && @js($unitStatus) === 'draft_revision')) && @js(mb_strtolower($unit->name)).includes(search.trim().toLocaleLowerCase())" class="divide-y divide-slate-100 bg-white">
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-4 text-slate-500">{{ $loop->iteration }}</td>
                            <td class="px-4 py-4 font-semibold text-slate-800">{{ $unit->name }}</td>
                            <td class="px-4 py-4 text-slate-600">{{ $unit->group?->name ?? '-' }}</td>
                            <td class="px-4 py-4"><span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $unitStatus === 'complete' ? 'bg-emerald-100 text-emerald-700' : (in_array($unitStatus, ['draft', 'draft_revision']) ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700') }}">{{ $unitStatus === 'complete' ? 'Lengkap' : ($unitStatus === 'draft_revision' ? 'Draft Revisi' : ($unitStatus === 'draft' ? 'Draft' : 'Belum tersedia')) }}</span></td>
                            <td class="px-4 py-4"><div class="flex justify-center gap-2">@if ($document)<button type="button" @click="detailOpen = !detailOpen" :aria-expanded="detailOpen" aria-controls="unit-detail-{{ $unit->id }}" class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100">Detail <i class="fa-solid" :class="detailOpen ? 'fa-chevron-up' : 'fa-chevron-down'"></i></button>@else<button type="button" disabled class="cursor-not-allowed rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-400">Detail</button>@endif @if ($unitStatus !== 'complete')<button type="button" @click="inputOpen = true" class="rounded-lg border px-3 py-2 text-xs font-semibold {{ in_array($unitStatus, ['draft', 'draft_revision']) ? 'border-amber-300 bg-amber-100 text-amber-800 hover:bg-amber-200' : 'border-red-200 bg-red-50 text-red-700 hover:bg-red-100' }}">{{ in_array($unitStatus, ['draft', 'draft_revision']) ? 'Lanjutkan Draft' : 'Input Data' }}</button>@endif</div></td>
                        </tr>
                        @if ($document)
                            @php
                                $surveyors = collect(preg_split('/\R/u', $document->surveyors ?? ''))->map(fn ($value) => trim($value))->filter(fn ($value) => $value !== '')->values();
                                $locations = collect(preg_split('/\R/u', $document->locations ?? ''))->map(fn ($value) => trim($value))->filter(fn ($value) => $value !== '')->values();
                            @endphp
                            <tr id="unit-detail-{{ $unit->id }}" x-cloak x-show="detailOpen"><td colspan="5" class="bg-slate-50 px-5 py-5">
                                <div class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600">
                                    <p class="font-semibold text-slate-900">No Surat E-Office: {{ $document->letter_number ?: '-' }}</p>
                                    @if ($unitStatus === 'complete')<div class="mt-3 flex justify-end"><button type="button" @click="inputOpen = true" class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-700 hover:bg-amber-100"><i class="fa-solid fa-pen mr-1"></i>Edit</button></div>@endif
                                    <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-3 gap-y-3 sm:grid-cols-[120px_1fr]">
                                        <dt>Surveyor</dt><dd>@if ($surveyors->isEmpty()) <span>-</span> @else <ol class="list-decimal space-y-1 pl-5">@foreach ($surveyors as $name)<li>{{ $name }}</li>@endforeach</ol> @endif</dd>
                                        <dt>Lokasi</dt><dd>@if ($locations->isEmpty()) <span>-</span> @else <ol class="list-decimal space-y-1 pl-5">@foreach ($locations as $location)<li>{{ $location }}</li>@endforeach</ol> @endif</dd>
                                        <dt>Tanggal</dt><dd>{{ $document->start_date?->format('d-m-Y') ?? '-' }} s.d. {{ $document->end_date?->format('d-m-Y') ?? '-' }}</dd>
                                        <dt>Penanda Tangan</dt><dd>{{ $document->signatory?->name ?? '-' }}@if ($document->signature_type) · {{ $document->signature_type === 'cap' ? 'Cap' : 'Non Cap' }} @endif</dd>
                                        <dt>Jabatan/Posisi</dt><dd>{{ $document->signatory_position ?: '-' }}</dd>
                                    </dl>
                                </div>
                                @if ($unitStatus === 'complete')
                                    @php $baReady = filled($activity->company_name) && filled($activity->description) && $document->signatory && collect(['letter_number', 'surveyors', 'locations', 'start_date', 'end_date', 'signatory_id', 'signature_type', 'signatory_position'])->every(fn ($field) => filled($document->{$field})); @endphp
                                    <div class="mt-4 rounded-xl border border-slate-200 bg-white p-5"><div class="flex flex-wrap items-center justify-between gap-3"><p class="text-sm font-semibold text-slate-900"><i class="fa-regular fa-file-lines mr-2 text-indigo-600"></i>BA PELAKSANAAN · {{ $unit->name }}</p><div class="flex gap-2">@if ($baReady)<a href="{{ route('admin.operasional.documents.preview', [$activity, $unit]) }}" target="_blank" rel="noopener" class="rounded-lg bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100">View</a><a href="{{ route('admin.operasional.documents.pdf', [$activity, $unit, 'download']) }}" class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700">Download</a>@else<button type="button" disabled class="cursor-not-allowed rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-400">View</button><button type="button" disabled class="cursor-not-allowed rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-400">Download</button>@endif</div></div>@unless ($baReady)<p class="mt-2 text-sm text-slate-500">Lengkapi Nama Perusahaan di Activity dan seluruh data dokumen untuk membuka BA.</p>@endunless</div>
                                @endif
                            </td></tr>
                        @endif
                        <tr x-cloak x-show="inputOpen"><td colspan="5" class="p-0"><div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4" @keydown.escape.window="inputOpen = false" @click.self="inputOpen = false"><div role="dialog" aria-modal="true" aria-labelledby="unit-modal-title-{{ $unit->id }}" class="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-xl bg-white p-6 shadow-xl"><div class="flex justify-between gap-4"><h3 id="unit-modal-title-{{ $unit->id }}" class="text-lg font-bold">{{ $unitStatus === 'complete' ? 'Edit' : 'Input' }} Dokumen · {{ $unit->name }}</h3><button type="button" @click="inputOpen = false" aria-label="Tutup" class="text-slate-500"><i class="fa-solid fa-xmark"></i></button></div><form method="POST" action="{{ route('admin.operasional.documents.store', $activity) }}" class="mt-4 space-y-4" x-data="documentCompleteness({{ $unit->id }})" x-init="$nextTick(() => check($el))" @input="check($el)" @change="check($el)" @surveyor-validity-changed="$nextTick(() => check($el))" @click="$nextTick(() => check($el))">@csrf<input type="hidden" name="records[0][unit_id]" value="{{ $unit->id }}">@if ($unitStatus === 'complete')<input type="hidden" name="records[0][revision]" value="1">@endif @include('admin.operasional.partials.document-fields', ['index' => 0, 'document' => $document])<p x-show="!ready && !scheduleConflict" class="text-xs text-slate-500">Lengkapi semua data untuk menyimpan sebagai lengkap. Anda tetap dapat menyimpan draft jika nama Surveyor valid.</p><div class="flex flex-wrap justify-end gap-2"><button type="button" @click="inputOpen = false" class="rounded-lg border px-4 py-2 text-sm">Batal</button><button x-cloak x-show="!scheduleConflict" name="records[0][status]" value="draft" :disabled="!surveyorsValid" class="rounded-lg bg-amber-500 px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-500">Simpan Draft</button><button x-cloak x-show="!scheduleConflict" name="records[0][status]" value="complete" :disabled="!ready" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-500">Simpan</button></div></form></div></div></td></tr>
                        </tbody>
                    @endforeach
                    <tbody><tr x-cloak x-show="!units.some(unit => (!group || unit.group === group) && (!status || unit.status === status || (status === 'draft' && unit.status === 'draft_revision')) && unit.name.includes(search.trim().toLocaleLowerCase()))"><td colspan="5" class="px-4 py-12 text-center text-slate-500">Tidak ada unit yang sesuai.</td></tr></tbody>
            </table>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
@if (session('operational_bulk_design_saved'))
try {
    sessionStorage.removeItem(@js('operational-bulk-design-v1-'.auth()->id().'-'.$activity->id));
} catch (error) {
    // Penyimpanan sementara dapat tidak tersedia pada pengaturan browser tertentu.
}
@endif
@if (session()->has('operational_bulk_saved'))
try {
    const prefix = @js('operational-bulk-v1-'.auth()->id().'-'.$activity->id.'-');
    @foreach (session('operational_bulk_saved', []) as $savedUnitId)
    sessionStorage.removeItem(prefix + @js((string) $savedUnitId));
    @endforeach
} catch (error) {
    // Penyimpanan sementara dapat tidak tersedia pada pengaturan browser tertentu.
}
@endif
const operationalSchedules = @js($schedules);
const operationalSurveyorIds = @js($surveyorNameIds);
const operationalActivityId = @js((int) $activity->id);
function documentCompleteness(unitId) {
    return {
        ready: false,
        surveyorsValid: true,
        scheduleConflict: '',
        check(form) {
            const value = field => (form.elements.namedItem('records[0][' + field + ']')?.value || '').trim();
            const hasItem = field => Array.from(form.querySelectorAll('[name="records[0][' + field + '][]"]')).some(input => input.value.trim() !== '');
            const start = value('start_date');
            const end = value('end_date');
            const surveyorInputs = Array.from(form.querySelectorAll('[name="records[0][surveyors][]"]'));
            this.surveyorsValid = surveyorInputs.every(input => input.validity.valid);
            const names = surveyorInputs.map(input => input.value.trim().toLocaleLowerCase()).filter(Boolean);
            const ids = names.map(name => operationalSurveyorIds[name]).filter(id => id != null).map(String);
            const conflict = start && end && end >= start && names.length ? operationalSchedules.find(schedule => {
                if (schedule.activityId === operationalActivityId && schedule.unitId === Number(unitId)) return false;
                if (start > schedule.end || end < schedule.start) return false;
                return names.some(name => schedule.names.includes(name)) || ids.some(id => schedule.ids.map(String).includes(id));
            }) : null;
            const formatDate = date => date.split('-').reverse().join('-');
            this.scheduleConflict = conflict ? `Jadwal surveyor bentrok dengan ${conflict.activity}, unit ${conflict.unit} (${formatDate(conflict.start)} s.d. ${formatDate(conflict.end)}). Pilih surveyor atau tanggal lain.` : '';
            this.ready = this.surveyorsValid && ['letter_number', 'signatory_id', 'signature_type', 'signatory_position'].every(field => value(field))
                && hasItem('surveyors') && hasItem('locations') && !!start && !!end && end >= start && !this.scheduleConflict;
        },
    };
}
</script>
@endpush
