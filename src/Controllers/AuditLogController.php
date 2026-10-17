<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\AuditLogRepository;

/**
 * Bitácora de auditoría (solo admin): lista de eventos con filtro por
 * acción y paginación. La escritura es vía Audit::log desde cada controller.
 */
final class AuditLogController extends Controller
{
    public function __construct(
        Auth $auth,
        private AuditLogRepository $logs,
    ) {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('view.audit_log')) {
            return $deny;
        }

        $action = trim((string) $request->query('action', ''));
        $page = max(1, (int) $request->query('page', '1'));

        $result = $this->logs->paginate($action !== '' ? $action : null, $page);

        return $this->render('audit/index', [
            'title' => 'Bitácora de auditoría',
            'result' => $result,
            'actions' => $this->logs->distinctActions(),
            'currentAction' => $action,
        ]);
    }
}
