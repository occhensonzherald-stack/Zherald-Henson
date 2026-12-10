<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Session;
use App\Models\User;
use DomainException;
use InvalidArgumentException;

/**
 * Shared controller behavior: routing with a permission check on EVERY page, rendering inside the layout,
 * redirects, CSRF-protected POST handling and the "My Account" page every role has.
 *
 * Permissions are enforced here on the server. Hidden menu items are only a convenience.
 */
abstract class BaseController
{
    protected string $page = '';
    protected string $navKey = '';

    /** @param array<string,object> $app services built in app/wiring.php */
    public function __construct(protected array $app, protected User $user)
    {
    }

    /** @return array<string,array{0:string,1:?string,2?:string}> page => [method, permission or null, menu key to highlight] */
    abstract protected function routes(): array;

    /** @return array<string,string> menu key => label */
    abstract protected function navigation(): array;

    /** Entry file of the module, e.g. "admin/index.php". */
    abstract protected function basePath(): string;

    /** @return array<string,int> menu key => number shown as a badge */
    protected function badges(): array
    {
        return [];
    }

    public function handle(string $page): void
    {
        $page   = $page === '' ? $this->defaultPage() : $page;
        $routes = $this->routes();
        if (!isset($routes[$page])) {
            $this->notFound();
            return;
        }
        [$method, $permission] = $routes[$page] + [1 => null];
        $this->page   = $page;
        $this->navKey = $routes[$page][2] ?? $page;
        if ($permission !== null && !$this->user->can($permission)) {
            $this->forbidden();
            return;
        }
        $this->$method();
    }

    protected function render(string $view, array $data = [], string $title = ''): void
    {
        $data += [
            'user'     => $this->user,
            'title'    => $title,
            'nav'      => $this->navigation(),
            'badges'   => $this->badges(),
            'basePath' => $this->basePath(),
            'page'     => $this->page,
            'navKey'   => $this->navKey,
            'flash'    => Session::pullFlash(),
            'settings' => $this->app['settings'],
        ];
        extract($data, EXTR_SKIP);
        $viewFile = __DIR__ . '/../../views/' . $view . '.php';

        require __DIR__ . '/../../views/layout/header.php';
        require $viewFile;
        require __DIR__ . '/../../views/layout/footer.php';
    }

    /** A page that prints on its own (receipts): no sidebar, only the view. */
    protected function renderBare(string $view, array $data = [], string $title = ''): void
    {
        $data += ['user' => $this->user, 'title' => $title, 'settings' => $this->app['settings'], 'flash' => Session::pullFlash()];
        extract($data, EXTR_SKIP);
        require __DIR__ . '/../../views/' . $view . '.php';
    }

    protected function redirect(string $page, array $query = []): never
    {
        $query = ['page' => $page] + $query;
        header('Location: ' . url($this->basePath()) . '?' . http_build_query($query));
        exit;
    }

    /** Stops the request unless it is a POST with a valid CSRF token. */
    protected function requirePost(string $backPage = '', array $backQuery = []): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Session::verifyCsrf($_POST['_token'] ?? null)) {
            Session::flash('error', 'The form expired. Please try again.');
            $this->redirect($backPage !== '' ? $backPage : $this->defaultPage(), $backQuery);
        }
    }

    protected function defaultPage(): string
    {
        return (string) array_key_first($this->navigation());
    }

    protected function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    protected function notFound(): void
    {
        http_response_code(404);
        $this->render('shared/not_found', [], 'Page not found');
    }

    protected function forbidden(): void
    {
        http_response_code(403);
        $this->render('shared/forbidden', [], 'Not allowed');
    }

    /** Runs a state-changing action; shows the service's message on a business-rule error. */
    protected function attempt(callable $action, string $success, string $backPage, array $backQuery = []): void
    {
        try {
            $action();
            if ($success !== '') {
                Session::flash('success', $success);
            }
        } catch (InvalidArgumentException | DomainException $e) {
            Session::flash('error', $e->getMessage());
        }
        $this->redirect($backPage, $backQuery);
    }

    // ---------------------------------------------------------------- My Account (every role)

    protected function account(): void
    {
        $this->render('shared/account', [], 'My Account');
    }

    protected function changeUsername(): void
    {
        $this->requirePost('account');
        $this->attempt(fn () => $this->app['users']->changeOwnUsername($this->user, (string) ($_POST['username'] ?? '')),
            'Your username was updated. Use it the next time you sign in.', 'account');
    }

    protected function changePassword(): void
    {
        $this->requirePost('account');
        $this->attempt(fn () => $this->app['users']->changeOwnPassword(
            $this->user, (string) ($_POST['current'] ?? ''), (string) ($_POST['new'] ?? ''), (string) ($_POST['confirm'] ?? '')
        ), 'Your password was changed.', 'account');
    }
}
