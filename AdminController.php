<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Session;
use App\Helpers\Paginator;
use App\Services\ReportService;
use App\Traits\TransactionPagesTrait;
use App\Traits\WizardTrait;

/**
 * Admin module: financial overview, reports, remittance verification, catalogue, users, settings and logs.
 * Admin can also create transactions (same wizard as Staff) but cannot receive payments.
 */
class AdminController extends BaseController
{
    use TransactionPagesTrait;
    use WizardTrait;

    protected function navigation(): array
    {
        return [
            'home'         => 'Dashboard',
            'transactions' => 'Transactions',
            'payments'     => 'Payments',
            'remittances'  => 'Remittances',
            'customers'    => 'Customers',
            'reports'      => 'Reports',
            'services'     => 'Services & Prices',
            'users'        => 'Users',
            'settings'     => 'Settings',
            'logs'         => 'Activity Logs',
            'account'      => 'My Account',
        ];
    }

    protected function basePath(): string
    {
        return 'admin/index.php';
    }

    protected function badges(): array
    {
        return ['remittances' => (int) $this->app['remittances']->history(['status' => 'submitted'], 1, 0)['total']];
    }

    protected function routes(): array
    {
        return [
            'home'          => ['home', 'view_reports'],
            // transactions
            'transactions'  => ['transactions', 'view_transactions'],
            'view'          => ['view', 'view_transactions', 'transactions'],
            'new'           => ['wizard', 'create_transaction', 'transactions'],
            'submit'        => ['submitWizard', 'create_transaction', 'transactions'],
            'lookup'        => ['lookup', 'create_transaction'],
            'transfer'      => ['transferAssignment', 'transfer_assignment', 'transactions'],
            'edit'          => ['editTransaction', 'edit_transaction', 'transactions'],
            'release'       => ['release', 'release_vehicle', 'transactions'],
            // money
            'payments'      => ['payments', 'view_payments'],
            'receipt'       => ['receipt', 'view_payments', 'payments'],
            'remittances'   => ['remittances', 'view_remittances'],
            'remit_review'  => ['remitReview', 'verify_remittance', 'remittances'],
            'reports'       => ['reports', 'view_reports'],
            'export'        => ['export', 'view_reports', 'reports'],
            // customers
            'customers'     => ['customers', 'view_customers'],
            'customer'      => ['customer', 'manage_customers', 'customers'],
            'customer_save' => ['customerSave', 'manage_customers', 'customers'],
            'vehicle_save'  => ['vehicleSave', 'manage_customers', 'customers'],
            // configuration
            'services'      => ['services', 'manage_services'],
            'service_save'  => ['serviceSave', 'manage_services', 'services'],
            'service_prices' => ['servicePrices', 'manage_services', 'services'],
            'service_toggle' => ['serviceToggle', 'manage_services', 'services'],
            'users'         => ['users', 'manage_users'],
            'user_create'   => ['userCreate', 'manage_users', 'users'],
            'user_update'   => ['userUpdate', 'manage_users', 'users'],
            'user_toggle'   => ['userToggle', 'manage_users', 'users'],
            'user_password' => ['userPassword', 'manage_users', 'users'],
            'settings'      => ['settings', 'manage_settings'],
            'settings_save' => ['settingsSave', 'manage_settings', 'settings'],
            'logs'          => ['logs', 'view_logs'],
            'account'       => ['account', null],
            'password'      => ['changePassword', null, 'account'],
            'username'      => ['changeUsername', null, 'account'],
        ];
    }

    protected function today(): array
    {
        return ReportService::filters([], date('Y-m-d'), date('Y-m-d'));
    }

    // ---------------------------------------------------------------- dashboard

    protected function home(): void
    {
        $r = $this->app['reports'];
        $month = ReportService::filters([], date('Y-m-01'), date('Y-m-d'));
        $this->render('admin/home', [
            'today' => $r->financial($this->today()),
            'month' => $r->financial($month),
            'series' => $r->series(ReportService::filters(['group' => 'day'], date('Y-m-d', strtotime('-13 days')), date('Y-m-d'))),
            'popular' => $r->popularServices($month, 5),
            'pending' => $this->app['remittances']->history(['status' => 'submitted'], 8, 0)['rows'],
            'outstanding' => $r->outstandingList(['staff_id' => null], 6),
            'cashiers' => $r->cashierCollections($this->today()),
            'counts' => $r->statusCounts($this->today()),
        ], 'Dashboard');
    }

    // ---------------------------------------------------------------- payments and remittances

    protected function payments(): void
    {
        $f = [];
        foreach (['q', 'method', 'status', 'from', 'to', 'cashier_id'] as $k) {
            $f[$k] = trim((string) ($_GET[$k] ?? ''));
        }
        $svc = $this->app['payments'];
        $pager = new Paginator($svc->history($f, 1, 0)['total'], 25);
        $cashiers = [];
        foreach ($this->app['users']->byRole('cashier') as $c) {
            $cashiers[(int) $c['id']] = $c['full_name'];
        }
        $this->render('shared/payments', ['filters' => $f, 'rows' => $svc->history($f, $pager->perPage, $pager->offset)['rows'], 'pager' => $pager, 'cashiers' => $cashiers], 'Payments');
    }

    protected function receipt(): void
    {
        $r = $this->app['payments']->receipt((int) ($_GET['id'] ?? 0));
        if ($r === null) {
            $this->notFound();
            return;
        }
        $this->renderBare('shared/receipt', ['r' => $r, 'backUrl' => url($this->basePath()) . '?page=view&id=' . (int) $r['transaction_id'], 'justPaid' => false], 'Receipt ' . $r['receipt_no']);
    }

    protected function remittances(): void
    {
        $f = [];
        foreach (['status', 'from', 'to', 'cashier_id'] as $k) {
            $f[$k] = trim((string) ($_GET[$k] ?? ''));
        }
        $svc = $this->app['remittances'];
        $pager = new Paginator($svc->history($f, 1, 0)['total'], 20);
        $open = null;
        $openId = (int) ($_GET['id'] ?? 0);
        if ($openId > 0) {
            $open = $svc->find($openId);
        }
        $this->render('admin/remittances', [
            'filters' => $f, 'rows' => $svc->history($f, $pager->perPage, $pager->offset)['rows'], 'pager' => $pager,
            'open' => $open, 'openPayments' => $open ? $svc->payments($openId) : [],
            'unremitted' => $svc->unremitted(), 'cashiers' => $this->app['users']->byRole('cashier'),
        ], 'Remittances');
    }

    protected function remitReview(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $this->requirePost('remittances', ['id' => $id]);
        $verify = ($_POST['decision'] ?? '') === 'verify';
        $this->attempt(fn () => $this->app['remittances']->review($id, $verify, (string) ($_POST['remarks'] ?? ''), $this->user),
            $verify ? 'Remittance verified. The cash is now counted as received.' : 'Remittance rejected. The cashier has been notified on their page.', 'remittances');
    }

    // ---------------------------------------------------------------- reports

    protected function transferAssignment(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $this->requirePost('view', ['id' => $id]);
        $this->attempt(
            fn () => $this->app['transactions']->transferWashingAssignment($id, (int) ($_POST['assigned_staff_id'] ?? 0), $this->user),
            'Washing assignment transferred and history recorded.', 'view', ['id' => $id]
        );
    }

    protected function reports(): void
    {
        $f = ReportService::filters($_GET, date('Y-m-01'), date('Y-m-d'));
        $tab = in_array($_GET['tab'] ?? '', ['sales', 'cashiers', 'staff', 'payments', 'outstanding', 'remittances', 'services'], true) ? $_GET['tab'] : 'sales';
        $r = $this->app['reports'];
        $data = ['f' => $f, 'tab' => $tab, 'fin' => $r->financial($f), 'staffList' => $this->app['users']->byRole('staff'), 'cashierList' => $this->app['users']->byRole('cashier')];
        $range = ['from' => $f['from'], 'to' => $f['to']];
        switch ($tab) {
            case 'sales':
                $data['series'] = $r->series($f);
                $data['counts'] = $r->statusCounts($f);
                break;
            case 'cashiers':
                $data['rows'] = $r->cashierCollections($f);
                break;
            case 'staff':
                $data['rows'] = $r->staffTransactions($f);
                break;
            case 'payments':
                $q = ['from' => $f['from'], 'to' => $f['to'], 'method' => $f['method'], 'cashier_id' => $f['cashier_id'] ?? ''];
                $data['rows'] = $this->app['payments']->history($q, 300, 0)['rows'];
                break;
            case 'outstanding':
                $data['rows'] = $r->outstandingList($f, 200);
                break;
            case 'remittances':
                $data['rows'] = $this->app['remittances']->history($range + ['cashier_id' => $f['cashier_id']], 300, 0)['rows'];
                break;
            case 'services':
                $data['rows'] = $r->popularServices($f, 15);
                break;
        }
        $this->render('admin/reports', $data, 'Reports');
    }

    /** CSV of the sales table for the chosen period (formula characters are neutralised in the service). */
    protected function export(): void
    {
        $f = ReportService::filters($_GET, date('Y-m-01'), date('Y-m-d'));
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="washhub-sales-' . $f['from'] . '_to_' . $f['to'] . '.csv"');
        foreach ($this->app['reports']->csvLines($f, $this->app['transactions'], $this->user) as $line) {
            echo $line;
        }
    }

    // ---------------------------------------------------------------- customers

    protected function customers(): void
    {
        $term = trim((string) ($_GET['q'] ?? ''));
        $this->render('shared/customers', ['rows' => $this->app['customers']->search($term), 'term' => $term, 'canManage' => $this->user->can('manage_customers')], 'Customers');
    }

    protected function customer(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $c = $this->app['customers']->find($id);
        if ($c === null) {
            $this->notFound();
            return;
        }
        $history = $this->app['transactions']->search(['customer_id' => $id], $this->user, 50, 0)['rows'];
        $this->render('admin/customer', ['c' => $c, 'vehicles' => $this->app['vehicles']->forCustomer($id), 'history' => $history], $c['full_name']);
    }

    protected function customerSave(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $this->requirePost('customer', ['id' => $id]);
        $this->attempt(fn () => $this->app['customers']->update($id, $_POST, $this->user->getId()), 'Customer updated. Past transactions keep what was recorded at the time.', 'customer', ['id' => $id]);
    }

    protected function vehicleSave(): void
    {
        $cid = (int) ($_POST['customer_id'] ?? 0);
        $this->requirePost('customer', ['id' => $cid]);
        $this->attempt(fn () => $this->app['vehicles']->update((int) ($_POST['id'] ?? 0), $_POST, $this->user->getId()), 'Vehicle updated. Past transactions keep their own snapshot.', 'customer', ['id' => $cid]);
    }

    // ---------------------------------------------------------------- services and prices

    protected function services(): void
    {
        $edit = (int) ($_GET['edit'] ?? 0);
        $cat = $this->app['catalog'];
        $this->render('admin/services', ['services' => $cat->all(), 'sizePrices' => $cat->sizePrices(), 'editing' => $edit ? $cat->find($edit) : null], 'Services & Prices');
    }

    protected function serviceSave(): void
    {
        $this->requirePost('services');
        $id = (int) ($_POST['id'] ?? 0) ?: null;
        try {
            $this->app['catalog']->save($_POST, $this->user->getId(), $id);
            Session::flash('success', $id ? 'Service updated.' : 'Service added.');
            $this->redirect('services');
        } catch (\InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
            $this->redirect('services', $id ? ['edit' => $id] : []);
        }
    }

    protected function servicePrices(): void
    {
        $this->requirePost('services');
        $this->attempt(fn () => $this->app['catalog']->saveSizePrices((int) ($_POST['id'] ?? 0), (array) ($_POST['price'] ?? []), $this->user->getId()),
            'Prices updated. Existing transactions keep the prices they were billed at.', 'services');
    }

    protected function serviceToggle(): void
    {
        $this->requirePost('services');
        $this->attempt(fn () => $this->app['catalog']->toggle((int) ($_POST['id'] ?? 0), $this->user->getId()), 'Service availability changed.', 'services');
    }

    // ---------------------------------------------------------------- users

    protected function users(): void
    {
        $this->render('admin/users', ['users' => $this->app['users']->all(), 'roles' => \App\Models\User::roles()], 'Users');
    }

    protected function userCreate(): void
    {
        $this->requirePost('users');
        $this->attempt(fn () => $this->app['users']->create($_POST, $this->user->getId()), 'Account created.', 'users');
    }

    protected function userUpdate(): void
    {
        $this->requirePost('users');
        $this->attempt(fn () => $this->app['users']->update((int) ($_POST['id'] ?? 0), (string) ($_POST['full_name'] ?? ''), (string) ($_POST['role'] ?? ''), $this->user->getId()), 'Account updated.', 'users');
    }

    protected function userToggle(): void
    {
        $this->requirePost('users');
        $this->attempt(fn () => $this->app['users']->toggle((int) ($_POST['id'] ?? 0), $this->user->getId()), 'Account status changed.', 'users');
    }

    protected function userPassword(): void
    {
        $this->requirePost('users');
        $this->attempt(fn () => $this->app['users']->resetPassword((int) ($_POST['id'] ?? 0), (string) ($_POST['password'] ?? ''), $this->user->getId()), 'Password reset.', 'users');
    }

    // ---------------------------------------------------------------- settings and logs

    protected function settings(): void
    {
        $this->render('admin/settings', [], 'Settings');
    }

    protected function settingsSave(): void
    {
        $this->requirePost('settings');
        $this->attempt(fn () => $this->app['settings']->save($_POST, $_FILES, $this->user->getId()), 'Settings saved.', 'settings');
    }

    protected function logs(): void
    {
        $f = [];
        foreach (['q', 'user_id', 'from', 'to'] as $k) {
            $f[$k] = trim((string) ($_GET[$k] ?? ''));
        }
        $svc = $this->app['logs'];
        $pager = new Paginator($svc->total($f), 50);
        $this->render('admin/logs', ['filters' => $f, 'entries' => $svc->recent($f, $pager->perPage, $pager->offset), 'pager' => $pager, 'users' => $this->app['users']->all()], 'Activity Logs');
    }
}
