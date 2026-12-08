<?php

declare(strict_types=1);

namespace Tests\Unit;

use flight\template\View;
use PHPUnit\Framework\TestCase;

class PhpViewTest extends TestCase
{
    public function testViewsRenderAsPhpAndEscapeDynamicLoginValues(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;

        $login = $view->fetch('auth/login', [
            'baseUrl' => '/',
            'authUser' => null,
            'csrfToken' => 'test-token',
            'error' => '<script>alert(1)</script>',
            'email' => 'test"<script>',
            'showDemoCredentials' => false,
        ]);
        $this->assertStringContainsString('<!DOCTYPE html>', $login);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $login);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $login);
        $this->assertStringContainsString('/assets/css/app.css', $login);

        foreach ([
            ['shop/catalogue', 'visiteur', 'catalogue'],
            ['shop/basket', 'utilisateur', 'panier'],
            ['shop/manager', 'gestionnaire', 'gestionnaire'],
            ['shop/admin', 'admin', 'admin'],
        ] as [$template, $role, $currentPage]) {
            $html = $view->fetch($template, [
                'baseUrl' => '/',
                'authUser' => ['name' => 'Compte test', 'role' => $role],
                'csrfToken' => 'test-token',
                'currentPage' => $currentPage,
            ]);

            $this->assertStringContainsString('<!DOCTYPE html>', $html);
            $this->assertStringContainsString('/assets/css/app.css', $html);
            $this->assertStringNotContainsString('{{', $html);
        }
    }

    public function testLoginShowsDemoCredentialsOnlyWhenEnabled(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;
        $data = [
            'baseUrl' => '/',
            'authUser' => null,
            'csrfToken' => 'test-token',
            'error' => null,
            'email' => '',
            'showDemoCredentials' => true,
        ];

        $login = $view->fetch('auth/login', $data);
        foreach ([
            'visiteur@example.test',
            'utilisateur@example.test',
            'gestionnaire@example.test',
            'admin@example.test',
            'Mot de passe pour chaque compte',
        ] as $credential) {
            $this->assertStringContainsString($credential, $login);
        }

        $data['showDemoCredentials'] = false;
        $login = $view->fetch('auth/login', $data);
        $this->assertStringNotContainsString('visiteur@example.test', $login);
    }
}
