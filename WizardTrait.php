<?php
declare(strict_types=1);

namespace App\Traits;

use App\Core\Session;
use App\Exceptions\ValidationException;
use App\Helpers\VehicleHelper;
use App\Models\Transaction;
use DomainException;
use InvalidArgumentException;

/**
 * The Staff transaction wizard.
 * All five steps live in one form, so moving between steps never loses data. Nothing becomes a real
 * transaction until submit() passes validation.
 */
trait WizardTrait
{
    protected function newToken(): string
    {
        return bin2hex(random_bytes(10));
    }

    /** Opens a blank wizard. */
    protected function wizard(): void
    {
        $this->renderWizard($this->app['transactions']->normalizeInput([]), $this->newToken(), [], false);
    }

    /** @param array<string,string[]> $errors messages grouped by step */
    protected function renderWizard(array $data, string $token, array $errors, bool $showFinal): void
    {
        $customer = null;
        if (!empty($data['customer']['id'])) {
            $customer = $this->app['customers']->find((int) $data['customer']['id']);
            if ($customer !== null) {
                $customer['vehicles'] = $this->app['vehicles']->forCustomer((int) $customer['id']);
            }
        }
        $this->render('staff/wizard', [
            'services'   => $this->app['catalog']->all(true),
            'pricing'    => $this->app['pricing']->clientConfig(),
            'form'       => $data,
            'token'      => $token,
            'errors'     => $errors,
            'showFinal'  => $showFinal,
            'preCustomer' => $customer,
            'vehicleTypes' => VehicleHelper::VEHICLE_TYPES,
            'motoClasses'  => VehicleHelper::MOTORCYCLE_CLASSES,
            'pageScripts'  => ['wizard.js'],
        ], 'New transaction');
        // wizard.js is loaded by the layout footer
    }

    protected function submitWizard(): void
    {
        $this->requirePost('new');
        $data  = $this->app['transactions']->normalizeInput($_POST);
        $token = (string) ($_POST['token'] ?? '');
        try {
            $result = $this->app['transactions']->submit($token, $data, $this->user);
            $t = $this->app['transactions']->find($result['id']);
            Session::flash($result['duplicate'] ? 'info' : 'success',
                $result['duplicate']
                    ? 'This transaction was already submitted: ' . $t->getTxnNo() . '. No duplicate was created.'
                    : $t->getTxnNo() . ' was submitted to the Cashier.');
            $this->redirect('view', ['id' => $result['id']]);
        } catch (ValidationException $e) {
            $this->renderWizard($data, $token, $e->errors(), true);
        } catch (InvalidArgumentException | DomainException $e) {
            $this->renderWizard($data, $token, ['general' => [$e->getMessage()]], true);
        }
    }

    /** JSON for the wizard's customer search box. */
    protected function lookup(): void
    {
        $this->json($this->app['customers']->lookup((string) ($_GET['q'] ?? '')));
    }
}
