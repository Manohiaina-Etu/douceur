<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\AuditLog;
use DateTimeImmutable;
use flight\database\SimplePdo;
use flight\Engine;

class AuditLogController
{
    private const PAGE_SIZE = 25;

    /** @var Engine */
    private $app;

    /** @var AuditLog */
    private $auditLog;

    public function __construct(Engine $app, SimplePdo $db)
    {
        $this->app = $app;
        $this->auditLog = new AuditLog($db);
    }

    public function index(): void
    {
        $query = $this->app->request()->query->getData();
        $actions = $this->auditLog->actions();
        $users = $this->auditLog->usersForFilter();
        /** @var array{action?:string,user_id?:int,from_date?:string,to_date?:string} $filters */
        $filters = [];
        $formValues = ['action' => '', 'user_id' => '', 'from_date' => '', 'to_date' => ''];
        $filterErrors = [];

        $action = $this->queryString($query, 'action');
        if ($action !== '') {
            if (in_array($action, $actions, true)) {
                $filters['action'] = $action;
                $formValues['action'] = $action;
            } else {
                $filterErrors[] = 'Le filtre d’action est invalide.';
            }
        }

        $userIdValue = $this->queryString($query, 'user_id');
        if ($userIdValue !== '') {
            $userId = filter_var($userIdValue, FILTER_VALIDATE_INT);
            $knownUserIds = array_map(static function (array $user): int {
                return (int) $user['id'];
            }, $users);
            if (is_int($userId) && in_array($userId, $knownUserIds, true)) {
                $filters['user_id'] = $userId;
                $formValues['user_id'] = (string) $userId;
            } else {
                $filterErrors[] = 'Le filtre utilisateur est invalide.';
            }
        }

        foreach (['from_date', 'to_date'] as $dateField) {
            $dateValue = $this->queryString($query, $dateField);
            if ($dateValue === '') {
                continue;
            }
            if ($this->isValidDate($dateValue)) {
                $filters[$dateField] = $dateValue;
                $formValues[$dateField] = $dateValue;
            } else {
                $filterErrors[] = 'Saisissez des dates valides au format AAAA-MM-JJ.';
            }
        }
        if (isset($filters['from_date'], $filters['to_date'])
            && $filters['from_date'] > $filters['to_date']
        ) {
            unset($filters['from_date'], $filters['to_date']);
            $formValues['from_date'] = '';
            $formValues['to_date'] = '';
            $filterErrors[] = 'La date de début doit précéder la date de fin.';
        }

        $requestedPage = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT);
        $requestedPageNumber = is_int($requestedPage) && $requestedPage > 0 ? $requestedPage : 1;
        $result = $this->auditLog->page($filters, $requestedPageNumber, self::PAGE_SIZE);
        $page = $result['page'];
        $totalPages = max(1, (int) ceil($result['total'] / self::PAGE_SIZE));

        $this->app->render('admin/audit_log', [
            'logs' => $result['rows'],
            'actions' => $actions,
            'users' => $users,
            'filters' => $formValues,
            'filterErrors' => $filterErrors,
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $result['total'],
            'paginationQuery' => http_build_query($filters),
        ]);
    }

    /** @param array<string,mixed> $query */
    private function queryString(array $query, string $key): string
    {
        return isset($query[$key]) && is_string($query[$key]) ? trim($query[$key]) : '';
    }

    private function isValidDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        return $date !== false
            && $date->format('Y-m-d') === $value
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
    }
}
