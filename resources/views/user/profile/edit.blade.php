@extends('layouts.app-role-modern')

@section('title', 'Edit Profil Responden')

@section('content')
<div
    id="respondentProfileEditPage"
    data-units-url="{{ url('/user/profile/groups') }}"
    class="mx-auto max-w-3xl space-y-6"
>
    {{-- HEADER --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="flex items-center gap-4">
            <a
                href="{{ route('profile.show') }}"
                class="flex h-10 w-10 items-center justify-center rounded-lg border border-gray-200 text-gray-500 transition hover:bg-gray-50"
            >
                <i class="fa-solid fa-arrow-left"></i>
            </a>

            <div>
                <h1 class="text-2xl font-bold text-gray-800">
                    Edit Profil Responden
                </h1>

                <p class="mt-1 text-sm text-gray-500">
                    Perbarui bidang kerja dan unit Anda.
                </p>
            </div>
        </div>
    </div>

    {{-- VALIDATION ERROR --}}
    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 p-5">
            <div class="font-semibold text-red-700">
                Data belum dapat diproses:
            </div>

            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-red-600">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form
        action="{{ route('profile.update') }}"
        method="POST"
        class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm"
    >
        @csrf
        @method('PUT')

        <div class="space-y-6 p-6">
            {{-- ACTIVITY --}}
            <div>
                <label
                    class="mb-2 block text-sm font-semibold text-gray-700"
                >
                    Aktivitas
                </label>

                @if ($canSelectActivity)
                    <select
                        id="activity_id"
                        name="activity_id"
                        required
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-3 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-200"
                    >
                        <option value="">Pilih activity</option>
                        @foreach ($activities as $activity)
                            <option
                                value="{{ $activity->id }}"
                                data-group-label="{{ $activity->completeProfile?->group_question ?? 'Bidang Kerja / Group' }}"
                                data-unit-label="{{ $activity->completeProfile?->unit_question ?? 'Unit / Jabatan' }}"
                                @selected((string) old('activity_id', $profile->activity_id) === (string) $activity->id)
                            >
                                {{ $activity->name }}
                            </option>
                        @endforeach
                    </select>

                    @error('activity_id')
                        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                @else
                <div class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-4">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
                        <i class="fa-solid fa-lock"></i>
                    </div>

                    <div class="min-w-0">
                        <div class="font-semibold text-emerald-800">
                            {{ $profile->activity?->name ?? '-' }}
                        </div>

                        <div class="mt-0.5 text-xs text-emerald-700">
                            Activity telah ditentukan untuk akun Anda dan tidak dapat diubah.
                        </div>
                    </div>
                </div>
                @endif
            </div>

            {{-- GROUP --}}
            <div>
                <label
                    id="groupLabel"
                    for="group_id"
                    class="mb-2 block text-sm font-semibold text-gray-700"
                >
                    {{ $completeProfile?->group_question
                        ?? 'Bidang Kerja / Group' }}
                </label>

                <select
                    id="group_id"
                    name="group_id"
                    required
                    @disabled(blank(old('activity_id', $profile->activity_id)))
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-3 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-200"
                >
                    <option value="">
                        Pilih bidang kerja
                    </option>

                    @foreach ($groups as $group)
                        <option
                            value="{{ $group->id }}"
                            data-activity-id="{{ $group->activity_id }}"
                            @selected(
                                (string) old(
                                    'group_id',
                                    $profile->group_id
                                ) === (string) $group->id
                            )
                        >
                            {{ $group->name }}
                        </option>
                    @endforeach
                </select>

                @error('group_id')
                    <p class="mt-2 text-sm text-red-600">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            {{-- UNIT --}}
            <div>
                <label
                    id="unitLabel"
                    for="unit_id"
                    class="mb-2 block text-sm font-semibold text-gray-700"
                >
                    {{ $completeProfile?->unit_question
                        ?? 'Unit / Jabatan' }}
                </label>

                <select
                    id="unit_id"
                    name="unit_id"
                    required
                    @disabled(blank(old('group_id', $profile->group_id)))
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-3 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-200 disabled:cursor-not-allowed disabled:bg-gray-100"
                >
                    <option value="">
                        Pilih unit atau jabatan
                    </option>

                    @foreach ($units as $unit)
                        <option
                            value="{{ $unit->id }}"
                            @selected(
                                (string) old(
                                    'unit_id',
                                    $profile->unit_id
                                ) === (string) $unit->id
                            )
                        >
                            {{ $unit->name }}
                        </option>
                    @endforeach
                </select>

                <p
                    id="unitLoadingMessage"
                    class="mt-2 hidden text-sm text-blue-500"
                >
                    <i class="fa-solid fa-spinner fa-spin mr-1"></i>
                    Memuat data unit...
                </p>

                <p
                    id="unitErrorMessage"
                    class="mt-2 hidden text-sm text-red-600"
                ></p>

                @error('unit_id')
                    <p class="mt-2 text-sm text-red-600">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <div class="rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm text-blue-700">
                <i class="fa-solid fa-circle-info mr-2"></i>
                @if ($canSelectActivity)
                    Pilih Activity, kemudian Group dan Unit. Jika pilihan profil diubah, jawaban dan progres sebelumnya akan dihapus agar data tidak tercampur.
                @else
                    Pilih Group yang tersedia pada Activity akun Anda, kemudian pilih Unit. Jika Group atau Unit diubah, jawaban dan progres sebelumnya akan dihapus agar data tetap konsisten.
                @endif
            </div>
        </div>

        <div class="flex justify-end gap-3 border-t border-gray-200 bg-gray-50 px-6 py-4">
            <a
                href="{{ route('profile.show') }}"
                class="rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-medium text-gray-600 transition hover:bg-gray-100"
            >
                Batal
            </a>

            <button
                id="saveProfileButton"
                type="submit"
                class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-medium text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-60"
            >
                <i class="fa-solid fa-floppy-disk"></i>
                Simpan Profil
            </button>
        </div>
    </form>
</div>
@endsection

@if (auth()->user()?->hasRole('surveyor'))
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const widgets = new Map();
    const activity = document.getElementById('activity_id');
    const group = document.getElementById('group_id');

    ['activity_id', 'group_id', 'unit_id'].forEach(function (id) {
        const select = document.getElementById(id);
        if (!select) return;
        const wrapper = document.createElement('div');
        wrapper.className = 'relative';
        const input = document.createElement('input');
        input.id = 'profile-search-' + id;
        input.type = 'search';
        input.autocomplete = 'off';
        input.placeholder = id === 'activity_id' ? 'Ketik atau pilih aktivitas' : id === 'group_id' ? 'Ketik atau pilih group' : 'Ketik atau pilih unit';
        input.setAttribute('aria-label', input.placeholder);
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.required = select.required;
        input.className = 'w-full rounded-lg border border-gray-300 bg-white px-3 py-3 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-200 disabled:cursor-not-allowed disabled:bg-gray-100';
        const list = document.createElement('div');
        list.id = 'profile-options-' + id;
        list.setAttribute('role', 'listbox');
        list.className = 'absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg hidden';
        input.setAttribute('aria-controls', list.id);
        wrapper.append(input, list);
        select.insertAdjacentElement('afterend', wrapper);
        const label = document.querySelector('label[for="' + id + '"]');
        if (label) label.htmlFor = input.id;
        select.required = false;
        select.classList.add('hidden');
        let editing = false;
        let activeIndex = -1;

        function selectedText() {
            return select.value ? (select.selectedOptions[0]?.textContent || '').trim() : '';
        }
        function validate() {
            input.setCustomValidity(!input.disabled && (!select.value || input.value.trim() !== selectedText()) ? 'Pilih salah satu pilihan dari daftar.' : '');
        }
        function sync() {
            input.disabled = select.disabled;
            if (!editing || input.disabled || !select.value) {
                input.value = selectedText();
                editing = false;
            }
            validate();
            if (!list.classList.contains('hidden')) render();
        }
        function close() {
            list.classList.add('hidden');
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            activeIndex = -1;
        }
        function choose(option) {
            select.value = option.value;
            editing = false;
            input.value = option.textContent.trim();
            validate();
            close();
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
        function render() {
            list.replaceChildren();
            const term = editing ? input.value.trim().toLocaleLowerCase() : '';
            const options = Array.from(select.options).filter(option => option.value && !option.disabled && !option.hidden && option.textContent.trim().toLocaleLowerCase().includes(term));
            options.forEach(function (option, index) {
                const button = document.createElement('button');
                button.type = 'button';
                button.id = list.id + '-' + index;
                button.setAttribute('role', 'option');
                button.setAttribute('aria-selected', option.value === select.value ? 'true' : 'false');
                button.className = 'block w-full border-b border-slate-100 px-4 py-2 text-left text-sm text-slate-800 hover:bg-blue-50';
                button.textContent = option.textContent.trim();
                button.addEventListener('mousedown', function (event) { event.preventDefault(); });
                button.addEventListener('click', function () { choose(option); });
                list.appendChild(button);
            });
            if (!options.length) {
                const empty = document.createElement('p');
                empty.className = 'px-4 py-3 text-sm text-slate-500';
                empty.textContent = 'Pilihan tidak ditemukan.';
                list.appendChild(empty);
            }
            activeIndex = -1;
        }
        function open() {
            if (input.disabled) return;
            render();
            list.classList.remove('hidden');
            input.setAttribute('aria-expanded', 'true');
        }
        input.addEventListener('focus', open);
        input.addEventListener('click', open);
        input.addEventListener('input', function () { editing = true; validate(); open(); });
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') { close(); return; }
            if (!['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) return;
            if (list.classList.contains('hidden')) { if (event.key !== 'Enter') { event.preventDefault(); open(); } return; }
            const buttons = Array.from(list.querySelectorAll('button'));
            if (event.key === 'Enter') { event.preventDefault(); if (activeIndex >= 0 && buttons[activeIndex]) buttons[activeIndex].click(); return; }
            event.preventDefault();
            if (!buttons.length) return;
            activeIndex = event.key === 'ArrowDown' ? Math.min(activeIndex + 1, buttons.length - 1) : Math.max(activeIndex - 1, 0);
            buttons.forEach(function (button, index) { button.classList.toggle('bg-blue-50', index === activeIndex); });
            input.setAttribute('aria-activedescendant', buttons[activeIndex].id);
            buttons[activeIndex].scrollIntoView({ block: 'nearest' });
        });
        document.addEventListener('click', function (event) { if (!wrapper.contains(event.target)) close(); });
        select.addEventListener('change', function () { editing = false; sync(); });
        new MutationObserver(sync).observe(select, { childList: true, attributes: true, attributeFilter: ['disabled'] });
        widgets.set(id, { sync });
        sync();
    });

    if (activity) activity.addEventListener('change', function () {
        setTimeout(function () { widgets.get('group_id')?.sync(); widgets.get('unit_id')?.sync(); }, 0);
    });
    if (group) group.addEventListener('change', function () {
        setTimeout(function () { widgets.get('unit_id')?.sync(); }, 0);
    });
});
</script>
@endpush
@endif

