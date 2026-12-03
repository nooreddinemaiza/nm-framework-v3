<x-container :reduiceable="false" size="" class="my-1">
    <form action="{{ $formAction }}" method="post">
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
            <x-input name="name" :value="$oldData['name'] ??  ''" type="text" label="Nom et Prénom"
                placeholder="Maiza Nour-eddine" :required="true" :error="$errors['name'] ?? ''" />
            <x-input name="email" :value="$oldData['email'] ??  ''" type="email" label="Adresse e-mail"
                placeholder="nooreddinemiza@example.com" :required="true" :error="$errors['email'] ?? ''" />
            <x-input name="password" :value="$oldData['password'] ?? ''" type="password" label="Mot de passe"
                placeholder="********" :required="true" :error="$errors['password'] ?? ''" />
            <x-select label="Type d'utilisateur" name="type" :required="true" :defaultOption="$oldData['type'] ?? ''"
                parent_class=" " :error="!empty($errors['type']) ? $errors['type'][0] : ''"
                :options="$authorized_roles" />
            @if ($can_edit_user_groups && $group_management_groups)
            <x-select label="Ajouter à un groupe" name="group_id" :defaultOption="$oldData['group_id'] ?? ''"
                parent_class=" " :error="!empty($errors['group_id']) ? $errors['group_id'][0] : ''"
                :options="$group_management_groups" />
            @endif
        </div>
        <div class="card-actions">
            <x-button label="Enregistrer" type="submit" class="save" />
        </div>
    </form>
</x-container>