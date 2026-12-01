<?php

namespace Tests\Feature;

use App\Http\Controllers\AppsSetController;
use App\Http\Middleware\EnsureAppsSetUnlocked;
use App\Models\User;
use App\Models\Role;
use App\Services\AppsSetAccess;
use App\Services\ApplicationLogReader;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AppsSetAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'array']);
    }

    private function request(string $path = '/database', string $method = 'GET', array $input = [], int $userId = 1): Request
    {
        $request = Request::create($path, $method, $input);
        $user = new User(['username' => 'admin']);
        $user->id = $userId;
        $request->setUserResolver(fn () => $user);
        $request->setLaravelSession(app('session')->driver());
        return $request;
    }

    public function test_protected_urls_require_password_and_remain_scoped_to_session_user(): void
    {
        $access = new AppsSetAccess();
        $request = $this->request('/database/users?page=2');
        $response = (new EnsureAppsSetUnlocked($access))->handle($request, fn () => response('passed'));
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(route('admin.apps-set.unlock'), $response->headers->get('Location'));
        $this->assertSame('/database/users?page=2', $request->session()->get('apps_set_return_to'));
        $access->unlock($request);
        $this->assertSame('passed', (new EnsureAppsSetUnlocked($access))->handle($request, fn () => response('passed'))->getContent());
        $otherUser = $this->request('/database', 'GET', [], 2);
        $this->assertFalse($access->unlocked($otherUser));
        $request->session()->put('apps_set_access', ['user_id' => 1, 'expires_at' => now()->subSecond()->timestamp]);
        $this->assertFalse($access->unlocked($request));
    }

    public function test_password_verification_and_explicit_lock(): void
    {
        $access = new AppsSetAccess();
        $request = $this->request('/apps-set/unlock', 'POST', ['apps_set_password' => 'wrong', 'apps_set_target' => 'log']);
        $controller = new AppsSetController();
        $controller->unlock($request, $access);
        $this->assertFalse($access->unlocked($request));
        $this->assertSame('/apps-set/log', $request->session()->get('apps_set_return_to'));
        $request->request->set('apps_set_password', hex2bin('536275243352433031323321'));
        $this->assertSame(url('/apps-set/log'), $controller->unlock($request, $access)->headers->get('Location'));
        $this->assertTrue($access->unlocked($request));
        $access->lock($request);
        $this->assertFalse($access->unlocked($request));
    }

    public function test_database_and_log_routes_are_admin_and_password_protected(): void
    {
        foreach (['admin.database.index', 'admin.database.show', 'admin.database.export', 'admin.apps-set.log'] as $name) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            $this->assertContains('role:Admin', $middleware, $name);
            $this->assertContains('apps-set.unlocked', $middleware, $name);
        }
        $this->assertContains('throttle:5,1', Route::getRoutes()->getByName('admin.apps-set.unlock.submit')->gatherMiddleware());
    }

    public function test_external_redirects_are_not_allowed(): void
    {
        $access = new AppsSetAccess();
        $this->assertTrue($access->isSafeLocalPath('/database/users?page=2'));
        foreach (['https://example.com', '//example.com', '/%5cexample.com', '/%2fexample.com', "/database\r\nLocation: https://example.com"] as $value) {
            $this->assertFalse($access->isSafeLocalPath($value));
        }
    }

    public function test_http_flow_requires_unlock_and_lock_revokes_access(): void
    {
        config(['cache.default' => 'array']);
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $admin = new User(['username' => 'admin']);
        $admin->id = 7;
        $admin->setRelation('role', new Role(['name' => 'Admin']));
        $this->actingAs($admin);
        $this->get('/apps-set/log')->assertRedirect(route('admin.apps-set.unlock'));
        $this->post('/apps-set/unlock', ['apps_set_password' => 'wrong'])->assertRedirect(route('admin.apps-set.unlock'));
        $this->get('/apps-set/log')->assertRedirect(route('admin.apps-set.unlock'));
        $this->post('/apps-set/unlock', ['apps_set_password' => hex2bin('536275243352433031323321')])->assertRedirect(url('/apps-set/log'));
        $this->mock(ApplicationLogReader::class)->shouldReceive('files')->once()->andReturn([]);
        $response = $this->get('/apps-set/log')->assertOk()->assertSee('Log Aplikasi');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->post('/apps-set/lock')->assertRedirect(route('admin.apps-set.unlock'));
        $this->get('/apps-set/log')->assertRedirect(route('admin.apps-set.unlock'));
    }
}
