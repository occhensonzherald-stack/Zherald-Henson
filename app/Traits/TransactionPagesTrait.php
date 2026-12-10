<?php
declare(strict_types=1);

namespace App\Traits;

use App\Core\Session;
use App\Helpers\Paginator;
use App\Models\Transaction;

/**
 * Transaction list, detail page and the actions on a transaction (progress, release, edit).
 * Used by all three roles. Each route is still protected by its own permission in the controller's routes(),
 * and every service call checks the permission again.
 */
trait TransactionPagesTrait
{
    /** Filters read from the query string for the transaction list. */
    protected function transactionFilters(): array
    {
        $in = static fn (string $k): string => trim((string) ($_GET[$k] ?? ''));
        $date = static fn (string $v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : '';
        return [
            'q' => $in('q'), 'status' => $in('status'), 'payment_status' => $in('payment_status'),
            'arrangement' => $in('arrangement'), 'method' => $in('method'), 'release_status' => $in('release_status'),
            'from' => $date($in('from')), 'to' => $date($in('to')), 'staff_id' => (int) ($_GET['staff_id'] ?? 0),
            'assigned_staff_id' => (int) ($_GET['assigned_staff_id'] ?? 0),
        ];
    }

    protected function transactions(): void
    {
        $filters = $this->transactionFilters();
        if ($this->user->getRole() === 'staff') {
            // Staff transaction lists default to jobs assigned to the signed-in washer.
            if (($_GET['scope'] ?? 'mine') === 'mine') {
                $filters['assigned_staff_id'] = $this->user->getId();
            }
        }
        $first  = $this->app['transactions']->search($filters, $this->user, 1, 0);
        $pager  = new Paginator($first['total'], 20);
        $result = $this->app['transactions']->search($filters, $this->user, $pager->perPage, $pager->offset);
        $this->render('shared/transactions', [
            'filters' => $filters, 'rows' => $result['rows'], 'pager' => $pager,
            'staffList' => $this->user->can('view_reports') ? $this->app['users']->byRole('staff') : [],
        ], 'Transactions');
    }

    protected function view(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $t  = $this->app['transactions']->find($id);
        if ($t === null) {
            $this->notFound();
            return;
        }
        $payments = $this->app['payments']->forTransaction($id);
        $this->render('shared/transaction', [
            't' => $t, 'payments' => $payments,
            'logs' => $this->user->can('view_logs') ? $this->app['logs']->forEntity('transaction', $id) : [],
            'staffList' => $this->user->can('transfer_assignment') ? $this->app['users']->byRole('staff') : [],
            'assignmentHistory' => $this->app['transactions']->assignmentHistory($id),
        ], $t->getTxnNo());
    }

    protected function progress(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $this->requirePost('view', ['id' => $id]);
        $to = (string) ($_POST['to'] ?? '');
        $this->attempt(
            fn () => $this->app['transactions']->changeStatus($id, $to, $this->user),
            $to === Transaction::STATUS_PROCESSING ? 'Washing started.' : 'Washing marked as completed.',
            'view', ['id' => $id]
        );
    }

    protected function release(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $this->requirePost('view', ['id' => $id]);
        $this->attempt(fn () => $this->app['release']->release($id, $this->user), 'Vehicle released.', 'view', ['id' => $id]);
    }

    protected function editTransaction(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $this->requirePost('view', ['id' => $id]);
        $this->attempt(fn () => $this->app['transactions']->adminEdit($id, (string) ($_POST['arrangement'] ?? ''), (string) ($_POST['notes'] ?? ''), $this->user),
            'Transaction updated.', 'view', ['id' => $id]);
    }
}
