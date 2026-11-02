<?php

use App\Http\Controllers\CertificateController;
use Illuminate\Container\Container;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CertificateControllerTest extends TestCase
{
    private $previousContainer;
    private $previousFacadeApplication;

    protected function setUp(): void
    {
        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApplication = Facade::getFacadeApplication();
        $app = new Application(dirname(__DIR__, 2));
        $app->instance('encrypter', new Encrypter(random_bytes(32), 'AES-256-CBC'));
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->previousFacadeApplication);
        Container::setInstance($this->previousContainer);
    }

    public function test_device_token_is_url_safe_and_round_trips(): void
    {
        $token = CertificateController::encryptId(12345);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $token);
        $this->assertSame('12345', CertificateController::decryptToken($token));
        $this->assertNotSame($token, CertificateController::encryptId(12345));
        $this->assertNull(CertificateController::decryptToken('invalid-token'));
        $this->assertNull(CertificateController::decryptToken(substr($token, 0, -12)));
        $this->assertNull(CertificateController::decryptToken(CertificateController::encryptId('not-a-device-id')));
    }

    public function test_download_requires_device_view_permission(): void
    {
        $controller = new CertificateController();
        $property = new ReflectionProperty($controller, 'user');
        $property->setAccessible(true);
        $property->setValue($controller, new class {
            public function perm($resource, $action) { return false; }
            public function accessibleDevices() { throw new RuntimeException('Must not query devices'); }
        });
        try {
            $controller->download(1);
            $this->fail('Download should be forbidden');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_download_uses_accessible_devices_scope(): void
    {
        $controller = new CertificateController();
        $property = new ReflectionProperty($controller, 'user');
        $property->setAccessible(true);
        $property->setValue($controller, new class {
            public function perm($resource, $action) { return true; }
            public function isAdmin() { return true; }
            public function accessibleDevices() {
                return new class {
                    public function with($relations) { return $this; }
                    public function findOrFail($id) { throw new Illuminate\Database\Eloquent\ModelNotFoundException(); }
                };
            }
        });
        $this->expectException(Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $controller->download(999);
    }
}
