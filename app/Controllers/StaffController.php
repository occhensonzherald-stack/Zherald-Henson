<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Traits\TransactionPagesTrait;
use App\Traits\WizardTrait;

class StaffController extends BaseController
{
    use TransactionPagesTrait;
    use WizardTrait;

    protected function navigation(): array
    {
        return [
            'home'         => 'Dashboard',
            'transactions' => 'Transactions',
            'customers'    => 'Customers',
            'account'      => 'My Account',
        ];
    }

    protected function basePath(): string
    {
        return 'staff/index.php';
    }

    protected function routes(): array
    {
        return [
            'home'         => ['home', 'view_transactions'],
            'new'          => ['wizard', 'create_transaction', 'transactions'],
            'submit'       => ['submitWizard', 'create_transaction', 'transactions'],
            'lookup'       => ['lookup', 'create_transaction'],
            'transactions' => ['transactions', 'view_transactions'],
            'view'         => ['view', 'view_transactions', 'transactions'],
            'progress'     => ['progress', 'update_progress', 'transactions'],
            'transfer'     => ['transferAssignment', 'transfer_assignment', 'transactions'],
            'customers'    => ['customers', 'view_customers'],
            'account'      => ['account', null],
            'password'     => ['changePassword', null, 'account'],
            'username'     => ['changeUsername', null, 'account'],
        ];
    }

    protected function home(): void
    {
        $svc = $this->app['transactions'];
        $all  = $svc->activeJobs($this->user->getId());
        $mine = $all;
        $this->render('staff/home', [
            'jobs'   => $all,
            'mineCount' => count($mine),
            'done'   => count(array_filter($all, static fn (array $r): bool => $r['status'] === 'completed' && $r['release_status'] !== 'released')),
            'processing' => count(array_filter($all, static fn (array $r): bool => $r['status'] === 'processing')),
            'waiting' => count(array_filter($all, static fn (array $r): bool => $r['status'] === 'pending')),
        ], 'Dashboard');
    }


    protected function transferAssignment(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $this->requirePost('view', ['id' => $id]);
        $this->attempt(
            fn () => $this->app['transactions']->transferWashingAssignment($id, (int) ($_POST['assigned_staff_id'] ?? 0), $this->user),
            'Washing assignment transferred and history recorded.', 'view', ['id' => $id]
        );
    }

    protected function customers(): void
    {
        $term = trim((string) ($_GET['q'] ?? ''));
        $this->render('shared/customers', [
            'rows' => $this->app['customers']->search($term), 'term' => $term, 'canManage' => false,
        ], 'Customers');
    }
}
