<?php

declare(strict_types=1);

use WorldSignal\Controllers\AuthController;
use WorldSignal\Controllers\CompanyController;
use WorldSignal\Controllers\HealthController;
use WorldSignal\Controllers\MeController;
use WorldSignal\Controllers\MetaController;
use WorldSignal\Middleware\CompanyScopeMiddleware;
use WorldSignal\Middleware\CsrfMiddleware;
use WorldSignal\Middleware\OriginCheckMiddleware;
use WorldSignal\Middleware\RequireAuthMiddleware;
use WorldSignal\Middleware\RequireRoleMiddleware;
use WorldSignal\Routing\Router;
use WorldSignal\Workspace\Role;

/**
 * API routes.
 *
 * Middleware per group (outermost first):
 *   public auth:  OriginCheck
 *   signed in:    OriginCheck -> RequireAuth -> Csrf
 *   company:      ... -> CompanyScope -> RequireRole (where needed)
 */
return static function (Router $router): void {
    $router->group('/api/v1', static function (Router $r): void {
        $r->get('/health', [HealthController::class, 'show'], 'health');
        $r->get('/meta', [MetaController::class, 'show'], 'meta');

        // Public authentication endpoints.
        $r->group('/auth', static function (Router $r): void {
            $r->post('/register', [AuthController::class, 'register'], 'auth.register');
            $r->post('/login', [AuthController::class, 'login'], 'auth.login');
        }, [OriginCheckMiddleware::class]);

        // Signed-in endpoints.
        $r->group('', static function (Router $r): void {
            $r->get('/auth/session', [AuthController::class, 'session'], 'auth.session');
            $r->post('/auth/logout', [AuthController::class, 'logout'], 'auth.logout');
            $r->post('/auth/logout-all', [AuthController::class, 'logoutAll'], 'auth.logout_all');
            $r->post('/me/active-company', [MeController::class, 'switchCompany'], 'me.active_company');

            // Endpoints that act inside the active company workspace.
            $r->group('/company', static function (Router $r): void {
                $admin = RequireRoleMiddleware::atLeast(Role::Admin);

                $r->get('', [CompanyController::class, 'show'], 'company.show');
                $r->patch('', [CompanyController::class, 'update'], 'company.update')->middleware($admin);
                $r->get('/members', [CompanyController::class, 'members'], 'company.members');
                $r->post('/members', [CompanyController::class, 'addMember'], 'company.members.add')->middleware($admin);
                $r->patch('/members/{id:[1-9][0-9]{0,18}}', [CompanyController::class, 'updateMember'], 'company.members.update')->middleware($admin);
                $r->delete('/members/{id:[1-9][0-9]{0,18}}', [CompanyController::class, 'removeMember'], 'company.members.remove')->middleware($admin);
            }, [CompanyScopeMiddleware::class]);
        }, [OriginCheckMiddleware::class, RequireAuthMiddleware::class, CsrfMiddleware::class]);
    });
};
