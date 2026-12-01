<?php

namespace Tests\Feature;

use App\Http\Middleware\RoleMiddleware;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SignatoryManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        DB::purge('sqlite');
        Schema::create('signatories', function (Blueprint $table) { $table->id(); $table->string('name'); $table->string('signature_path'); $table->string('stamped_signature_path'); $table->timestamps(); });
        Schema::create('operational_documents', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('signatory_id')->nullable(); });
        Storage::fake('local');
        Storage::disk('local')->put('signatures/old.png', 'old');
        Storage::disk('local')->put('signatures/stamped.png', 'stamped');
        DB::table('signatories')->insert(['id' => 1, 'name' => 'Nama Lama', 'signature_path' => 'signatures/old.png', 'stamped_signature_path' => 'signatures/stamped.png']);
        $this->withoutMiddleware([Authenticate::class, RoleMiddleware::class, ValidateCsrfToken::class]);
    }

    public function test_edit_keeps_existing_images_when_no_replacements_are_uploaded(): void
    {
        $this->put('/master-tanda-tangan/1', ['name' => 'Nama Baru'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('signatories', ['id' => 1, 'name' => 'Nama Baru', 'signature_path' => 'signatures/old.png', 'stamped_signature_path' => 'signatures/stamped.png']);
    }

    public function test_edit_can_replace_one_image_without_deleting_the_old_file(): void
    {
        $this->put('/master-tanda-tangan/1', ['name' => 'Nama Baru', 'signature' => UploadedFile::fake()->image('baru.png')])->assertRedirect()->assertSessionHasNoErrors();
        $record = DB::table('signatories')->where('id', 1)->first();
        $this->assertNotSame('signatures/old.png', $record->signature_path);
        Storage::disk('local')->assertExists($record->signature_path);
        Storage::disk('local')->assertExists('signatures/old.png');
        $this->assertSame('signatures/stamped.png', $record->stamped_signature_path);
    }

    public function test_delete_is_blocked_if_used_by_any_document(): void
    {
        DB::table('operational_documents')->insert(['signatory_id' => 1]);
        $this->delete('/master-tanda-tangan/1')->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseHas('signatories', ['id' => 1]);
    }

    public function test_unused_signatory_can_be_removed_but_images_are_retained(): void
    {
        $this->delete('/master-tanda-tangan/1')->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseMissing('signatories', ['id' => 1]);
        Storage::disk('local')->assertExists('signatures/old.png');
    }
}
