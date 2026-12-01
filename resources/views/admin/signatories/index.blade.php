@extends('admin.layouts.app-modern')
@section('title', 'Master Data Tanda Tangan')
@section('content')
<div class="w-full space-y-6">
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"><h1 class="text-2xl font-bold text-slate-900">Master Data Tanda Tangan</h1><p class="mt-1 text-sm text-slate-500">Kelola penanda tangan untuk kebutuhan dokumen operasional.</p></section>
    @if ($errors->any())<div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if (session('error'))<div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ session('error') }}</div>@endif
    @if (session('success'))<div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-700">{{ session('success') }}</div>@endif
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"><h2 class="font-bold text-slate-900">Tambah Penanda Tangan</h2><p class="mt-1 text-sm text-slate-500">Unggah gambar PNG atau JPG, maksimal 5 MB untuk setiap file.</p>
        <form method="POST" action="{{ route('admin.signatories.store') }}" enctype="multipart/form-data" class="mt-5 grid gap-4 lg:grid-cols-3">@csrf
            <label class="block text-sm font-semibold text-slate-700">Nama Lengkap<input name="name" value="{{ old('edit_signatory_id') ? '' : old('name') }}" required maxlength="255" class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2.5 font-normal"></label>
            <label class="block text-sm font-semibold text-slate-700">Tanda Tangan Non Cap<input type="file" name="signature" accept="image/png,image/jpeg" required class="mt-2 block w-full rounded-lg border border-slate-300 p-2 text-sm font-normal"></label>
            <label class="block text-sm font-semibold text-slate-700">Tanda Tangan Cap<input type="file" name="stamped_signature" accept="image/png,image/jpeg" required class="mt-2 block w-full rounded-lg border border-slate-300 p-2 text-sm font-normal"></label>
            <div class="lg:col-span-3 flex justify-end"><button class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700"><i class="fa-solid fa-plus mr-2"></i>Simpan</button></div>
        </form>
    </section>
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-6 py-4"><h2 class="font-bold text-slate-900">Daftar Penanda Tangan</h2></div>
        <div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">No</th><th class="px-5 py-3">Nama Lengkap</th><th class="px-5 py-3">Non Cap</th><th class="px-5 py-3">Cap</th><th class="px-5 py-3">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse ($signatories as $signatory)
                <tr x-data="{ editOpen: @js((string) old('edit_signatory_id') === (string) $signatory->id) }">
                    <td class="px-5 py-4 text-slate-500">{{ $loop->iteration }}</td>
                    <td class="px-5 py-4 font-semibold">{{ $signatory->name }}</td>
                    <td class="px-5 py-4"><a href="{{ route('admin.signatories.image', [$signatory, 'non-cap']) }}" target="_blank" rel="noopener" class="font-semibold text-blue-600 hover:underline">Lihat gambar</a></td>
                    <td class="px-5 py-4"><a href="{{ route('admin.signatories.image', [$signatory, 'cap']) }}" target="_blank" rel="noopener" class="font-semibold text-blue-600 hover:underline">Lihat gambar</a></td>
                    <td class="whitespace-nowrap px-5 py-4">
                        <div class="flex items-center gap-2">
                            <button type="button" @click="editOpen = true" class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-700 hover:bg-amber-100"><i class="fa-solid fa-pen mr-1"></i>Edit</button>
                            <form method="POST" action="{{ route('admin.signatories.destroy', $signatory) }}" onsubmit="return confirm('Hapus penanda tangan ini? Penanda tangan yang masih digunakan oleh dokumen tidak dapat dihapus.')">@csrf @method('DELETE')
                                <button type="submit" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-100"><i class="fa-solid fa-trash mr-1"></i>Hapus</button>
                            </form>
                        </div>
                        <div x-cloak x-show="editOpen" @keydown.escape.window="editOpen = false" @click.self="editOpen = false" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4">
                            <div role="dialog" aria-modal="true" aria-labelledby="signatory-edit-title-{{ $signatory->id }}" class="max-h-[90vh] w-full max-w-xl overflow-y-auto whitespace-normal rounded-xl bg-white p-6 shadow-xl">
                                <div class="flex items-start justify-between gap-3"><h3 id="signatory-edit-title-{{ $signatory->id }}" class="text-lg font-bold text-slate-900">Edit Penanda Tangan</h3><button type="button" @click="editOpen = false" aria-label="Tutup" class="text-slate-500 hover:text-slate-800"><i class="fa-solid fa-xmark"></i></button></div>
                                <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">Perubahan nama atau gambar akan berlaku pada semua BA yang menggunakan penanda tangan ini.</p>
                                <form method="POST" action="{{ route('admin.signatories.update', $signatory) }}" enctype="multipart/form-data" class="mt-4 space-y-4" onsubmit="return confirm('Simpan perubahan? Semua BA yang memakai penanda tangan ini akan menggunakan data terbaru.')">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="edit_signatory_id" value="{{ $signatory->id }}">
                                    <label class="block text-sm font-semibold text-slate-700">Nama Lengkap<input name="name" value="{{ (string) old('edit_signatory_id') === (string) $signatory->id ? old('name') : $signatory->name }}" required maxlength="255" class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal"></label>
                                    <label class="block text-sm font-semibold text-slate-700">Tanda Tangan Non Cap<input type="file" name="signature" accept="image/png,image/jpeg" class="mt-2 block w-full rounded-lg border border-slate-300 p-2 text-sm font-normal"></label>
                                    <label class="block text-sm font-semibold text-slate-700">Tanda Tangan Cap<input type="file" name="stamped_signature" accept="image/png,image/jpeg" class="mt-2 block w-full rounded-lg border border-slate-300 p-2 text-sm font-normal"></label>
                                    <p class="text-xs text-slate-500">Biarkan gambar kosong jika tidak ingin menggantinya. PNG atau JPG, maksimal 5 MB per file.</p>
                                    <div class="flex justify-end gap-2"><button type="button" @click="editOpen = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Batal</button><button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Simpan Perubahan</button></div>
                                </form>
                            </div>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">Belum ada data penanda tangan.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
</div>
@endsection
