<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Session;
use App\Helpers\Paginator;
use App\Models\Transaction;
use App\Services\ReportService;
use App\Traits\TransactionPagesTrait;

class CashierController extends BaseController
{
    use TransactionPagesTrait;

    protected function navigation(): array
    {
        return [
            'home'         => 'Dashboard',
            'transactions' => 'Transactions',
            'queue'        => 'Payment Processing',
            'history'      => 'Payment History',
            'reports'      => 'Sales Reports',
            'remittance'   => 'Remittance',
            'account'      => 'My Account',
        ];
    }

    protected function basePath(): string
    {
        return 'cashier/index.php';
    }

    protected function badges(): array
    {
        return ['queue' => $this->app['transactions']->awaitingPayment()];
    }

    protected function routes(): array
    {
        return [
            'home'         => ['home', 'process_payment'],
            'transactions' => ['transactions', 'view_transactions'],
            'view'         => ['view', 'view_transactions', 'transactions'],
            'release'      => ['release', 'release_vehicle', 'transactions'],
            'queue'        => ['queue', 'process_payment'],
            'pay'          => ['pay', 'process_payment', 'queue'],
            'pay_post'     => ['payPost', 'process_payment', 'queue'],
            'reject'       => ['rejectEwallet', 'process_payment', 'queue'],
            'history'      => ['history', 'view_payments'],
            'receipt'      => ['receipt', 'view_payments', 'history'],
            'reports'      => ['reports', 'cashier_reports'],
            'remittance'   => ['remittance', 'submit_remittance'],
            'remit_create' => ['remitCreate', 'submit_remittance', 'remittance'],
            'remit_submit' => ['remitSubmit', 'submit_remittance', 'remittance'],
            'account'      => ['account', null],
            'password'     => ['changePassword', null, 'account'],
            'username'     => ['changeUsername', null, 'account'],
        ];
    }

    protected function home(): void
    {
        $this->render('cashier/home', [
            'd'       => $this->app['reports']->cashierDashboard($this->user->getId()),
            'queue'   => $this->app['transactions']->paymentQueue([], 8),
            'newest'  => $this->app['transactions']->recentSubmissions(5),
            'recent'  => $this->app['transactions']->search([], $this->user, 6, 0)['rows'],
            'remits'  => $this->app['remittances']->history(['cashier_id' => $this->user->getId()], 5, 0)['rows'],
        ], 'Dashboard');
    }

    // ---------------------------------------------------------------- payment processing

    protected function queue(): void
    {
        $f = [];
        foreach (['q', 'arrangement', 'payment_status', 'from', 'to'] as $k) {
            $f[$k] = trim((string) ($_GET[$k] ?? ''));
        }
        $this->render('cashier/queue', ['rows' => $this->app['transactions']->paymentQueue($f), 'filters' => $f], 'Payment Processing');
    }

    protected function pay(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $t  = $this->app['transactions']->find($id);
        if ($t === null) {
            $this->notFound();
            return;
        }
        $this->render('cashier/pay', [
            't' => $t, 'payments' => $this->app['payments']->forTransaction($id),
            'idemKey' => bin2hex(random_bytes(12)),
        ], 'Process payment · ' . $t->getTxnNo());
    }

    protected function payPost(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $this->requirePost('pay', ['id' => $id]);
        $method = (string) ($_POST['method'] ?? '');
        try {
            $r = $this->app['payments']->receive(
                $id, $method, (float) ($_POST['amount'] ?? 0), (float) ($_POST['tendered'] ?? 0),
                (string) ($_POST['reference'] ?? ''), !empty($_POST['wallet_checked']), (string) ($_POST['idem_key'] ?? ''), $this->user
            );
            Session::flash($r['duplicate'] ? 'info' : 'success', $r['duplicate'] ? 'This payment was already saved. No second payment was created.' : 'Payment confirmed.');
            $this->redirect('receipt', ['id' => (int) $r['payment']['id'], 'new' => 1]);
        } catch (\InvalidArgumentException | \DomainException $e) {
            Session::flash('error', $e->getMessage());
            $this->redirect('pay', ['id' => $id]);
        }
    }

    protected function rejectEwallet(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $this->requirePost('pay', ['id' => $id]);
        $this->attempt(fn () => $this->app['payments']->rejectEwallet($id, (float) ($_POST['amount'] ?? 0), (string) ($_POST['reference'] ?? ''),
            (string) ($_POST['reason'] ?? ''), $this->user), 'The e-wallet payment was recorded as rejected. It does not count as collected.', 'pay', ['id' => $id]);
    }

    // ---------------------------------------------------------------- history and receipts

    protected function history(): void
    {
        $f = [];
        foreach (['q', 'method', 'status', 'from', 'to'] as $k) {
            $f[$k] = trim((string) ($_GET[$k] ?? ''));
        }
        $total = $this->app['payments']->history($f, 1, 0)['total'];
        $pager = new Paginator($total, 25);
        $this->render('shared/payments', ['filters' => $f, 'rows' => $this->app['payments']->history($f, $pager->perPage, $pager->offset)['rows'], 'pager' => $pager,
            'cashiers' => []], 'Payment History');
    }

    protected function receipt(): void
    {
        $r = $this->app['payments']->receipt((int) ($_GET['id'] ?? 0));
        if ($r === null) {
            $this->notFound();
            return;
        }
        $this->renderBare('shared/receipt', ['r' => $r, 'backUrl' => url($this->basePath()) . '?page=view&id=' . (int) $r['transaction_id'], 'justPaid' => !empty($_GET['new'])], 'Receipt ' . $r['receipt_no']);
    }

    // ---------------------------------------------------------------- reports and remittance

    protected function reports(): void
    {
        $date = (string) ($_GET['date'] ?? date('Y-m-d'));
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false ? $date : date('Y-m-d');
        $f = ReportService::filters($_GET, $date, $date);
        $this->render('cashier/reports', [
            'date' => $date, 'closing' => $this->app['reports']->dailyClosing($this->user->getId(), $date),
            'fin' => $this->app['reports']->financial($f), 'f' => $f,
            'payments' => $this->app['reports']->cashierPayments($this->user->getId(), $f['from'], $f['to']),
        ], 'Sales Reports');
    }

    protected function remittance(): void
    {
        $total = $this->app['remittances']->history(['cashier_id' => $this->user->getId()], 1, 0)['total'];
        $pager = new Paginator($total, 15);
        $this->render('cashier/remittance', [
            'available' => $this->app['remittances']->availableCash($this->user->getId()),
            'shortage' => $this->app['remittances']->shortage($this->user->getId()),
            'unremitted' => $this->app['remittances']->unremitted($this->user->getId()),
            'rows' => $this->app['remittances']->history(['cashier_id' => $this->user->getId()], $pager->perPage, $pager->offset)['rows'], 'pager' => $pager,
            'closing' => $this->app['reports']->dailyClosing($this->user->getId(), date('Y-m-d')),
        ], 'Remittance');
    }

    protected function remitCreate(): void
    {
        $this->requirePost('remittance');
        $this->attempt(fn () => $this->app['remittances']->create($this->user, (float) ($_POST['amount'] ?? 0), (string) ($_POST['remarks'] ?? ''),
            ($_POST['mode'] ?? 'submit') === 'submit'), ($_POST['mode'] ?? 'submit') === 'submit' ? 'Remittance submitted to the Admin.' : 'Remittance saved as pending.', 'remittance');
    }

    protected function remitSubmit(): void
    {
        $this->requirePost('remittance');
        $this->attempt(fn () => $this->app['remittances']->submit((int) ($_POST['id'] ?? 0), $this->user), 'Remittance submitted to the Admin.', 'remittance');
    }
}
