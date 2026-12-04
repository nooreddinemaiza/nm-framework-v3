@cdn('scripts','/dashboard/assets/scripts/users.js')
@cdn('scripts','/dashboard/assets/scripts/form.js')

<?php
$attributes = [
    'class' => 'custom-tabs-class',
    'active' => $activeTab ?? 0,
    'variant' => 'underline',
    'x-init' => '$store.users.filters.search = '
        . json_encode((string) ($initial_search ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)
        . '; if ($store.users.filters.search) $nextTick(() => $store.users.open())',
];
$toasts = [];
if (!empty($errors['credentials'])) {
    $toasts[] = [
        'messages' => [['message' => $errors['credentials']]],
        'variant' => 'danger',
        'duration' => 5000,
    ];
}

if (!empty($errors['warnings'])) {
    $toasts[] = [
        'messages' => [['message' => $errors['warnings']['message']]],
        'variant' => $errors['warnings']['variant'] ?? 'warning',
        'duration' => 5000,
    ];
}

if ($messages) {
    $toasts[] = [
        'messages' => [['message' => $messages[0]]],
        'variant' => $variant[0] ?? 'success',
        'duration' => 3000,
    ];
}
$include = "partials.dashboard.users.";
?>
@foreach ($toasts as $toast)
<x-toast :messages="$toast['messages']" :variant="$toast['variant']" :duration="$toast['duration']"
    position="bottom-right" />
@endforeach
<x-tabs :attributes="$attributes" sticky>
    <x-slot:components label="Gestion" icon="gear" tabBtnAction="$store.users.setSection('list');$store.users.open();">
        @include($include."users-manage-tab", [
        'user'=>$user,
        'permissions'=>$permissions,
        'reserved_permission_ids'=>$reserved_permission_ids,
        'single_admin_permission_ids'=>$single_admin_permission_ids,
        'admin_permissions'=>$admin_permissions,
        'authorized_roles' => $authorized_roles,
        'can_view_user_groups' => $can_view_user_groups,
        'public_registration_settings' => $public_registration_settings,
        'can_manage_public_registration_group' => $can_manage_public_registration_group,
        'can_manage_public_registration' => $can_manage_public_registration,
        'return_to' => 'users',
        'group_management_groups' => $group_management_groups,
        ])
    </x-slot:components>
    <x-slot:components :passed="!in_array('users.create',$admin_permissions)" label="Nouveau" icon="user">
        <?php
        $value = 'false';
        if ($avatarModal ?? false)
            $value = 'true';
        $cardAttributes = ['x-data' => '{editting:true,changeAvatar:' . $value . '}'];
        ?>
        @include($include."new-user-tab", [
        'cardAttributes'=>$cardAttributes,
        'oldData' => $oldData ?? [],
        'errors' => $errors ?? [],
        'formAction' => "/dashboard/users/add",
        'group_management_groups' => $group_management_groups,
        'can_edit_user_groups' => $can_edit_user_groups,
        'authorized_roles' => $authorized_roles,
        ])
    </x-slot:components>
    <x-slot:components :passed="!in_array('statistics.users',$admin_permissions)" label="Statistiques" icon="chart-bar"
        tabBtnAction="$store.users.setSection('stats');$store.users.loadStats()">
        @include($include."users-stats-tab")
    </x-slot:components>
</x-tabs>