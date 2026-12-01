@extends('admin.layouts.app-modern')
@section('title', 'Input Dokumen Beberapa Unit')
@section('content')
<div class="w-full space-y-6">
    @include('admin.operasional.partials.surveyor-options')
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"><a href="{{ route('admin.operasional.documents.bulk', $activity) }}" class="text-sm font-semibold text-blue-600"><i class="fa-solid fa-arrow-left mr-2"></i>Kembali ke Layout Baru</a><h1 class="mt-4 text-2xl font-bold">Input Dokumen Beberapa Unit · Layout Sebelumnya</h1><p class="mt-1 text-sm text-slate-500">{{ $activity->name }} · Pilih unit yang ingin diisi. Data lengkap tidak dapat diubah.</p><p class="mt-2 text-xs text-slate-500">Isian yang belum disimpan dipertahankan saat reload pada tab browser ini. Data baru tersimpan di server setelah menekan Simpan Data Terpilih.</p></section>
    @if ($errors->any())<div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @php
        $statusCounts = [
            'unavailable' => $units->filter(fn ($unit) => ! $documents->has($unit->id))->count(),
            'draft' => $units->filter(fn ($unit) => in_array($documents->get($unit->id)?->status, ['draft', 'draft_revision'], true))->count(),
        ];
    @endphp
    <form method="POST" action="{{ route('admin.operasional.documents.store', $activity) }}" class="space-y-4" x-data="{ statusFilter: '', statusCounts: @js($statusCounts), surveyorsValid: true, cacheUnavailable: false, check(form) { this.surveyorsValid = Array.from(form.querySelectorAll('input[list=operational-surveyor-options]')).filter(input => input.willValidate).every(input => input.validity.valid); } }" x-init="$nextTick(() => check($el))" @bulk-cache-error="cacheUnavailable = true" @surveyor-validity-changed="$nextTick(() => check($el))" @change="$nextTick(() => check($el))">@csrf
        <input type="hidden" name="bulk_submission" value="1">
        <p x-cloak x-show="cacheUnavailable" role="alert" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">Penyimpanan sementara browser tidak tersedia. Simpan data sebelum meninggalkan atau me-reload halaman.</p>
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <label for="bulkDocumentStatus" class="block text-sm font-semibold text-slate-700">Filter Kelengkapan Dokumen</label>
            <select id="bulkDocumentStatus" x-model="statusFilter" class="mt-2 w-full max-w-sm rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                <option value="">Semua Belum dan Draft</option>
                <option value="unavailable">Belum Tersedia ({{ $statusCounts['unavailable'] }})</option>
                <option value="draft">Draft dan Draft Revisi ({{ $statusCounts['draft'] }})</option>
            </select>
            <p class="mt-2 text-xs text-slate-500">Hanya unit yang terlihat dan dipilih akan disimpan. Isian pada unit yang tersembunyi tetap ada selama halaman ini terbuka, tetapi tidak ikut disimpan.</p>
        </section>
        @forelse ($units as $unit)
            @php $document = $documents->get($unit->id); $index = $loop->index; $bucket = $document ? 'draft' : 'unavailable'; @endphp
            <section x-cloak x-show="!statusFilter || statusFilter === @js($bucket)" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" x-data="bulkUnitDraft(@js('operational-bulk-v1-'.auth()->id().'-'.$activity->id.'-'.$unit->id), {{ $index }}, @js((bool) old('records.'.$index.'.unit_id')), @js(old('records.'.$index.'.status', 'draft')), @js($document?->updated_at?->toISOString() ?? 'new'))" @input="persist($el)" @change="persist($el)" @click="$nextTick(() => persist($el))">
                <div class="flex flex-wrap items-center justify-between gap-3"><label class="flex flex-wrap items-center gap-3 font-semibold text-slate-800"><input type="checkbox" x-model="selected" class="rounded border-slate-300 text-blue-600">{{ $unit->name }} <span class="text-xs font-normal text-slate-500">{{ $unit->group?->name }}</span></label><span class="rounded-full px-3 py-1 text-xs font-semibold {{ $document ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700' }}">{{ $document?->status === 'draft_revision' ? 'Draft Revisi' : ($document ? 'Draft' : 'Belum Tersedia') }}</span></div>
                <fieldset x-cloak x-show="selected" :disabled="!selected || (statusFilter && statusFilter !== @js($bucket))" class="mt-4 space-y-4 border-t border-slate-100 pt-4">
                    <input type="hidden" name="records[{{ $index }}][unit_id]" value="{{ $unit->id }}">
                    @include('admin.operasional.partials.document-fields', ['index' => $index, 'document' => $document])
                    <div><p class="text-sm font-semibold text-slate-700">Status</p><div class="mt-2 flex flex-wrap gap-2" role="radiogroup" aria-label="Status dokumen {{ $unit->name }}">
                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-full border px-4 py-2 text-sm font-semibold transition focus-within:ring-2 focus-within:ring-blue-400" :class="statusChoice === 'draft' ? 'border-amber-400 bg-amber-100 text-amber-800' : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50'"><input type="radio" name="records[{{ $index }}][status]" value="draft" x-model="statusChoice" class="sr-only">Draft</label>
                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-full border px-4 py-2 text-sm font-semibold transition focus-within:ring-2 focus-within:ring-blue-400" :class="statusChoice === 'complete' ? 'border-blue-500 bg-blue-100 text-blue-800' : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50'"><input type="radio" name="records[{{ $index }}][status]" value="complete" x-model="statusChoice" class="sr-only">Submit</label>
                    </div><p class="mt-2 text-xs text-slate-500">Submit memerlukan seluruh data untuk unit ini sudah lengkap.</p></div>
                </fieldset>
            </section>
        @empty
            <div class="rounded-xl border bg-white p-6 text-slate-500">Tidak ada unit berstatus belum tersedia atau draft pada activity ini.</div>
        @endforelse
        @if ($units->isNotEmpty())<div x-cloak x-show="statusFilter && statusCounts[statusFilter] === 0" class="rounded-xl border border-slate-200 bg-white p-6 text-center text-sm text-slate-500">Tidak ada unit yang sesuai dengan filter.</div>@endif
        <div class="flex justify-end"><button type="submit" :disabled="!surveyorsValid" class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-500">Simpan Data Terpilih</button></div>
    </form>
</div>
@endsection

@push('scripts')
<script>
function bulkUnitDraft(key, index, fromOld, oldStatus, serverVersion) {
    let saved = null;
    let cacheError = false;
    try { saved = JSON.parse(sessionStorage.getItem(key) || 'null'); } catch (error) { cacheError = true; }
    if (fromOld) saved = null;
    if (saved && saved.serverVersion !== serverVersion) saved = null;
    const values = saved && typeof saved === 'object' ? saved : null;
    return {
        selected: fromOld || !!values?.selected,
        statusChoice: fromOld ? oldStatus : (values?.status === 'complete' ? 'complete' : 'draft'),
        cachedSurveyors: Array.isArray(values?.surveyors) && values.surveyors.length ? values.surveyors : null,
        cachedLocations: Array.isArray(values?.locations) && values.locations.length ? values.locations : null,
        restoring: !!values,
        init() {
            this.$nextTick(() => {
                if (cacheError) this.$dispatch('bulk-cache-error');
                if (values) {
                    ['letter_number', 'start_date', 'end_date', 'signatory_id', 'signature_type', 'signatory_position'].forEach(field => {
                        const control = this.$el.querySelector('[name="records[' + index + '][' + field + ']"]');
                        if (control && Object.prototype.hasOwnProperty.call(values, field)) {
                            control.value = values[field] ?? '';
                            control.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    });
                }
                this.restoring = false;
            });
        },
        persist(section) {
            if (this.restoring) return;
            const getValue = field => section.querySelector('[name="records[' + index + '][' + field + ']"]')?.value ?? '';
            const getList = field => Array.from(section.querySelectorAll('[name="records[' + index + '][' + field + '][]"]'), input => input.value);
            const data = { serverVersion, selected: this.selected, status: this.statusChoice, surveyors: getList('surveyors'), locations: getList('locations') };
            ['letter_number', 'start_date', 'end_date', 'signatory_id', 'signature_type', 'signatory_position'].forEach(field => data[field] = getValue(field));
            try { sessionStorage.setItem(key, JSON.stringify(data)); } catch (error) { section.dispatchEvent(new CustomEvent('bulk-cache-error', { bubbles: true })); }
        },
    };
}
</script>
@endpush
