@extends('admin.layouts.app-modern')
@section('title', 'Master Data Tanda Tangan')
@section('content')
<div class="w-full space-y-6">
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"><h1 class="text-2xl font-bold text-slate-900">Master Data Tanda Tangan</h1><p class="mt-1 text-sm text-slate-500">Kelola penanda tangan untuk kebutuhan dokumen operasional.</p></section>
    @if ($errors->any())<div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"><h2 class="font-bold text-slate-900">Tambah Penanda Tangan</h2><p class="mt-1 text-sm text-slate-500">Unggah gambar PNG atau JPG, maksimal 5 MB untuk setiap file.</p>
        <form method="POST" action="{{ route('admin.signatories.store') }}" enctype="multipart/form-data" class="mt-5 grid gap-4 lg:grid-cols-3">@csrf
            <label class="block text-sm font-semibold text-slate-700">Nama Lengkap<input name="name" value="{{ old('name') }}" required maxlength="255" class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2.5 font-normal"></label>
            <label class="block text-sm font-semibold text-slate-700">Tanda Tangan Non Cap<input type="file" name="signature" accept="image/png,image/jpeg" required class="mt-2 block w-full rounded-lg border border-slate-300 p-2 text-sm font-normal"></label>
            <label class="block text-sm font-semibold text-slate-700">Tanda Tangan Cap<input type="file" name="stamped_signature" accept="image/png,image/jpeg" required class="mt-2 block w-full rounded-lg border border-slate-300 p-2 text-sm font-normal"></label>
            <div class="lg:col-span-3 flex justify-end"><button class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700"><i class="fa-solid fa-plus mr-2"></i>Simpan</button></div>
        </form>
    </section>
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-200 px-6 py-4"><h2 class="font-bold text-slate-900">Daftar Penanda Tangan</h2></div><div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 text-sm"><thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">No</th><th class="px-5 py-3">Nama Lengkap</th><th class="px-5 py-3">Non Cap</th><th class="px-5 py-3">Cap</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($signatories as $signatory)<tr><td class="px-5 py-4 text-slate-500">{{ $loop->iteration }}</td><td class="px-5 py-4 font-semibold">{{ $signatory->name }}</td><td class="px-5 py-4"><a href="{{ route('admin.signatories.image', [$signatory, 'non-cap']) }}" target="_blank" rel="noopener" class="font-semibold text-blue-600 hover:underline">Lihat gambar</a></td><td class="px-5 py-4"><a href="{{ route('admin.signatories.image', [$signatory, 'cap']) }}" target="_blank" rel="noopener" class="font-semibold text-blue-600 hover:underline">Lihat gambar</a></td></tr>@empty<tr><td colspan="4" class="px-5 py-10 text-center text-slate-500">Belum ada data penanda tangan.</td></tr>@endforelse</tbody></table></div></section>
</div>
@endsection
