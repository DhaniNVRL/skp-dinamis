<div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
    <div class="overflow-x-auto">
        <table id="activityTable" class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-100">
                <tr>
                    <th class="w-12 px-4 py-3 text-center">
                        <input type="checkbox" class="bulk-select-all rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    </th>
                    <th class="w-20 px-4 py-3 text-left text-xs font-semibold uppercase text-gray-600">No</th>
                    <th class="w-24 px-4 py-3 text-left text-xs font-semibold uppercase text-gray-600">ID</th>
                    <th class="min-w-[220px] px-4 py-3 text-left text-xs font-semibold uppercase text-gray-600">Activity</th>
                    <th class="min-w-[320px] px-4 py-3 text-left text-xs font-semibold uppercase text-gray-600">Pekerjaan</th>
                    <th class="min-w-[200px] px-4 py-3 text-left text-xs font-semibold uppercase text-gray-600">Nama Perusahaan</th>
                    <th class="w-44 px-4 py-3 text-left text-xs font-semibold uppercase text-gray-600">Tanggal Input</th>
                    <th class="w-44 px-4 py-3 text-left text-xs font-semibold uppercase text-gray-600">Status Survei</th>
                    <th class="w-36 px-4 py-3 text-center text-xs font-semibold uppercase text-gray-600">Aksi</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-100 bg-white">
                @forelse ($activities as $activity)
                    <tr
                        class="transition hover:bg-gray-50"
                        data-search="{{ strtolower($activity->id . ' ' . $activity->name . ' ' . $activity->description) }}"
                    >
                        <td class="px-4 py-3 text-center">
                            <input
                                form="bulkDeleteForm"
                                type="checkbox"
                                name="ids[]"
                                value="{{ $activity->id }}"
                                data-label="{{ $activity->name }}"
                                data-username="{{ $activity->name }}"
                                class="bulk-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                            >
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-500">{{ $loop->iteration }}</td>
                        <td class="px-4 py-3 text-sm text-gray-500">{{ $activity->id }}</td>
                        <td class="px-4 py-3 text-sm font-medium text-gray-800">{{ $activity->name }}</td>
                        <td class="px-4 py-3 text-sm text-gray-600">{{ $activity->description ?: '-' }}</td>
                        <td class="px-4 py-3 text-sm text-gray-600">{{ $activity->company_name ?: '-' }}</td>
                        <td class="px-4 py-3 text-sm text-gray-600 whitespace-nowrap">
                            {{ $activity->created_at?->format('d-m-Y H:i') ?? '-' }}
                        </td>
                        <td class="px-4 py-3">
                            <form action="{{ route('activities.survey-status', $activity) }}" method="POST" @if ($activity->survey_open) onsubmit="return confirm('Tutup survei untuk responden? Jawaban yang belum tersimpan tidak dapat dikirim setelah survei ditutup. Surveyor dan Dummy tetap dapat mengisi.')" @endif>
                                @csrf @method('PATCH')
                                <input type="hidden" name="survey_open" value="{{ $activity->survey_open ? '0' : '1' }}">
                                <button type="submit" role="switch" aria-checked="{{ $activity->survey_open ? 'true' : 'false' }}" aria-label="{{ $activity->survey_open ? 'Tutup' : 'Buka' }} survei {{ $activity->name }}" class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold {{ $activity->survey_open ? 'text-emerald-700' : 'text-red-700' }}"><span class="relative inline-flex h-6 w-11 items-center rounded-full {{ $activity->survey_open ? 'bg-green-500' : 'bg-slate-300' }}"><span class="inline-block h-5 w-5 transform rounded-full bg-white shadow {{ $activity->survey_open ? 'translate-x-5' : 'translate-x-0.5' }}"></span></span>{{ $activity->survey_open ? 'Dibuka' : 'Ditutup' }}</button>
                            </form>
                        </td>
                        <td class="px-4 py-3 text-center">
                            @include('admin.activities.partials.row-action', ['activity' => $activity])
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-4 py-12 text-center text-sm text-gray-500">
                            <i class="fa-regular fa-folder-open mb-2 block text-2xl text-gray-400"></i>
                            Belum ada data Activity.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
