@extends('admin.layouts.app-modern')

@section('title', 'Buka Apps Set')

@section('content')
<div class="mx-auto max-w-lg pt-8">
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-6 py-5"><div class="flex items-center gap-3"><span class="flex h-11 w-11 items-center justify-center rounded-lg bg-blue-50 text-blue-600"><i class="fa-solid fa-lock"></i></span><div><h1 class="text-xl font-bold text-slate-900">Password Apps Set</h1></div></div></div>
        <form action="{{ route('admin.apps-set.unlock.submit') }}" method="POST" class="space-y-4 p-6">
            @csrf
            @if (session('apps_set_error'))<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"><i class="fa-solid fa-circle-exclamation mr-2"></i>{{ session('apps_set_error') }}</div>@endif
            @if (session('apps_set_notice'))<div role="status" class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-700"><i class="fa-solid fa-circle-info mr-2"></i>{{ session('apps_set_notice') }}</div>@endif
            <div><label for="appsSetPassword" class="mb-2 block text-sm font-semibold text-slate-700">Password Apps Set</label><input id="appsSetPassword" name="apps_set_password" type="password" required maxlength="255" autocomplete="off" autofocus placeholder="Ketik password secara manual" onpaste="return false" oncopy="return false" oncut="return false" ondrop="return false" aria-describedby="appsSetPasswordHint" class="w-full rounded-lg border border-slate-300 px-4 py-2.5 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"></div>
            <div class="flex justify-end gap-3 pt-2"><a href="{{ route('admin.dashboard') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</a><button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"><i class="fa-solid fa-unlock-keyhole mr-2"></i>Password Apps Set</button></div>
        </form>
    </section>
</div>
@endsection
