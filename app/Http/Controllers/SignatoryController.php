<?php

namespace App\Http\Controllers;

use App\Models\Signatory;
use App\Models\OperationalDocument;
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

    public function update(Request $request, Signatory $signatory)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'signature' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:5120'],
            'stamped_signature' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:5120'],
        ]);
        $attributes = ['name' => $data['name']];
        $newFiles = [];
        try {
            foreach (['signature' => 'signature_path', 'stamped_signature' => 'stamped_signature_path'] as $input => $column) {
                if (! $request->hasFile($input)) continue;
                $path = $request->file($input)->store('signatures', 'local');
                if (! $path) throw new \RuntimeException('File tanda tangan gagal disimpan.');
                $newFiles[] = $path;
                $attributes[$column] = $path;
            }
            $signatory->update($attributes);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($newFiles);
            throw $exception;
        }

        return redirect()->route('admin.signatories.index')->with('success', 'Data penanda tangan berhasil diperbarui.');
    }

    public function destroy(Signatory $signatory)
    {
        if (OperationalDocument::where('signatory_id', $signatory->id)->exists()) {
            return redirect()->route('admin.signatories.index')->with('error', 'Penanda tangan tidak dapat dihapus karena masih digunakan dalam dokumen.');
        }
        // Keep the stored images as a recoverable backup after deleting the master record.
        try {
            $signatory->delete();
        } catch (\Illuminate\Database\QueryException $exception) {
            if (OperationalDocument::where('signatory_id', $signatory->id)->exists()) {
                return redirect()->route('admin.signatories.index')->with('error', 'Penanda tangan tidak dapat dihapus karena masih digunakan dalam dokumen.');
            }
            throw $exception;
        }
        return redirect()->route('admin.signatories.index')->with('success', 'Penanda tangan berhasil dihapus. File gambar tetap tersimpan sebagai cadangan.');
    }
}
