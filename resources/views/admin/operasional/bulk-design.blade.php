@extends('admin.layouts.app-modern')

@section('title', 'Input Dokumen Beberapa Unit')

@section('content')
@php $unitOptions = $units->map(fn ($unit) => ['id' => (string) $unit->id, 'name' => $unit->name, 'group' => $unit->group?->name ?? '-', 'hasDraft' => $documents->has($unit->id)])->values(); @endphp
<div class="w-full space-y-6" x-data="bulkDesignDraft(@js('operational-bulk-design-v1-'.auth()->id().'-'.$activity->id), @js($unitOptions))">
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <a href="{{ route('admin.operasional.dashboard', $activity) }}" class="inline-flex items-center gap-2 text-sm font-semibold text-blue-600 hover:text-blue-800"><i class="fa-solid fa-arrow-left"></i>Kembali ke Dashboard Kegiatan</a>
        <div class="mt-4 flex flex-wrap items-start justify-between gap-4">
            <div><h1 class="text-2xl font-bold text-slate-900">Input Dokumen Beberapa Unit</h1><p class="mt-1 text-sm text-slate-500">{{ $activity->name }} · Tambahkan satu baris untuk setiap unit.</p></div>
            <a href="{{ route('admin.operasional.documents.bulk', ['activity' => $activity->id, 'layout' => 'lama']) }}" class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"><i class="fa-solid fa-clock-rotate-left"></i>Input Layout Sebelumnya</a>
        </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-6 py-5"><h2 class="text-lg font-bold text-slate-900">Form Kebutuhan Dokumen</h2><p class="mt-1 text-sm text-slate-500">Isi data unit dan penanda tangan untuk setiap kegiatan.</p></div>
        <div x-cloak x-show="cacheUnavailable" role="alert" class="mx-6 mt-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Penyimpanan sementara browser tidak tersedia. Isian mungkin hilang jika halaman dimuat ulang.</div>
        @if ($errors->any())<div role="alert" class="mx-6 mt-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @if (session('error'))<div role="alert" class="mx-6 mt-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ session('error') }}</div>@endif

        @include('admin.operasional.partials.surveyor-options')
        <form method="POST" action="{{ route('admin.operasional.documents.store', $activity) }}" novalidate @submit="showErrors = true; if (!canSave() || (hasExistingDraft() && !confirm('Unit yang dipilih memiliki draft. Data draft tersebut akan diperbarui dengan isian pada form ini. Lanjutkan?'))) { $event.preventDefault(); } else { submitting = true; }" @input="persist()" @change="persist()" class="px-6 py-5">
            @csrf
            <input type="hidden" name="bulk_design_submission" value="1">
            <template x-for="(row, index) in rows" :key="row.key">
                <section role="group" :aria-label="'Data unit ' + (index + 1)" class="border-b border-slate-200 py-5 first:pt-0 last:border-b-0">
                    <input type="hidden" :name="`records[${index}][unit_id]`" :value="row.unitId">
                    <input type="hidden" :name="`records[${index}][letter_number]`" :value="row.letter">
                    <template x-for="(value, itemIndex) in row.surveyors" :key="itemIndex"><input type="hidden" :name="`records[${index}][surveyors][]`" :value="value"></template>
                    <template x-for="(value, itemIndex) in row.locations" :key="itemIndex"><input type="hidden" :name="`records[${index}][locations][]`" :value="value"></template>
                    <input type="hidden" :name="`records[${index}][start_date]`" :value="row.start">
                    <input type="hidden" :name="`records[${index}][end_date]`" :value="row.end">
                    <input type="hidden" :name="`records[${index}][signatory_id]`" :value="row.signatory">
                    <input type="hidden" :name="`records[${index}][signature_type]`" :value="row.signature">
                    <input type="hidden" :name="`records[${index}][signatory_position]`" :value="row.position">
                    <input type="hidden" :name="`records[${index}][status]`" :value="allComplete() ? 'complete' : 'draft'">
                    <div class="mb-5 flex items-center justify-between gap-4">
                        <div class="flex items-center gap-3"><span class="flex h-9 w-9 items-center justify-center rounded-lg bg-blue-50 text-sm font-bold text-blue-700" x-text="index + 1"></span><div><h3 class="font-bold text-slate-800" x-text="'Data Unit ' + (index + 1)"></h3><p class="text-xs text-slate-500">Pilih unit lalu lengkapi data kegiatan.</p></div></div>
                        <button type="button" x-show="rows.length > 1" @click="removeRow(index)" class="inline-flex items-center gap-2 rounded-lg border border-red-200 px-3 py-2 text-sm font-semibold text-red-600 hover:bg-red-50" :aria-label="'Hapus data unit ' + (index + 1)"><i class="fa-solid fa-trash"></i><span class="hidden sm:inline">Hapus</span></button>
                    </div>

                    <div class="grid gap-5 md:grid-cols-2">
                        <div class="relative" @click.outside="row.unitOpen = false">
                            <label class="block text-sm font-semibold text-slate-700" :for="'bulk-unit-' + row.key">Unit</label>
                            <input :id="'bulk-unit-' + row.key" :aria-describedby="'bulk-unit-detail-' + row.key" :aria-expanded="row.unitOpen" x-model="row.unit" @focus="row.unitOpen = true" @input="row.unitId = ''; row.unitOpen = true" @keydown.escape="row.unitOpen = false" type="search" autocomplete="off" placeholder="Ketik atau pilih unit" class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-normal text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                            <div x-cloak x-show="row.unitOpen" class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg">
                                <template x-for="unit in matchingUnits(row.unit)" :key="unit.id"><button type="button" :disabled="unitUsed(unit.id, row)" @click="selectUnit(row, unit)" class="block w-full border-b border-slate-100 px-4 py-2 text-left text-sm hover:bg-blue-50 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400"><span class="block font-semibold" x-text="unit.name"></span><span class="block text-xs" x-text="unit.group + (unitUsed(unit.id, row) ? ' · Sudah dipilih di baris lain' : '')"></span></button></template>
                                <p x-show="matchingUnits(row.unit).length === 0" class="px-4 py-3 text-sm text-slate-500">Unit tidak ditemukan.</p>
                            </div>
                            <span :id="'bulk-unit-detail-' + row.key" class="mt-2 block text-xs font-normal" :class="row.unit && !row.unitId ? 'text-red-600' : 'text-slate-500'" aria-live="polite" x-text="unitDetail(row)"></span>
                            <span x-cloak x-show="units.some(unit => unit.id === row.unitId && unit.hasDraft)" class="mt-1 block text-xs text-amber-700">Unit ini sudah memiliki draft. Menyimpan akan memperbarui draft dengan isian form ini.</span>
                        </div>
                        <label class="block text-sm font-semibold text-slate-700" :for="'bulk-office-' + row.key">No. Surat E-Office
                            <input :id="'bulk-office-' + row.key" :aria-describedby="'bulk-office-error-' + row.key" :aria-invalid="duplicateLetter(row)" x-model="row.letter" x-effect="$el.setCustomValidity(duplicateLetter(row) ? 'Nomor surat E-Office sudah digunakan di baris lain.' : '')" :class="duplicateLetter(row) ? 'border-red-500 bg-red-50' : 'border-slate-300'" type="text" placeholder="Masukkan nomor surat E-Office" class="mt-2 w-full rounded-lg border px-4 py-2.5 text-sm font-normal text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                            <span :id="'bulk-office-error-' + row.key" x-cloak x-show="duplicateLetter(row)" class="mt-2 block text-xs font-normal text-red-600" role="alert">Nomor surat E-Office sudah digunakan di baris lain.</span>
                        </label>
                        <div class="md:col-span-2">
                            <div class="flex items-center justify-between gap-3"><span class="text-sm font-semibold text-slate-700">Nama Surveyor</span><button type="button" @click="row.surveyors.push(''); persist()" class="rounded-lg border border-blue-200 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-50"><i class="fa-solid fa-plus mr-1"></i>Tambah Surveyor</button></div>
                            <div class="mt-2 space-y-2">
                                <template x-for="(surveyor, surveyorIndex) in row.surveyors" :key="surveyorIndex">
                                    <div x-data="{ open: false }" @click.outside="open = false">
                                        <div class="flex gap-2">
                                            <div class="relative min-w-0 flex-1">
                                                <input type="search" x-model="row.surveyors[surveyorIndex]" @focus="open = true" @input="open = true" @keydown.escape="open = false" :aria-expanded="open" :aria-label="'Nama surveyor ' + (surveyorIndex + 1)" :aria-invalid="surveyorInvalid(surveyor)" :class="surveyorInvalid(surveyor) ? 'border-red-500 bg-red-50' : 'border-slate-300'" autocomplete="off" placeholder="Ketik atau pilih nama surveyor" class="w-full rounded-lg border px-4 py-2.5 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-100">
                                                <div x-cloak x-show="open" class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg">
                                                    <template x-for="(option, optionIndex) in matchingSurveyors(row.surveyors[surveyorIndex])" :key="optionIndex"><button type="button" @click="row.surveyors[surveyorIndex] = option.value; open = false; persist()" class="block w-full border-b border-slate-100 px-4 py-2 text-left text-sm hover:bg-blue-50"><span class="block font-semibold" x-text="option.value"></span><span x-show="option.username && option.username !== option.value" class="block text-xs text-slate-500" x-text="option.username"></span></button></template>
                                                    <p x-show="matchingSurveyors(row.surveyors[surveyorIndex]).length === 0" class="px-4 py-3 text-sm text-slate-500">Surveyor tidak ditemukan.</p>
                                                </div>
                                            </div>
                                            <button type="button" x-show="row.surveyors.length > 1" @click="row.surveyors.splice(surveyorIndex, 1); persist()" class="rounded-lg border border-red-200 px-3 text-red-600 hover:bg-red-50" :aria-label="'Hapus surveyor ' + (surveyorIndex + 1)"><i class="fa-solid fa-trash"></i></button>
                                        </div>
                                        <p x-cloak x-show="surveyorInvalid(surveyor)" class="mt-1 text-xs font-semibold text-red-600" role="alert">Username Tidak Ditemukan</p>
                                    </div>
                                </template>
                            </div>
                            @if ($surveyorOptions->isEmpty())<p class="mt-2 text-xs text-amber-700">Belum ada akun dengan role Surveyor.</p>@else<p class="mt-2 text-xs text-slate-500">Ketik untuk mencari, lalu pilih akun dari daftar Surveyor.</p>@endif
                        </div>
                        <div class="md:col-span-2">
                            <div class="flex items-center justify-between gap-3"><span class="text-sm font-semibold text-slate-700">Lokasi</span><button type="button" @click="row.locations.push(''); persist()" class="rounded-lg border border-blue-200 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-50"><i class="fa-solid fa-plus mr-1"></i>Tambah Lokasi</button></div>
                            <div class="mt-2 space-y-2">
                                <template x-for="(location, locationIndex) in row.locations" :key="locationIndex">
                                    <div class="flex gap-2"><input x-model="row.locations[locationIndex]" type="text" :aria-label="'Lokasi kegiatan ' + (locationIndex + 1)" placeholder="Masukkan lokasi kegiatan" class="w-full rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-normal text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"><button type="button" x-show="row.locations.length > 1" @click="row.locations.splice(locationIndex, 1); persist()" class="rounded-lg border border-red-200 px-3 text-red-600 hover:bg-red-50" :aria-label="'Hapus lokasi ' + (locationIndex + 1)"><i class="fa-solid fa-trash"></i></button></div>
                                </template>
                            </div>
                        </div>
                        <label class="block text-sm font-semibold text-slate-700" :for="'bulk-start-' + row.key">Tanggal Mulai
                            <input :id="'bulk-start-' + row.key" x-model="row.start" type="date" class="mt-2 w-full rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-normal text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                        </label>
                        <label class="block text-sm font-semibold text-slate-700" :for="'bulk-end-' + row.key">Tanggal Akhir
                            <input :id="'bulk-end-' + row.key" :aria-describedby="'bulk-date-error-' + row.key" :aria-invalid="invalidDateRange(row)" :class="invalidDateRange(row) ? 'border-red-500 bg-red-50' : 'border-slate-300'" x-model="row.end" type="date" class="mt-2 w-full rounded-lg border px-4 py-2.5 text-sm font-normal text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                            <span :id="'bulk-date-error-' + row.key" x-cloak x-show="invalidDateRange(row)" role="alert" class="mt-2 block text-xs font-semibold text-red-600">Tanggal akhir tidak boleh lebih awal dari tanggal mulai. Pilih tanggal akhir yang sama dengan atau setelah tanggal mulai.</span>
                        </label>
                    </div>

                    <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <h4 class="text-sm font-bold text-slate-800"><i class="fa-solid fa-signature mr-2 text-blue-600"></i>Penanda Tangan</h4>
                        <div class="mt-4 grid gap-4 md:grid-cols-3">
                            <label class="block text-sm font-semibold text-slate-700" :for="'bulk-signer-' + row.key">Nama<select :id="'bulk-signer-' + row.key" x-model="row.signatory" class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-normal"><option value="">Pilih penanda tangan</option>@foreach ($signatories as $signatory)<option value="{{ $signatory->id }}">{{ $signatory->name }}</option>@endforeach</select></label>
                            <label class="block text-sm font-semibold text-slate-700" :for="'bulk-signature-' + row.key">Jenis Tanda Tangan<select :id="'bulk-signature-' + row.key" x-model="row.signature" class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-normal"><option value="">Pilih jenis</option><option value="non-cap">Non Cap</option><option value="cap">Cap</option></select></label>
                            <label class="block text-sm font-semibold text-slate-700" :for="'bulk-position-' + row.key">Jabatan/Posisi<input :id="'bulk-position-' + row.key" x-model="row.position" type="text" placeholder="Masukkan jabatan/posisi" class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-normal"></label>
                        </div>
                    </div>
                </section>
            </template>
            @if ($units->isEmpty())<p class="py-4 text-sm text-amber-700">Tidak ada unit berstatus belum tersedia atau draft pada activity ini.</p>@endif
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-5">
                <button type="button" @click="addRow()" class="inline-flex items-center gap-2 rounded-lg border border-blue-300 bg-white px-4 py-2.5 text-sm font-semibold text-blue-700 hover:bg-blue-50"><i class="fa-solid fa-plus"></i>Tambah Baris</button>
                <div class="text-right"><p x-cloak x-show="!allComplete()" class="mb-2 text-xs text-slate-500">Jika ada data belum lengkap, semua baris disimpan sebagai draft.</p><div x-cloak x-show="showErrors && !canSave()" role="alert" class="mb-2 rounded-lg border border-red-200 bg-red-50 p-3 text-left text-xs text-red-700"><p class="font-semibold">Data belum dapat disimpan:</p><ul class="mt-1 list-disc pl-4"><template x-for="(issue, issueIndex) in saveIssues()" :key="issueIndex"><li x-text="issue"></li></template></ul></div><button type="submit" :disabled="submitting || !units.length" :class="allComplete() ? 'bg-blue-600 hover:bg-blue-700' : 'bg-amber-500 hover:bg-amber-600'" class="rounded-lg px-5 py-2.5 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-500" x-text="submitting ? 'Menyimpan...' : (allComplete() ? 'Submit' : 'Simpan Draft')"></button></div>
            </div>
        </form>
    </section>
</div>
@endsection

@push('scripts')
<script>
function bulkDesignDraft(key, units) {
    const blankRow = rowKey => ({ key: rowKey, unit: '', unitId: '', unitOpen: false, letter: '', surveyors: [''], locations: [''], start: '', end: '', signatory: '', signature: '', position: '' });
    return {
        rows: [blankRow(1)],
        nextKey: 2,
        cacheUnavailable: false,
        submitting: false,
        showErrors: false,
        units,
        invalidDateRange(row) { return !!row.start && !!row.end && row.end < row.start; },
        saveIssues() {
            const issues = [];
            this.rows.forEach((row, index) => {
                const label = `Baris ${index + 1}: `;
                if (!row.unitId || !units.some(unit => unit.id === row.unitId)) issues.push(label + 'pilih unit yang tersedia dari daftar.');
                else if (this.unitUsed(row.unitId, row)) issues.push(label + 'unit sudah dipilih di baris lain.');
                if (this.duplicateLetter(row)) issues.push(label + 'nomor surat E-Office sudah digunakan di baris lain.');
                if (row.surveyors.some(value => this.surveyorInvalid(value))) issues.push(label + 'nama surveyor tidak ditemukan.');
                if (this.invalidDateRange(row)) issues.push(label + 'tanggal akhir lebih awal dari tanggal mulai.');
            });
            return issues;
        },
        hasExistingDraft() { return this.rows.some(row => units.some(unit => unit.id === row.unitId && unit.hasDraft)); },
        rowValid(row) {
            return !!row.unitId && units.some(unit => unit.id === row.unitId) && !this.unitUsed(row.unitId, row)
                && !this.duplicateLetter(row) && row.surveyors.every(value => !this.surveyorInvalid(value))
                && !this.invalidDateRange(row);
        },
        rowComplete(row) {
            return this.rowValid(row) && !!row.letter.trim() && row.surveyors.some(value => value.trim())
                && row.locations.some(value => value.trim()) && !!row.start && !!row.end
                && !!row.signatory && !!row.signature && !!row.position.trim();
        },
        canSave() { return this.rows.length > 0 && this.rows.every(row => this.rowValid(row)); },
        allComplete() { return this.rows.length > 0 && this.rows.every(row => this.rowComplete(row)); },
        duplicateLetter(currentRow) {
            const number = currentRow.letter.trim().toLocaleLowerCase();
            return number !== '' && this.rows.some(row => row.key !== currentRow.key && row.letter.trim().toLocaleLowerCase() === number);
        },
        surveyorInvalid(value) {
            const name = (value || '').trim();
            if (!name) return false;
            return !Array.from(document.querySelectorAll('#operational-surveyor-options option'))
                .some(option => option.value === name || option.label === name);
        },
        matchingSurveyors(value) {
            const term = (value || '').trim().toLocaleLowerCase();
            return Array.from(document.querySelectorAll('#operational-surveyor-options option'))
                .map(option => ({ value: option.value, username: option.label }))
                .filter(option => `${option.value} ${option.username}`.toLocaleLowerCase().includes(term));
        },
        matchingUnits(value) {
            const term = (value || '').trim().toLocaleLowerCase();
            return units.filter(unit => `${unit.name} ${unit.group}`.toLocaleLowerCase().includes(term));
        },
        unitUsed(id, currentRow) {
            return this.rows.some(row => row.key !== currentRow.key && row.unitId === id);
        },
        selectUnit(row, unit) {
            if (this.unitUsed(unit.id, row)) return;
            row.unit = unit.name;
            row.unitId = unit.id;
            row.unitOpen = false;
            this.persist();
        },
        unitDetail(row) {
            if (!row.unit.trim()) return 'Pilih unit untuk melihat group.';
            const unit = units.find(item => item.id === row.unitId);
            return unit ? `${unit.name} - ${unit.group}` : 'Pilih unit yang tersedia dari daftar; unit ini belum dipilih atau sudah digunakan.';
        },
        init() {
            try {
                const saved = JSON.parse(sessionStorage.getItem(key) || 'null');
                if (saved && Array.isArray(saved.rows) && saved.rows.length > 0) {
                    const fields = ['unit', 'letter', 'start', 'end', 'signatory', 'signature', 'position'];
                    const usedIds = new Set();
                    this.rows = saved.rows.map((row, index) => {
                        const restored = blankRow(index + 1);
                        if (row && typeof row === 'object') {
                            fields.forEach(field => { if (typeof row[field] === 'string') restored[field] = row[field]; });
                            const matches = units.filter(unit => unit.name === restored.unit);
                            const selected = row.unitId ? units.find(unit => unit.id === String(row.unitId)) : (matches.length === 1 ? matches[0] : null);
                            if (selected && !usedIds.has(selected.id)) {
                                restored.unitId = selected.id;
                                restored.unit = selected.name;
                                usedIds.add(selected.id);
                            }
                            if (Array.isArray(row.surveyors) && row.surveyors.length) {
                                restored.surveyors = row.surveyors.filter(value => typeof value === 'string');
                                if (!restored.surveyors.length) restored.surveyors = [''];
                            }
                            if (Array.isArray(row.locations) && row.locations.length) {
                                restored.locations = row.locations.filter(value => typeof value === 'string');
                                if (!restored.locations.length) restored.locations = [''];
                            } else if (typeof row.location === 'string') {
                                restored.locations = [row.location];
                            }
                        }
                        return restored;
                    });
                    this.nextKey = this.rows.length + 1;
                }
            } catch (error) {
                this.cacheUnavailable = true;
            }
        },
        persist() {
            try {
                sessionStorage.setItem(key, JSON.stringify({ rows: this.rows }));
                this.cacheUnavailable = false;
            } catch (error) {
                this.cacheUnavailable = true;
            }
        },
        addRow() {
            this.rows.push(blankRow(this.nextKey++));
            this.persist();
        },
        removeRow(index) {
            if (this.rows.length <= 1) return;
            this.rows.splice(index, 1);
            this.persist();
        },
    };
}
</script>
@endpush
