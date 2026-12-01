<?php

namespace Tests\Feature;

use App\Http\Middleware\RoleMiddleware;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EditUserPasswordTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) { $table->id(); $table->string('username')->unique(); $table->string('password'); $table->integer('role_id'); $table->timestamps(); });
        Schema::create('user_profiles', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->integer('activity_id')->nullable(); $table->integer('group_id')->nullable(); $table->integer('unit_id')->nullable(); });
        DB::table('users')->insert(['id' => 1, 'username' => 'respondent', 'password' => Hash::make('old'), 'role_id' => 1]);
        DB::table('user_profiles')->insert(['user_id' => 1, 'activity_id' => 1, 'group_id' => 8, 'unit_id' => 2]);
        $this->withoutMiddleware([Authenticate::class, RoleMiddleware::class, ValidateCsrfToken::class]);
    }

    public function test_password_update_preserves_profile_and_is_hashed(): void
    {
        $this->put('/datauser/1/updatepassword', ['username' => 'respondent', 'password' => 'newpassword'])
            ->assertRedirect(route('admin.datauser'))->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('newpassword', DB::table('users')->where('id', 1)->value('password')));
        $this->assertDatabaseHas('user_profiles', ['user_id' => 1, 'activity_id' => 1, 'group_id' => 8, 'unit_id' => 2]);
    }

    public function test_password_view_does_not_request_group_or_unit_endpoints(): void
    {
        $view = file_get_contents(resource_path('views/admin/edit/editpassword.blade.php'));
        $this->assertStringNotContainsString('/get-units/', $view);
        $this->assertStringNotContainsString('/get-groups/', $view);
    }
}
