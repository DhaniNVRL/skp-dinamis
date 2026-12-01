@extends('admin.layouts.app-modern')

@section('title', 'Edit Password')

@section('content')
<div class="max-w-xl mx-auto mt-10 bg-white shadow-md rounded px-8 pt-6 pb-8">
  <h2 class="text-2xl font-semibold mb-6 text-center">Edit Password</h2>

  <form action="{{ route('admin.datauser.updatepassword', $user->id) }}" method="POST">
    @csrf
    @method('PUT')

    <div class="mb-4">
      <label for="id" class="block text-gray-700 font-bold mb-2">ID:</label>
      <input readonly type="text" name="id" id="id" value="{{ old('id', $user->id) }}"
             class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline" required>
    </div>

    <div class="mb-4">
      <label for="username" class="block text-gray-700 font-bold mb-2">Username:</label>
      <input type="text" name="username" id="username" value="{{ old('username', $user->username) }}"
             class="validate-required shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline" required>
      @error('username')
        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
      @enderror
    </div>

    <div class="mb-4">
      <label for="password" class="block text-gray-700 font-bold mb-2">Password:</label>
      <input type="text" name="password" id="password" 
             class="validate-password shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline" required>
      @error('password')
        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
      @enderror
    </div>

    <div class="flex justify-between items-center">
      <a href="{{ route('admin.datauser') }}" class="bg-gray-300 hover:bg-gray-400 text-gray-800 px-4 py-2 rounded">
        Batal
      </a>
      <button type="submit" class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded">
        Simpan Perubahan
      </button>
    </div>
  </form>
</div>

@endsection


