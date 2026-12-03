<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Audience;
use App\Models\Group;
use App\Models\Notification;
use App\Models\NotificationAudience;
use App\Models\NotificationReceiver;
use App\Models\Role;
use App\Models\User;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\SessionInterface;
use Core\Security\CsrfTokenManager;
use Core\View\ViewFactory;
use Core\Support\Date as SupportDate;
use Core\Support\Json;
use DateTimeImmutable;
use InvalidArgumentException;

final class NotificationManagementController extends Controller
{
    private const TYPES = ['info', 'success', 'warning', 'alert', 'danger', 'pending', 'system'];
    private const STATUSES = ['all', 'draft', 'scheduled', 'sent', 'expired'];
    private const SORTS = ['newest', 'oldest', 'sent', 'scheduled'];
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
    ) {}

    public function index(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);

        $filters = $request->only([
            'q',
            'creator',
            'status',
            'type',
            'audience',
            'date_from',
            'date_to',
            'sort',
            'page',
            'perPage',
        ]);
        $search = mb_substr(trim((string) ($filters['q'] ?? '')), 0, 100);
        $creator = mb_substr(trim((string) ($filters['creator'] ?? '')), 0, 100);
        $status = in_array(($filters['status'] ?? 'all'), self::STATUSES, true)
            ? (string) $filters['status']
            : 'all';
        $type = in_array(($filters['type'] ?? ''), self::TYPES, true) ? (string) $filters['type'] : '';
        $audienceType = in_array(
            ($filters['audience'] ?? ''),
            [Audience::USER, Audience::ROLE, Audience::GROUP, Audience::BROADCAST],
            true
        ) ? (string) $filters['audience'] : '';
        $dateFrom = $this->filterDate($filters['date_from'] ?? null);
        $dateTo = $this->filterDate($filters['date_to'] ?? null);
        $sort = in_array(($filters['sort'] ?? 'newest'), self::SORTS, true) ? (string) $filters['sort'] : 'newest';
        $page = min(100000, max(1, (int) ($filters['page'] ?? 1)));
        $perPage = in_array((int) ($filters['perPage'] ?? 10), [5, 10, 25, 50, 100], true)
            ? (int) ($filters['perPage'] ?? 10)
            : 10;
        $canCreate = $this->canCreate($user);
        $canSend = $this->canSend($user);
        $canConfigureAudiences = $canCreate || $canSend;
        $now = date('Y-m-d H:i:s');

        $query = Notification::table('notifications as n')
            ->leftJoin('users as u', 'u.id', '=', 'n.created_by')
            ->whereNull('n.deleted_at')
            ->select(
                'n.id',
                'n.type',
                'n.data',
                'n.created_by',
                'n.scheduled_at',
                'n.sent_at',
                'n.expires_at',
                'n.created_at',
                'u.name as creator_name',
            );

        if (!$user->isSuper()) {
            $query->where('n.created_by', '=', $user->getKey());
        } elseif ($creator !== '') {
            $query->where(function ($filterQuery) use ($creator): void {
                if (ctype_digit($creator)) {
                    $filterQuery->where('u.id', '=', (int) $creator)
                        ->orWhere('u.name', 'LIKE', '%' . $creator . '%')
                        ->orWhere('u.username', 'LIKE', '%' . $creator . '%');
                } else {
                    $filterQuery->where('u.name', 'LIKE', '%' . $creator . '%')
                        ->orWhere('u.username', 'LIKE', '%' . $creator . '%');
                }
            });
        }

        if ($search !== '') {
            $query->where('n.data', 'LIKE', '%' . $search . '%');
        }

        match ($status) {
            'draft' => $query->whereNull('n.sent_at')->whereNull('n.scheduled_at'),
            'scheduled' => $query->whereNull('n.sent_at')->whereNotNull('n.scheduled_at'),
            'sent' => $query->whereNotNull('n.sent_at'),
            'expired' => $query->whereNotNull('n.expires_at')->where('n.expires_at', '<=', $now),
            default => null,
        };

        if ($type !== '') {
            $query->where('n.type', '=', $type);
        }
        if ($dateFrom !== null) {
            $query->where('n.created_at', '>=', $dateFrom . ' 00:00:00');
        }
        if ($dateTo !== null) {
            $query->where('n.created_at', '<=', $dateTo . ' 23:59:59');
        }
        if ($audienceType !== '') {
            $matchingIds = array_map(
                'intval',
                NotificationAudience::table()->where('audience_type', '=', $audienceType)->pluck('notification_id')
            );
            if ($matchingIds === []) {
                $query->where('n.id', '=', 0); // aucun résultat
            } else {
                $query->whereIn('n.id', $matchingIds);
            }
        }

        match ($sort) {
            'oldest' => $query->orderBy('n.created_at', 'ASC'),
            'sent' => $query->orderBy('n.sent_at', 'DESC')->orderBy('n.created_at', 'DESC'),
            'scheduled' => $query->orderBy('n.scheduled_at', 'DESC')->orderBy('n.created_at', 'DESC'),
            default => $query->orderBy('n.created_at', 'DESC'),
        };

        $paginated = $query->paginate($page, $perPage);
        $items = $paginated->items();

        $allIds = array_map(static fn(Notification $n): int => (int) $n->getKey(), $items);
        $notificationIds = $canConfigureAudiences ? $allIds : [];
        $receiverStats = $this->receiverStats($allIds);

        $audienceRows = $notificationIds === []
            ? []
            : NotificationAudience::table()->whereIn('notification_id', $notificationIds)->get();
        $audienceMap = [];
        $userAudienceIds = [];
        foreach ($audienceRows as $audience) {
            $notificationId = (int) $audience->getAttribute('notification_id');
            $audienceMap[$notificationId] ??= $this->emptyAudience();
            $audienceId = $audience->targetId();
            match ($audience->type()) {
                Audience::USER => $audienceId !== null ? $userAudienceIds[] = $audienceId : null,
                Audience::ROLE => $audienceId !== null ? $audienceMap[$notificationId]['role_ids'][] = $audienceId : null,
                Audience::GROUP => $audienceId !== null ? $audienceMap[$notificationId]['group_ids'][] = $audienceId : null,
                Audience::BROADCAST => $audienceMap[$notificationId]['broadcast'] = true,
                default => null,
            };
            if ($audience->type() === Audience::USER && $audienceId !== null) {
                $audienceMap[$notificationId]['user_ids'][] = $audienceId;
            }
        }

        $userAudienceIds = array_values(array_unique($userAudienceIds));
        $audienceUsers = $userAudienceIds === []
            ? []
            : User::table()->whereIn('id', $userAudienceIds)->select('id', 'name', 'username')->get();
        $userAudienceMap = [];
        foreach ($audienceUsers as $audienceUser) {
            $userAudienceMap[(int) $audienceUser->getKey()] = [
                'id' => (int) $audienceUser->getKey(),
                'name' => (string) $audienceUser->getAttribute('name'),
                'username' => (string) $audienceUser->getAttribute('username'),
            ];
        }

        $rows = [];
        foreach ($items as $notification) {
            $content = Json::decode($notification->getAttribute('data', []));
            $id = (int) $notification->getKey();
            $audiences = $audienceMap[$id] ?? $this->emptyAudience();
            foreach ($audiences['user_ids'] as $userId) {
                if (isset($userAudienceMap[$userId])) {
                    $audiences['users'][] = $userAudienceMap[$userId];
                }
            }

            $sentAt = $notification->getAttribute('sent_at');
            $scheduledAt = $notification->getAttribute('scheduled_at');
            $expiresAt = $notification->getAttribute('expires_at');
            $state = $expiresAt !== null && (string) $expiresAt <= $now
                ? 'expired'
                : ($sentAt !== null ? 'sent' : ($scheduledAt !== null ? 'scheduled' : 'draft'));

            $raw = $receiverStats[$id] ?? ['total' => 0, 'read' => 0, 'dismissed' => 0];
            $stats = [
                'total' => $raw['total'],
                'read' => $raw['read'],
                'unread' => $raw['total'] - $raw['read'],
                'dismissed' => $raw['dismissed'],
                'rate' => $raw['total'] > 0 ? (int) round($raw['read'] / $raw['total'] * 100) : 0,
            ];

            $rows[] = [
                'id' => $notification->getAttribute('id'),
                'title' => $content['title'] ?? '(Sans titre)',
                'message' => $content['message'] ?? '',
                'url' => $content['url'] ?? '',
                'type' => $notification->getAttribute('type'),
                'creator_name' => $notification->getAttribute('creator_name') ?? 'Système',
                'created_at' => SupportDate::diffForHumans($notification->getAttribute('created_at')),
                'created_at_full' => $notification->getAttribute('created_at'),
                'scheduled_at' => $scheduledAt,
                'sent_at' => $sentAt,
                'expires_at' => $expiresAt,
                'state' => $state,
                'stats' => $stats,
                'audiences' => $audiences,
            ];
        }
        $pagination = [
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'total' => $paginated->total(),
            'per_page' => $paginated->perPage(),
        ];
        $overview = $this->overview($user);

        if ($request->isJson() || str_contains($request->header('Accept', '') ?? '', 'application/json')) {
            return $this->jsonResponse([
                'data' => $rows,
                'meta' => $pagination,
                'stats' => $overview,
                'success' => true,
            ]);
        }

        return $this->renderPage('dashboard.notification-management', [
            'notifications' => $rows,
            'filters' => [
                'q' => $search,
                'creator' => $creator,
                'status' => $status,
                'type' => $type,
                'audience' => $audienceType,
                'date_from' => $dateFrom ?? '',
                'date_to' => $dateTo ?? '',
                'sort' => $sort,
                'perPage' => $perPage,
            ],
            'pagination' => $pagination,
            'overview' => $overview,
            'activeNavTab' => 'notifications',
            'canCreate' => $canCreate,
            'canSend' => $canSend,
            'canManage' => $user->hasPermission('notifications.manage'),
            'canBroadcast' => $user->hasPermission('notifications.toAll'),
            'isSuperAdmin' => $user->isSuper(),
            'roles' => $canConfigureAudiences
                ? Role::table()->select('id', 'name', 'slug')->orderBy('name')->get()
                : [],
            'groups' => $canConfigureAudiences
                ? Group::table()->select('id', 'name')->orderBy('name')->limit(500)->get()
                : [],
            'breadcrumbs' => [['label' => 'Gestion des notifications']],
            'showHome' => true,
            'homeLabel' => false,
        ]);
    }
    public function receivers(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);

        $params = $request->only(['id', 'state', 'q', 'page', 'perPage']);
        // Vérifie aussi que la notification appartient à l'utilisateur (sauf super-admin).
        $notification = $this->findManagedNotification((string) ($params['id'] ?? ''), $user);

        $state = in_array(($params['state'] ?? 'all'), ['all', 'read', 'unread', 'dismissed'], true)
            ? (string) $params['state']
            : 'all';
        $search = mb_substr(trim((string) ($params['q'] ?? '')), 0, 100);
        $page = min(100000, max(1, (int) ($params['page'] ?? 1)));
        $perPage = in_array((int) ($params['perPage'] ?? 25), [10, 25, 50], true) ? (int) $params['perPage'] : 25;
        $notificationId = (int) $notification->getKey();

        $base = static fn() => NotificationReceiver::table('notification_receivers as nr')
            ->join('users as u', 'u.id', '=', 'nr.user_id')
            ->where('nr.notification_id', '=', $notificationId);

        $summary = [
            'total' => $base()->count(),
            'read' => $base()->whereNotNull('nr.read_at')->count(),
            'unread' => $base()->whereNull('nr.read_at')->whereNull('nr.deleted_at')->count(),
            'dismissed' => $base()->whereNotNull('nr.deleted_at')->count(),
        ];

        $query = $base()->select(
            'nr.id',
            'nr.user_id',
            'nr.read_at',
            'nr.deleted_at',
            'nr.created_at',
            'u.name as user_name',
            'u.username as user_username',
        );

        match ($state) {
            'read' => $query->whereNotNull('nr.read_at'),
            'unread' => $query->whereNull('nr.read_at')->whereNull('nr.deleted_at'),
            'dismissed' => $query->whereNotNull('nr.deleted_at'),
            default => null,
        };

        if ($search !== '') {
            $query->where(function ($filter) use ($search): void {
                $filter->where('u.name', 'LIKE', '%' . $search . '%')
                    ->orWhere('u.username', 'LIKE', '%' . $search . '%');
            });
        }

        $paginated = $query->orderBy('u.name')->paginate($page, $perPage);

        $rows = [];
        foreach ($paginated->items() as $receiver) {
            $rows[] = [
                'id' => (int) $receiver->getAttribute('id'),
                'user_id' => (int) $receiver->getAttribute('user_id'),
                'name' => (string) $receiver->getAttribute('user_name'),
                'username' => (string) $receiver->getAttribute('user_username'),
                'received_at' => $receiver->getAttribute('created_at'),
                'read_at' => $receiver->getAttribute('read_at'),
                'dismissed_at' => $receiver->getAttribute('deleted_at'),
            ];
        }

        return $this->jsonResponse([
            'success' => true,
            'data' => $rows,
            'summary' => $summary,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
            ],
        ]);
    }
    public function recipients(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->assertCanConfigure($user);
        $query = mb_substr(trim((string) ($request->only(['q'])['q'] ?? '')), 0, 100);

        if (mb_strlen($query) < 2) {
            return $this->jsonResponse(['data' => [], 'success' => true]);
        }

        $users = User::table()
            ->where('is_active', '=', 1)
            ->where(function ($filter) use ($query): void {
                $filter->where('name', 'LIKE', '%' . $query . '%')
                    ->orWhere('username', 'LIKE', '%' . $query . '%')
                    ->orWhere('email', 'LIKE', '%' . $query . '%');
            })
            ->select('id', 'name', 'username')
            ->orderBy('name')
            ->limit(20)
            ->get();

        return $this->jsonResponse([
            'data' => array_map(
                static fn(User $recipient): array => [
                    'id' => (int) $recipient->getKey(),
                    'name' => (string) $recipient->getAttribute('name'),
                    'username' => (string) $recipient->getAttribute('username'),
                ],
                $users
            ),
            'success' => true,
        ]);
    }

    public function save(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['id', 'action', 'title', 'message', 'type', 'url', 'scheduled_at', 'expires_at', 'user_ids', 'role_ids', 'group_ids', 'broadcast'],
                [

                    'action' => 'required|in:save,send',
                    'title' => 'required|string|max:150|no_html',
                    'message' => 'required|string|max:5000|no_html',
                    'type' => 'required|string|max:100|no_html',
                    'user_ids' => 'array',
                    'role_ids' => 'array',
                    'group_ids' => 'array',
                ]
            );

            $id = $body->has('id') ? $this->validatedId($body['id']) : null;
            $action = (string) $body['action'];

            if ($id === null) {
                $this->assertCanCreate($user);
            } else {
                $this->assertCanManage($user);
                if ($action === 'save') {
                    $this->assertCanCreate($user);
                }
            }

            if ($action === 'send') {
                $this->assertCanSend($user);
            }

            $notification = $id === null ? null : $this->findManagedNotification((string) $id, $user);
            $isSent = $notification !== null && $notification->getAttribute('sent_at') !== null;
            if ($isSent && $action === 'send') {
                throw new InvalidArgumentException('Une notification déjà envoyée ne peut plus être modifiée.');
            }

            $scheduledAt = $this->parseDate($body['scheduled_at'] ?? null, 'La date de programmation est invalide.');
            $expiresAt = $this->parseDate($body['expires_at'] ?? null, 'La date d’expiration est invalide.');
            $effectiveScheduledAt = $action === 'send'
                ? $scheduledAt
                : ($notification?->getAttribute('scheduled_at')
                    ? new DateTimeImmutable((string) $notification->getAttribute('scheduled_at'))
                    : null);
            if ($effectiveScheduledAt !== null && $expiresAt !== null && $expiresAt <= $effectiveScheduledAt) {
                throw new InvalidArgumentException('La date d’expiration doit être après la date de programmation.');
            }
            if ($action === 'send' && $expiresAt !== null && $expiresAt <= new DateTimeImmutable()) {
                throw new InvalidArgumentException('La date d’expiration doit être dans le futur.');
            }

            $audiences = $isSent ? [] : $this->makeAudiences($body, $user);
            if ($action === 'send' && $audiences === []) {
                throw new InvalidArgumentException('Sélectionnez au moins une audience avant l’envoi.');
            }

            $attributes = [
                'type' => trim((string) $body['type']),
                'data' => json_encode([
                    'title' => trim((string) $body['title']),
                    'message' => trim((string) $body['message']),
                    'url' => $this->validatedUrl($body['url'] ?? ''),
                ], JSON_THROW_ON_ERROR),
                'scheduled_at' => $action === 'send'
                    ? $scheduledAt?->format('Y-m-d H:i:s')
                    : ($notification?->getAttribute('scheduled_at')),
                'expires_at' => $expiresAt?->format('Y-m-d H:i:s'),
            ];

            Notification::table()->transactionOrThrow(function () use (&$notification, $attributes, $audiences, $user, $isSent,): void {
                if ($notification === null) {
                    $attributes['created_by'] = (int) $user->getKey();
                    $notification = Notification::create($attributes);
                } else {
                    $notification->update($attributes);
                    if (!$isSent) {
                        NotificationAudience::where('notification_id', '=', $notification->getKey())->delete();
                    }
                }

                if (!$isSent) {
                    NotificationAudience::createManyForNotification(
                        (int) $notification->getKey(),
                        $audiences
                    );
                }
            });

            if ($action === 'send' && ($scheduledAt === null || $scheduledAt <= new DateTimeImmutable())) {
                $notification->dispatch();
            }

            // if ($action === 'send') {
            //     $this->session->addFlash(
            //         'success',
            //         $scheduledAt !== null && $scheduledAt > new DateTimeImmutable()
            //         ? 'La notification a été programmée.'
            //         : 'La notification a été envoyée.'
            //     );
            // } else {
            //     $this->session->addFlash('success', 'La notification a été enregistrée comme brouillon.');
            // }

            if ($request->isJson()) {
                return $this->jsonResponse([
                    'success' => true,
                    'message' => $action === 'send'
                        ? ($scheduledAt !== null && $scheduledAt > new DateTimeImmutable()
                            ? 'La notification a été programmée.'
                            : 'La notification a été envoyée.')
                        : 'La notification a été enregistrée comme brouillon.',
                ]);
            }

            return $this->redirect('/dashboard/notifications', prefix: '');
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            if ($request->isJson()) {
                return $this->jsonResponse([
                    'success' => false,
                    'errors' => $exception instanceof InputErrorException
                        ? ($exception->getErrors() ?: $exception->getMessage())
                        : ($exception instanceof InvalidCredentianlsException
                            ? ($exception->getErrors() ?: $exception->getMessage())
                            : $exception->getMessage()),
                ], 422);
            }

            // $this->session->addFlash('error', $this->exceptionMessage($exception));

            return $this->redirect('/dashboard/notifications', prefix: '');
        }
    }

    public function delete(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->assertCanManage($user);
        $this->registerCsrf();

        try {
            $postData = $request->isJson() ? $request->json() : $request->all();
            $body = $this->validatePost(
                $postData,
                ['id', 'ids'],
                [

                    'id' => 'numeric|min:1',
                    'ids' => 'array|min:1|no_sql|no_html',
                ]
            );
            if (!isset($body['ids']) && !isset($body['id'])) {
                throw new InvalidArgumentException('Sélectionnez au moins une notification à supprimer.');
            }

            $rawIds = isset($body['ids']) ? $body['ids'] : [$body['id']];
            if (count($rawIds) > 100) {
                throw new InvalidArgumentException('Vous ne pouvez supprimer que 100 notifications à la fois.');
            }
            $notificationIds = [];
            foreach ($rawIds as $rawId) {
                if (
                    (!is_int($rawId) && (!is_string($rawId) || !ctype_digit($rawId)))
                    || (int) $rawId < 1
                ) {
                    throw new InvalidArgumentException('La sélection contient un identifiant invalide.');
                }
                $notificationIds[] = (int) $rawId;
            }
            $notificationIds = array_values(array_unique($notificationIds));

            $managedQuery = Notification::table()
                ->whereIn('id', $notificationIds)
                ->whereNull('deleted_at');
            if (!$user->isSuper()) {
                $managedQuery->where('created_by', '=', $user->getKey());
                $managedIds = array_map(
                    static fn(Notification $notification): int => (int) $notification->getKey(),
                    $managedQuery->get()
                );
                if (count($managedIds) !== count($notificationIds)) {
                    throw new NotFoundHttpException();
                }
            }

            Notification::table()->transactionOrThrow(function () use ($notificationIds, $user): void {
                NotificationReceiver::table()
                    ->whereIn('notification_id', $notificationIds)
                    ->forceDelete();
                NotificationAudience::table()
                    ->whereIn('notification_id', $notificationIds)
                    ->forceDelete();
                $query = Notification::table()
                    ->whereIn('id', $notificationIds)
                    ->whereNull('deleted_at');
                if (!$user->isSuper()) {
                    $query->where('created_by', '=', $user->getKey());
                }
                if ($query->forceDelete() !== count($notificationIds)) {
                    throw new InvalidArgumentException('Toutes les notifications sélectionnées n’ont pas pu être supprimées.');
                }
            });

            if ($request->isJson()) {
                return $this->jsonResponse([
                    'success' => true,
                    'message' => count($notificationIds) === 1
                        ? 'La notification et ses données associées ont été supprimées définitivement.'
                        : count($notificationIds) . ' notifications et leurs données associées ont été supprimées définitivement.',
                ]);
            }
            // $this->session->addFlash(
            //     'success',
            //     count($notificationIds) === 1
            //     ? 'La notification a été supprimée définitivement.'
            //     : count($notificationIds) . ' notifications ont été supprimées définitivement.'
            // );
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            if ($request->isJson()) {
                return $this->jsonResponse([
                    'success' => false,
                    'errors' => $exception instanceof InputErrorException
                        ? ($exception->getErrors() ?: $exception->getMessage())
                        : ($exception instanceof InvalidCredentianlsException
                            ? ($exception->getErrors() ?: $exception->getMessage())
                            : $exception->getMessage()),
                ], 422);
            }
            // $this->session->addFlash('error', $this->exceptionMessage($exception));
        }

        return $this->redirect('/dashboard/notifications', prefix: '');
    }
    /** @return array{user_ids: list<int>, role_ids: list<int>, group_ids: list<int>, broadcast: bool, users: list<array>} */
    private function emptyAudience(): array
    {
        return ['user_ids' => [], 'role_ids' => [], 'group_ids' => [], 'broadcast' => false, 'users' => []];
    }

    private function filterDate(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * Compteurs de lecture par notification (une seule requête pour la page).
     * Si votre query builder gère GROUP BY / COUNT conditionnel, remplacez la
     * boucle par un agrégat SQL : plus léger pour les broadcasts volumineux.
     *
     * @param list<int> $ids
     * @return array<int, array{total: int, read: int, dismissed: int}>
     */
    private function receiverStats(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $stats = [];
        $rows = NotificationReceiver::table()
            ->whereIn('notification_id', $ids)
            ->select('notification_id', 'read_at', 'deleted_at')
            ->get();
        foreach ($rows as $row) {
            $nid = (int) $row->getAttribute('notification_id');
            $stats[$nid] ??= ['total' => 0, 'read' => 0, 'dismissed' => 0];
            $stats[$nid]['total']++;
            if ($row->getAttribute('read_at') !== null) {
                $stats[$nid]['read']++;
            }
            if ($row->getAttribute('deleted_at') !== null) {
                $stats[$nid]['dismissed']++;
            }
        }

        return $stats;
    }

    /** @return array<string, int> */
    private function overview(User $user): array
    {
        $now = date('Y-m-d H:i:s');
        $base = static function () use ($user) {
            $q = Notification::table('notifications as n')->whereNull('n.deleted_at');
            if (!$user->isSuper()) {
                $q->where('n.created_by', '=', $user->getKey());
            }

            return $q;
        };

        return [
            'total' => $base()->count(),
            'draft' => $base()->whereNull('n.sent_at')->whereNull('n.scheduled_at')->count(),
            'scheduled' => $base()->whereNull('n.sent_at')->whereNotNull('n.scheduled_at')->count(),
            'sent' => $base()->whereNotNull('n.sent_at')->count(),
            'expired' => $base()->whereNotNull('n.expires_at')->where('n.expires_at', '<=', $now)->count(),
        ];
    }
    private function renderPage(string $contentName, array $data)
    {
        $user = $this->requireUser();
        $this->csrfManager = new CsrfTokenManager($this->session, 'csrf_token');
        $permissions = $user->effectivePermissions('string');

        return $this->factory->renderWithLayout('app', 'dashboard', array_merge([
            'title' => 'Gestion des notifications',
            'csrf_token' => $this->csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $permissions,
            'errors' => [],
            'content_name' => $contentName,
        ], $data));
    }

    /**
     * @param array<string, mixed>|\Core\Support\Data\Data $body
     * @return list<Audience>
     */
    private function makeAudiences(array|\Core\Support\Data\Data $body, User $user): array
    {
        $audiences = [];
        $userIds = $this->positiveIds($body['user_ids'] ?? []);
        $roleIds = $this->positiveIds($body['role_ids'] ?? []);
        $groupIds = $this->positiveIds($body['group_ids'] ?? []);

        if ($userIds !== []) {
            $existing = User::table()
                ->whereIn('id', $userIds)
                ->where('is_active', '=', 1)
                ->pluck('id');
            if (count($existing) !== count($userIds)) {
                throw new InvalidArgumentException('Un ou plusieurs utilisateurs sélectionnés sont introuvables ou inactifs.');
            }
            foreach ($userIds as $id) {
                $audiences[] = Audience::user($id);
            }
        }

        if ($roleIds !== []) {
            $existing = Role::table()->whereIn('id', $roleIds)->pluck('id');
            if (count($existing) !== count($roleIds)) {
                throw new InvalidArgumentException('Un ou plusieurs rôles sélectionnés sont introuvables.');
            }
            foreach ($roleIds as $id) {
                $audiences[] = Audience::role($id);
            }
        }

        if ($groupIds !== []) {
            $existing = Group::table()->whereIn('id', $groupIds)->pluck('id');
            if (count($existing) !== count($groupIds)) {
                throw new InvalidArgumentException('Un ou plusieurs groupes sélectionnés sont introuvables.');
            }
            foreach ($groupIds as $id) {
                $audiences[] = Audience::group($id);
            }
        }

        if (!empty($body['broadcast'])) {
            if (!$user->hasPermission('notifications.toAll')) {
                throw new InvalidArgumentException('Vous n’êtes pas autorisé à cibler tous les utilisateurs.');
            }
            $audiences[] = Audience::broadcast();
        }

        return $audiences;
    }

    /**
     * @return list<int>
     */
    private function positiveIds(mixed $values): array
    {
        if ($values === null || $values === '') {
            return [];
        }
        if (!is_array($values)) {
            throw new InvalidArgumentException('La sélection des audiences est invalide.');
        }

        $ids = [];
        foreach ($values as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw new InvalidArgumentException('La sélection des audiences est invalide.');
            }
            $ids[] = $id;
        }

        return array_values(array_unique($ids));
    }

    private function validatedId(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new InvalidArgumentException('La notification demandée est invalide.');
        }

        return $id;
    }

    private function parseDate(mixed $value, string $error): ?DateTimeImmutable
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', (string) $value);
        $parseErrors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($parseErrors !== false && ($parseErrors['warning_count'] > 0 || $parseErrors['error_count'] > 0))
        ) {
            throw new InvalidArgumentException($error);
        }

        return $date;
    }

    private function validatedUrl(mixed $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $url;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array(strtolower((string) $scheme), ['http', 'https'], true)) {
            throw new InvalidArgumentException('Le lien doit être une URL HTTP(S) complète ou un chemin interne.');
        }

        return $url;
    }

    private function exceptionMessage(
        InputErrorException|InvalidCredentianlsException|InvalidArgumentException $exception
    ): string {
        if ($exception instanceof InvalidArgumentException) {
            return $exception->getMessage();
        }

        $errors = $exception->getErrors();
        if (is_array($errors) && $errors !== []) {
            return implode(' ', array_map('strval', array_values($errors)));
        }

        return $exception->getMessage();
    }

    private function findManagedNotification(string $id, User $user): Notification
    {
        $query = Notification::where('id', '=', $this->validatedId($id))
            ->whereNull('deleted_at');

        if (!$user->isSuper()) {
            $query->where('created_by', '=', $user->getKey());
        }

        /** @var Notification|null $notification */
        $notification = $query->first();
        if ($notification === null) {
            throw new NotFoundHttpException();
        }

        return $notification;
    }

    private function assertCanView(User $user): void
    {
        if ($user->highestRoleLevel() < User::ADMIN_LEVEL) {
            throw new NotFoundHttpException();
        }

        if (
            !$user->hasPermission('notifications.create')
            && !$user->hasPermission('notifications.send')
            && !$user->hasPermission('notifications.manage')
        ) {
            throw new NotFoundHttpException();
        }
    }

    private function assertCanManage(User $user): void
    {
        if ($user->highestRoleLevel() < User::ADMIN_LEVEL || !$user->hasPermission('notifications.manage')) {
            throw new NotFoundHttpException();
        }
    }

    private function assertCanConfigure(User $user): void
    {
        if (!$this->canCreate($user) && !$this->canSend($user)) {
            throw new NotFoundHttpException();
        }
    }

    private function assertCanCreate(User $user): void
    {
        if (
            $user->highestRoleLevel() < User::ADMIN_LEVEL
            || !$user->hasPermission('notifications.manage')
            || !$user->hasPermission('notifications.create')
        ) {
            throw new NotFoundHttpException();
        }
    }

    private function assertCanSend(User $user): void
    {
        if (
            $user->highestRoleLevel() < User::ADMIN_LEVEL
            || !$user->hasPermission('notifications.manage')
            || !$user->hasPermission('notifications.send')
        ) {
            throw new NotFoundHttpException();
        }
    }

    private function canCreate(User $user): bool
    {
        return $user->highestRoleLevel() >= User::ADMIN_LEVEL
            && $user->hasPermission('notifications.manage')
            && $user->hasPermission('notifications.create');
    }

    private function canSend(User $user): bool
    {
        return $user->highestRoleLevel() >= User::ADMIN_LEVEL
            && $user->hasPermission('notifications.manage')
            && $user->hasPermission('notifications.send');
    }

    private function requireUser(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);

        if (!$user instanceof User || !$user->is_active()) {
            throw new NotFoundHttpException();
        }

        return $user;
    }

    private function registerCsrf(): void
    {
        $this->csrfManager = new CsrfTokenManager($this->session, 'csrf_token');
    }
}
