@extends('admin.layouts.app-modern')

@section('title', 'Operasional')

@section('content')
<div class="w-full space-y-6" x-data="{
    tab: new URLSearchParams(window.location.search).get('tab') === 'dokumen' ? 'dokumen' : 'jadwal',
    selectTab(value) {
        this.tab = value;
        const url = new URL(window.location.href);
        url.searchParams.set('tab', value);
        window.history.replaceState(window.history.state, '', url);
    }
}">
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex items-start gap-4">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600"><i class="fa-solid fa-clipboard-list text-xl"></i></span>
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Operasional</h1>
            </div>
        </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap gap-1 border-b border-slate-200 bg-slate-50 px-4" role="tablist" aria-label="Aktivitas operasional">
            <button type="button" role="tab" id="tab-jadwal" aria-controls="panel-jadwal" :aria-selected="tab === 'jadwal'" @click="selectTab('jadwal')" :class="tab === 'jadwal' ? 'border-blue-600 text-blue-700 bg-white' : 'border-transparent text-slate-600 hover:text-blue-700'" class="border-b-2 px-4 py-4 text-sm font-semibold transition">
                <i class="fa-regular fa-calendar-check mr-2"></i>Penjadwalan Surveyor
            </button>
            <button type="button" role="tab" id="tab-dokumen" aria-controls="panel-dokumen" :aria-selected="tab === 'dokumen'" @click="selectTab('dokumen')" :class="tab === 'dokumen' ? 'border-blue-600 text-blue-700 bg-white' : 'border-transparent text-slate-600 hover:text-blue-700'" class="border-b-2 px-4 py-4 text-sm font-semibold transition">
                <i class="fa-regular fa-folder-open mr-2"></i>Kebutuhan Admin &amp; Dokumen
            </button>
        </div>

        <div id="panel-jadwal" role="tabpanel" aria-labelledby="tab-jadwal" x-show="tab === 'jadwal'" class="p-6" x-data="operationalCalendar()">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="text-lg font-bold text-slate-900">Kalender</h2>
                    <label for="calendarDisplay" class="sr-only">Tampilan pada kalender</label>
                    <select id="calendarDisplay" x-model="displayMode" @change="saveDisplayMode()" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                        <option value="activity">Tampilkan Kegiatan</option>
                        <option value="surveyor">Tampilkan Nama Surveyor</option>
                    </select>
                </div>
                <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">Data kegiatan dari dokumen lengkap</span>
            </div>

            <div class="mt-6 grid gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(260px,1fr)]">
                <section class="min-w-0 overflow-hidden rounded-xl border border-slate-200">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-4 py-4">
                        <h3 class="text-base font-bold capitalize text-slate-900" x-text="monthLabel"></h3>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="changeMonth(-1)" aria-label="Bulan sebelumnya" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-slate-600 hover:bg-blue-50"><i class="fa-solid fa-chevron-left"></i></button>
                            <label class="sr-only" for="calendarMonth">Pilih bulan</label>
                            <select id="calendarMonth" x-model.number="month" @change="selectMonth()" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                                <template x-for="(name, index) in months" :key="name"><option :value="index" x-text="name"></option></template>
                            </select>
                            <label class="sr-only" for="calendarYear">Pilih tahun</label>
                            <input id="calendarYear" type="number" min="1900" max="9999" :value="year" @change="selectYear($event.target.value); $event.target.value = year" class="w-24 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                            <button type="button" @click="goToday()" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-blue-50">Hari ini</button>
                            <button type="button" @click="changeMonth(1)" aria-label="Bulan berikutnya" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-slate-600 hover:bg-blue-50"><i class="fa-solid fa-chevron-right"></i></button>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <div class="min-w-[620px]">
                            <div class="grid grid-cols-7 bg-slate-50 text-center text-xs font-semibold uppercase text-slate-500">
                                <template x-for="(day, index) in ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu']" :key="day"><div class="py-3" :class="index === 0 || index === 6 ? 'text-red-600' : ''" x-text="day"></div></template>
                            </div>
                            <div class="grid grid-cols-7 border-l border-t border-slate-100">
                                <template x-for="(date, index) in calendarDays" :key="index">
                                    <div class="min-h-[105px] border-b border-r border-slate-100" :class="date ? 'bg-white' : 'bg-slate-50'"><template x-if="date">
                                        <button type="button" @click="selected = date" :aria-label="formatDate(date)" :aria-pressed="selected === date" class="h-full min-h-[105px] w-full p-2 text-left align-top transition" :class="index % 7 === 0 || index % 7 === 6 ? (selected === date ? 'bg-red-100 hover:bg-red-50 ring-2 ring-inset ring-red-400' : 'bg-red-50 hover:bg-red-100') : (selected === date ? 'bg-blue-50 hover:bg-blue-100 ring-2 ring-inset ring-blue-400' : 'bg-white hover:bg-blue-50')">
                                            <span class="inline-flex h-7 w-7 items-center justify-center rounded-full text-sm font-semibold" :class="date === today ? 'bg-blue-600 text-white' : (index % 7 === 0 || index % 7 === 6 ? 'text-red-600' : 'text-slate-700')" x-text="Number(date.slice(-2))"></span>
                                            <template x-for="event in eventsFor(date)" :key="event.id">
                                                <span class="block">
                                                    <template x-if="displayMode === 'activity'"><span class="mt-1 block truncate rounded bg-blue-100 px-1.5 py-1 text-xs font-medium text-blue-800" :title="event.name" x-text="event.name"></span></template>
                                                    <template x-if="displayMode === 'surveyor'"><span class="block"><template x-for="(person, personIndex) in event.person" :key="personIndex"><span class="mt-1 block truncate rounded bg-blue-100 px-1.5 py-1 text-xs font-medium text-blue-800" :title="person" x-text="person"></span></template><span x-show="event.person.length === 0" class="mt-1 block rounded bg-slate-100 px-1.5 py-1 text-xs text-slate-600">Surveyor belum tersedia</span></span></template>
                                                </span>
                                            </template>
                                        </button>
                                    </template></div>
                                </template>
                            </div>
                        </div>
                    </div>
                </section>

                <aside class="rounded-xl border border-slate-200 bg-slate-50 p-5" aria-live="polite">
                    <p class="text-xs font-bold uppercase tracking-wide text-blue-600">Detail kegiatan</p>
                    <h3 class="mt-2 text-lg font-bold text-slate-900" x-text="formatDate(selected)"></h3>
                    <p class="mt-1 text-sm text-slate-500" x-text="eventsFor(selected).length + ' kegiatan'"></p>
                    <div class="mt-5 space-y-3">
                        <template x-for="event in eventsFor(selected)" :key="event.id">
                            <article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                                <p class="font-semibold text-slate-900" x-text="event.name"></p>
                                <p class="mt-2 text-sm font-medium text-slate-700" x-text="event.unit"></p>
                                <p x-show="event.group" class="mt-1 text-xs text-slate-500" x-text="event.group"></p>
                                <p class="mt-3 text-sm text-slate-600"><i class="fa-regular fa-calendar mr-2 text-blue-500"></i><span x-text="formatDate(event.start) + (event.start === event.end ? '' : ' s.d. ' + formatDate(event.end))"></span></p>
                                <div class="mt-2 flex items-start gap-2 text-sm text-slate-600"><i class="fa-regular fa-user mt-1 text-blue-500"></i><div><template x-for="(person, index) in event.person" :key="index"><p x-text="person"></p></template><span x-show="event.person.length === 0">-</span></div></div>
                                <div class="mt-2 flex items-start gap-2 text-sm text-slate-600"><i class="fa-solid fa-location-dot mt-1 text-blue-500"></i><div><template x-for="(location, index) in event.location" :key="index"><p x-text="location"></p></template><span x-show="event.location.length === 0">-</span></div></div>
                            </article>
                        </template>
                        <p x-show="eventsFor(selected).length === 0" class="rounded-xl border border-dashed border-slate-300 bg-white p-5 text-center text-sm text-slate-500">Tidak ada kegiatan pada tanggal ini.</p>
                    </div>
                </aside>
            </div>
        </div>

        <div id="panel-dokumen" role="tabpanel" aria-labelledby="tab-dokumen" x-cloak x-show="tab === 'dokumen'" class="p-6" x-data="{ search: '' }">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Daftar Kegiatan</h2>
                </div>
                <span class="rounded-xl bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700">{{ number_format($activities->count()) }} Activity</span>
            </div>
            <div class="mt-6 rounded-xl border border-slate-200 bg-white p-4">
                <label for="operationalActivitySearch" class="mb-2 block text-sm font-semibold text-slate-700">Cari Activity</label>
                <input id="operationalActivitySearch" type="search" x-model.debounce.200ms="search" placeholder="Cari Activity" class="w-full max-w-md rounded-lg border border-slate-300 px-4 py-2.5 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
            </div>
            <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                        <tr><th class="px-4 py-3">No</th><th class="px-4 py-3">Activity</th><th class="px-4 py-3">Pekerjaan</th><th class="px-4 py-3">Tanggal Mulai</th><th class="px-4 py-3">Tanggal Akhir</th><th class="px-4 py-3 text-center">Kebutuhan Dokumen</th></tr>
                    </thead>
                        @forelse ($activities as $activity)
                            <tbody x-show="@js(mb_strtolower($activity->name)).includes(search.trim().toLocaleLowerCase())" class="divide-y divide-slate-100">
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 text-slate-500">{{ $loop->iteration }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-800">{{ $activity->name }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $activity->description ?: '-' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ ($documentDates->get($activity->id)?->start_date)?->format('d-m-Y') ?? 'Belum diisi' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ ($documentDates->get($activity->id)?->end_date)?->format('d-m-Y') ?? 'Belum diisi' }}</td>
                                <td class="px-4 py-3 text-center"><a href="{{ route('admin.operasional.dashboard', $activity) }}" class="inline-flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100">Lihat <i class="fa-solid fa-arrow-right"></i></a></td>
                            </tr>
                            </tbody>
                        @empty
                            <tbody><tr><td colspan="6" class="px-4 py-12 text-center text-slate-500">Belum ada data Activity di General Setting.</td></tr></tbody>
                        @endforelse
                </table>
            </div>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
function operationalCalendar() {
    const now = new Date();
    const key = date => [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
    return {
        year: now.getFullYear(), month: now.getMonth(), today: key(now), selected: key(now), displayMode: 'activity',
        months: ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'],
        events: @js($calendarEvents),
        displayStorageKey: @js('operational-calendar-display-v1-'.auth()->id()),
        init() {
            try {
                const saved = localStorage.getItem(this.displayStorageKey);
                if (['activity', 'surveyor'].includes(saved)) this.displayMode = saved;
            } catch (error) { /* Penyimpanan browser dapat dinonaktifkan. */ }
        },
        saveDisplayMode() {
            try { localStorage.setItem(this.displayStorageKey, this.displayMode); }
            catch (error) { /* Kalender tetap dapat digunakan tanpa penyimpanan. */ }
        },
        get monthLabel() { return new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(new Date(this.year, this.month, 1)); },
        get calendarDays() {
            const start = new Date(this.year, this.month, 1).getDay();
            const count = new Date(this.year, this.month + 1, 0).getDate();
            return [...Array(start).fill(null), ...Array.from({ length: count }, (_, i) => key(new Date(this.year, this.month, i + 1)))];
        },
        eventsFor(date) { return this.events.filter(event => event.start <= date && date <= event.end); },
        formatDate(date) { const [year, month, day] = date.split('-').map(Number); return new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(year, month - 1, day)); },
        selectMonth() { this.selected = key(new Date(this.year, this.month, 1)); },
        selectYear(value) { const year = Number(value); if (Number.isInteger(year) && year >= 1900 && year <= 9999) { this.year = year; this.selectMonth(); } },
        changeMonth(offset) { const date = new Date(this.year, this.month + offset, 1); this.year = date.getFullYear(); this.month = date.getMonth(); this.selected = key(date); },
        goToday() { this.year = now.getFullYear(); this.month = now.getMonth(); this.selected = this.today; },
    };
}
</script>
@endpush
