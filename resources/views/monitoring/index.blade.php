@extends('layouts.app-role-modern')

@section('title', 'Monitoring Survey')

@section('content')

<div class="min-h-screen bg-gray-50">

    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">

        {{-- ========================================================= --}}
        {{-- HEADER --}}
        {{-- ========================================================= --}}

        @include('monitoring.partials.header')


        {{-- ========================================================= --}}
        {{-- STATUS CARDS --}}
        {{-- ========================================================= --}}

        @if ($hasAppliedFilter)
            @include('monitoring.partials.cards')
        @endif


        {{-- ========================================================= --}}
        {{-- FILTER --}}
        {{-- ========================================================= --}}

        @include('monitoring.partials.filter')


        {{-- ========================================================= --}}
        {{-- TABLE RESPONDEN --}}
        {{-- ========================================================= --}}

        @include('monitoring.partials.table')

    </div>

</div>

@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const groupPicker = document.getElementById('surveyorGroups');
        const unitPicker = document.getElementById('surveyorUnits');
        if (groupPicker && unitPicker) {
            const groups = Array.from(groupPicker.querySelectorAll('input[type="checkbox"]'));
            const unitLabels = Array.from(unitPicker.querySelectorAll('[data-unit-group]'));
            const groupSearch = groupPicker.querySelector('[data-picker-search]');
            const unitSearch = unitPicker.querySelector('[data-picker-search]');
            const matchesSearch = function (label, search) {
                return label.querySelector('span').textContent.toLocaleLowerCase().includes(search.value.trim().toLocaleLowerCase());
            };
            const filterGroups = function () {
                let visibleCount = 0;
                groups.forEach(function (input) {
                    const label = input.closest('label');
                    const visible = matchesSearch(label, groupSearch);
                    label.style.display = visible ? '' : 'none';
                    if (visible) visibleCount++;
                });
                groupPicker.querySelector('[data-empty-groups]').hidden = visibleCount !== 0;
            };
            const updateSummary = function (picker, fallback, detailsSelector) {
                const selected = Array.from(picker.querySelectorAll('input[type="checkbox"]:checked'));
                const names = selected.map(input => input.closest('label').querySelector('span').textContent.trim());
                picker.querySelector('[data-selection-summary]').textContent = names.length === 0 ? fallback : names.length === 1 ? names[0] : names.length + ' dipilih';
                picker.parentElement.querySelector(detailsSelector).textContent = names.length ? names.join(', ') : fallback;
            };
            const updateUnits = function () {
                const selectedGroups = groups.filter(input => input.checked).map(input => input.value);
                let visibleCount = 0;
                unitLabels.forEach(function (label) {
                    const allowed = !selectedGroups.length || selectedGroups.includes(label.dataset.unitGroup);
                    const visible = allowed && matchesSearch(label, unitSearch);
                    const input = label.querySelector('input');
                    label.style.display = visible ? '' : 'none';
                    input.disabled = !allowed;
                    if (!allowed) input.checked = false;
                    if (visible) visibleCount++;
                });
                unitPicker.querySelector('[data-empty-units]').hidden = visibleCount !== 0;
                updateSummary(groupPicker, 'Semua Group', '[data-selected-group]');
                updateSummary(unitPicker, 'Semua Unit', '[data-selected-units]');
            };
            groupPicker.addEventListener('change', updateUnits);
            unitPicker.addEventListener('change', updateUnits);
            groupSearch.addEventListener('input', filterGroups);
            unitSearch.addEventListener('input', updateUnits);
            [groupSearch, unitSearch].forEach(function (search) {
                search.addEventListener('keydown', function (event) { if (event.key === 'Enter') event.preventDefault(); });
            });
            document.addEventListener('click', function (event) {
                [groupPicker, unitPicker].forEach(function (picker) { if (!picker.contains(event.target)) picker.open = false; });
            });
            updateUnits();
            filterGroups();
        }
        const group = document.getElementById('monitoringGroup');
        const unit = document.getElementById('monitoringUnit');
        if (!group || !unit) return;

        const filterUnits = function () {
            const selectedGroup = group.value;
            Array.from(unit.options).forEach(function (option) {
                if (!option.value) return;
                const visible = !selectedGroup || option.dataset.groupId === selectedGroup;
                option.hidden = !visible;
                option.disabled = !visible;
            });

            const selected = unit.options[unit.selectedIndex];
            if (selected && selected.disabled) unit.value = '';
        };

        group.addEventListener('change', filterUnits);
        filterUnits();
    });
</script>
@endpush

