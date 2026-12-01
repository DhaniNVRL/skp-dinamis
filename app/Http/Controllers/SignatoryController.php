<?php

namespace App\Http\Controllers;

use App\Models\Signatory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SignatoryController extends Controller
{
    public function index()
    {
        return view('admin.signatories.index', ['signatories' => Signatory::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'signature' => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:5120'],
            'stamped_signature' => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:5120'],
        ]);
        $signature = $request->file('signature')->store('signatures', 'local');
        $stamped = $request->file('stamped_signature')->store('signatures', 'local');
        if (! $signature || ! $stamped) {
            abort(500, 'File tanda tangan gagal disimpan.');
        }
        Signatory::create(['name' => $data['name'], 'signature_path' => $signature, 'stamped_signature_path' => $stamped]);

        return redirect()->route('admin.signatories.index')->with('success', 'Data tanda tangan berhasil ditambahkan.');
    }

    public function image(Signatory $signatory, string $type)
    {
        abort_unless(in_array($type, ['cap', 'non-cap'], true), 404);
        $path = $type === 'cap' ? $signatory->stamped_signature_path : $signatory->signature_path;
        abort_unless(Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
