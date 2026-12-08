<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ShopPagesController;
use App\Utils\Config;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\TestCase;

class ShopPagesControllerTest extends TestCase
{
    public function testPageActionsRenderTheirStaticViews(): void
    {
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render'])
            ->getMock();

        $app->expects($this->exactly(4))
            ->method('render')
            ->withConsecutive(
                ['shop/catalogue', $this->viewData('catalogue')],
                ['shop/basket', $this->viewData('panier')],
                ['shop/manager', $this->viewData('gestionnaire')],
                ['shop/admin', $this->viewData('admin')]
            );

        $session = $this->createMock(Session::class);
        $session->method('get')->willReturnCallback(static function (string $key) {
            return $key === 'auth_user'
                ? ['name' => 'Compte test', 'role' => 'utilisateur']
                : 'token';
        });

        $controller = new ShopPagesController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session
        );
        $controller->catalogue();
        $controller->basket();
        $controller->manager();
        $controller->admin();
    }

    /**
     * @return array{baseUrl: string, authUser: array{name: string, role: string}, csrfToken: string, currentPage: string}
     */
    private function viewData(string $currentPage): array
    {
        return [
            'baseUrl' => '/',
            'authUser' => ['name' => 'Compte test', 'role' => 'utilisateur'],
            'csrfToken' => 'token',
            'currentPage' => $currentPage,
        ];
    }
}
