<?php

declare(strict_types=1);

namespace App\Seeders;

use Core\Database\Seeder;

/**
 * Peuple les règles de canaux temps réel (Realtime).
 *
 * Chaque règle associe un pattern de canal à une action (`subscribe` ou
 * `publish`) et un effet (`allow` ou `deny`), avec un sujet (subject_type)
 * qui détermine comment la règle est évaluée :
 *   - `any`        : aucun contrôle supplémentaire
 *   - `param_user` : le sujet correspond au paramètre nommé `subject_param`
 *                    (ex : {user} dans le pattern doit correspondre à l'utilisateur courant)
 *   - `resolver`   : la résolution est déléguée à un resolver applicatif
 *                    (identifié par `subject_value`, ex : `room_member`)
 *   - `role`       : l'utilisateur doit posséder le rôle identifié par `subject_value`
 *
 * NOTE : les `name` et `pattern` ci-dessous sont considérés comme des
 * identifiants stables dans le code applicatif — à ne pas renommer une fois
 * en production sans migration de données associée.
 */
final class RealtimeChannelRuleSeeder extends Seeder
{
    public function run(): void
    {
        $now = date('Y-m-d H:i:s');

        $rules = [
            [
                'name' => 'Canal de notifications personnelles',
                'pattern' => 'notifications.{user}',
                'action' => 'subscribe',
                'effect' => 'allow',
                'subject_type' => 'param_user',
                'subject_value' => null,
                'subject_param' => 'user',
                'auto_subscribe' => 0,
                'enabled' => 1,
            ],
            [
                'name' => 'Notifications des groupes (membres)',
                'pattern' => 'notifications.group.{group_id}',
                'action' => 'subscribe',
                'effect' => 'allow',
                'subject_type' => 'resolver',
                'subject_value' => 'group_resolver',
                'subject_param' => 'group_id',
                'auto_subscribe' => 0,
                'enabled' => 1,
            ],
            [
                'name' => 'Notifications par rôle',
                'pattern' => 'notifications.role.{role_id}',
                'action' => 'subscribe',
                'effect' => 'allow',
                'subject_type' => 'resolver',
                'subject_value' => 'role_resolver',
                'subject_param' => 'group_id',
                'auto_subscribe' => 0,
                'enabled' => 1,
            ],
        ];

        foreach ($rules as $rule) {

            $this->table('realtime_channel_rules')->upsert(
                [
                    ...$rule,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
                ,
                ['id']
            );
        }
    }
}