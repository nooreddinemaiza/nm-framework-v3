<?php

declare(strict_types=1);

namespace Core\Realtime\Seeders;

use Core\Database\Seeder;
use Core\Realtime\Access\DatabaseRuleRepository;

/**
 * Seeds the realtime organizations and the channel subscriptions used by the app.
 *
 * Channel names and rule names are stable identifiers; keep them aligned with
 * the channel builders and resolvers used by the realtime service.
 */
final class RealtimeSeeder extends Seeder
{
    public function run(): void
    {
        $this->connection->transaction(function (): void {
            $now = date('Y-m-d H:i:s');
            $this->seedOrganizations($now);
            $this->seedChannelRules($now);
        });
    }

    private function seedOrganizations(string $now): void
    {
        $organizations = [
            [
                'slug' => 'notifications',
                'name' => 'Notifications',
                'description' => 'Canal temps réel pour les notifications',
                'status' => 'active',
                'is_system' => 1,
            ],
            [
                'slug' => 'conversations',
                'name' => 'Conversations',
                'description' => 'Canal temps réel pour les conversations',
                'status' => 'active',
                'is_system' => 1,
            ],
        ];

        foreach ($organizations as $organization) {
            $this->seedRecord(
                'realtime_organizations',
                ['slug' => $organization['slug']],
                array_diff_key($organization, ['slug' => true]),
                $now
            );
        }
    }

    private function seedChannelRules(string $now): void
    {
        $rules = [
            [
                'organization' => 'notifications',
                'name' => 'Notifications personnelles',
                'pattern' => 'notifications.{user}',
                'action' => 'subscribe',
                'effect' => 'allow',
                'subject_type' => 'param_user',
                'subject_value' => null,
                'subject_param' => 'user',
                'auto_subscribe' => 1,
            ],
            [
                'organization' => 'notifications',
                'name' => 'Notifications de groupe',
                'pattern' => 'notifications.group.{group_id}',
                'action' => 'subscribe',
                'effect' => 'allow',
                'subject_type' => 'resolver',
                'subject_value' => 'group_resolver',
                'subject_param' => 'group_id',
                'auto_subscribe' => 1,
            ],
            [
                'organization' => 'notifications',
                'name' => 'Notifications par rôles',
                'pattern' => 'notifications.role.{role_id}',
                'action' => 'subscribe',
                'effect' => 'allow',
                'subject_type' => 'resolver',
                'subject_value' => 'role_resolver',
                'subject_param' => 'role_id',
                'auto_subscribe' => 1,
            ],
            [
                'organization' => 'conversations',
                'name' => 'Conversations personnelle',
                'pattern' => 'messages.{user}',
                'action' => 'subscribe',
                'effect' => 'allow',
                'subject_type' => 'param_user',
                'subject_value' => null,
                'subject_param' => 'user',
                'auto_subscribe' => 1,
            ],
            [
                'organization' => 'conversations',
                'name' => 'Conversation de groupe',
                'pattern' => 'messages.group.{group_id}',
                'action' => 'subscribe',
                'effect' => 'allow',
                'subject_type' => 'resolver',
                'subject_value' => 'group_resolver',
                'subject_param' => 'group_id',
                'auto_subscribe' => 1,
            ],
        ];

        foreach ($rules as $rule) {
            $organizationSlug = $rule['organization'];
            unset($rule['organization']);

            $organization = $this->table('realtime_organizations')
                ->where('slug', '=', $organizationSlug)
                ->first();

            if (!is_array($organization) || !isset($organization['id'])) {
                throw new \RuntimeException("Realtime organization '{$organizationSlug}' was not seeded.");
            }

            $organizationId = (int) $organization['id'];
            $record = [
                ...$rule,
                'organization_id' => $organizationId,
                'enabled' => 1,
                'is_system' => 1,
            ];
            DatabaseRuleRepository::validateRow($record);

            $this->seedRecord(
                'realtime_channel_rules',
                ['organization_id' => $organizationId, 'name' => $record['name']],
                array_diff_key($record, ['name' => true, 'organization_id' => true]),
                $now
            );
        }
    }

    /**
     * Insert or update a seeded record, preserving its creation time and avoiding
     * needless updates. Duplicate legacy rows with the same stable identity are removed.
     *
     * @param array<string, int|string> $identity
     * @param array<string, int|string|null> $values
     */
    private function seedRecord(string $table, array $identity, array $values, string $now): void
    {
        $query = $this->table($table);
        foreach ($identity as $column => $value) {
            $query->where($column, '=', $value);
        }

        $rows = $query->orderBy('id', 'ASC')->get();
        $record = [...$identity, ...$values];

        if ($rows === []) {
            $this->table($table)->insert([
                ...$record,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return;
        }

        $existing = $rows[0];
        if (!is_array($existing) || !isset($existing['id'])) {
            throw new \RuntimeException("Unable to read seeded record identity from '{$table}'.");
        }

        $updates = [];
        foreach ($record as $column => $value) {
            if (!$this->sameValue($existing[$column] ?? null, $value)) {
                $updates[$column] = $value;
            }
        }

        if ($updates !== []) {
            $updates['updated_at'] = $now;
            $this->table($table)
                ->where('id', '=', (int) $existing['id'])
                ->update($updates);
        }

        if (count($rows) > 1) {
            $duplicateIds = array_map(
                static fn(array $row): int => (int) $row['id'],
                array_slice($rows, 1)
            );
            $this->table($table)->whereIn('id', $duplicateIds)->delete();
        }
    }

    private function sameValue(mixed $current, mixed $expected): bool
    {
        if ($current === null || $expected === null) {
            return $current === $expected;
        }

        return (string) $current === (string) $expected;
    }
}
