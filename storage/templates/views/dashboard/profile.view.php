@cdn('scripts','/dashboard/assets/scripts/main.js')
<?php

app()->viewFactory()->share('mail_enabled', $mail_enabled ?? false);
$attributes = [
    'class' => 'custom-tabs-class',
    'active' => $activeTab ?? 0,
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
?>
@foreach ($toasts as $toast)
<x-toast :messages="$toast['messages']" :variant="$toast['variant']" :duration="$toast['duration']"
    position="bottom-right" />
@endforeach
<x-tabs :attributes="$attributes">
    <x-slot:components label="Informations Personnelles" icon="<i class='fa-solid fa-address-card'></i>">
        <?php
        $value = 'false';
        if ($avatarModal ?? false)
            $value = 'true';
        $cardAttributes = ['x-data' => '{editting:false,openEdit:false,changeAvatar:' . $value . '}'];
        ?>
        @include("partials.dashboard.profile.personnal-infos", [
        'cardAttributes'=>$cardAttributes,
        'user'=>$user,
        'oldData' => $oldData ?? [],
        'errors' => $errors ?? [],
        'is_super' => $is_super ?? false,
        'admin_permissions'=>$admin_permissions,
        ])
    </x-slot:components>
    <x-slot:components label="Sécurité" icon="<i class='fa-solid fa-shield-halved'></i>" badgeClass="badge-danger"
        :badge="$user['two_factor_enabled'] && $user['email_verified_at'] ? '' : '!' ">
        @include("partials.dashboard.profile.security-tab", [
        'user'=>$user,
        'oldData' => $oldData ?? [],
        'errors' => $errors ?? [],
        'securityActiveTab' => $securityActiveTab ?? 0,
        'admin_permissions' => $admin_permissions,
        'is_super' => $is_super ?? false,
        ])
    </x-slot:components>
    <x-slot:components :passed="!in_array('account.activity_view',$admin_permissions)" label="Activités"
        icon="<i class='fa-solid fa-book-bookmark'></i>" tabBtnAction="$store.activities.open();">
        @include("partials.dashboard.profile.activiity-tab", [
        'user'=>$user,
        'admin_permissions' => $admin_permissions,
        'is_super' => $is_super ?? false,
        ])
    </x-slot:components>
</x-tabs>