<?php


declare(strict_types=1);

namespace Core\Security\Authorization;

use Core\Database\Model;
use PDO;

final class RealtimeTicketManager extends Model
{
    /** @var array<int, array{pattern:string, rule_type:string, rule_config:?array}>|null */
    private ?array $rules = null;
    private int $rulesLoadedAt = 0;
    private const RULES_TTL = 30;   // secondes
    protected static string $table = 'room_members';

    public function __construct(
        private readonly \Core\Cache\CacheInterface $cache,
        // private readonly RoomAccessService $rooms,
    ) {
    }

    public function __invoke(string|int $userId, string $channel): bool
    {
        foreach ($this->getRules() as $rule) {
            if (!$this->matches($rule['pattern'], $channel, $matches)) {
                continue;
            }
            if ($this->applyRule($rule, $userId, $channel, $matches)) {
                return true;
            }
        }
        return false;   // refus par défaut
    }

    /** Charge les règles depuis la base, avec un cache court. */
    private function getRules(): array
    {
        $now = time();
        if ($this->rules !== null && $now - $this->rulesLoadedAt < self::RULES_TTL) {
            return $this->rules;
        }

        $cached = $this->cache->get('realtime_channel_rules');
        if (is_array($cached)) {
            $this->rules = $cached;
            $this->rulesLoadedAt = $now;
            return $this->rules;
        }
        
        $stmt = $this->pdo->query(
            'SELECT pattern, rule_type, rule_config
             FROM realtime_channel_rules
             WHERE enabled = 1
             ORDER BY priority ASC'
        );

        $rules = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rules[] = [
                'pattern' => $row['pattern'],
                'rule_type' => $row['rule_type'],
                'rule_config' => $row['rule_config'] ? json_decode($row['rule_config'], true) : null,
            ];
        }

        $this->cache->set('realtime_channel_rules', $rules, self::RULES_TTL);
        $this->rules = $rules;
        $this->rulesLoadedAt = $now;

        return $rules;
    }

    /** Convertit un pattern 'room.{id}' en regex et extrait les captures. */
    private function matches(string $pattern, string $channel, ?array &$matches): bool
    {
        $regex = '#^' . preg_replace(
            ['/\*/', '/\{(\w+)\}/'],
            ['.*', '(?P<$1>[^.]+)'],
            preg_quote($pattern, '#')
        ) . '$#';

        if (preg_match($regex, $channel, $m)) {
            $matches = $m;
            return true;
        }
        return false;
    }

    private function applyRule(array $rule, string|int $userId, string $channel, array $matches): bool
    {
        return match ($rule['rule_type']) {
            'public' => true,
            'self' => $channel === 'user.' . $userId,
            'role' => $this->rooms->userHasAnyRole($userId, $rule['rule_config']['roles'] ?? []),
            'room_member' => $this->rooms->userCanJoin($userId, (int) ($matches['id'] ?? 0)),
            'project_member' => $this->rooms->userCanAccessProject($userId, (int) ($matches['id'] ?? 0)),
            default => false,
        };
    }
}