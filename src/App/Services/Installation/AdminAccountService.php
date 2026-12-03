<?php

declare(strict_types=1);

namespace App\Services\Installation;

use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Security\Hasher;
use Core\Support\Data\Data;

/**
 * Responsabilité unique : gérer le compte administrateur créé pendant
 * l'installation (existence, création, vérification des identifiants,
 * suppression). Ne connaît rien à l'assistant d'installation ni à la
 * validation HTTP.
 */
final class AdminAccountService
{
    private const SUPER_ADMIN_SLUG = 'super-admin';

    public function __construct(private readonly Hasher $hasher) {}

    public function existingSuperAdminEmail(): ?string
    {
        $role = Role::getIdBySlug(self::SUPER_ADMIN_SLUG);
        if (!$role) {
            throw new FailedProcessingException('Les rôles sont introuvables');
        }

        $users = $role->usedBy();
        if (!$users)
            return null;
        return $users[0]->getAttribute('email');
    }

    /**
     * @param Data $data champs de l'utilisateur, déjà nettoyés du token CSRF
     * @throws FailedProcessingException si un admin existe déjà ou en cas de doublon
     */
    public function create(Data $data): ?User
    {
        $user = null;

        User::table()->transactionOrThrow(function () use ($data, &$user) {
            if ($this->existingSuperAdminEmail()) {
                throw new FailedProcessingException(errors: [
                    'had_admin' => "Un compte administrateur existe. Si vous avez créé ce compte lors d'une précédente tentative, vérifiez vos identifiants.",
                ]);
            }

            if (User::alreadyExists($data['email'], 'email')) {
                throw new FailedProcessingException(errors: ['email' => 'Adresse email existe déjà!']);
            }

            if (User::alreadyExists($data['username'], 'username')) {
                throw new FailedProcessingException(errors: ["username" => "Nom d'utilisateur existe déjà!"]);
            }

            $userData = $data->except(['confirm_password'])->toArray();
            $userData['password'] = $this->hasher->hash($data['password']);
            $userData['is_system'] = true;
            $user = User::make($userData);
            if (!$user->save()) {
                throw new FailedProcessingException('Impossible de créer le compte');
            }

            $role = Role::getIdBySlug(self::SUPER_ADMIN_SLUG);
            if (!$role->assignTo($user->id)) {
                throw new FailedProcessingException("Impossible d'assigner les rôles au compte!");
            }
        });

        return $user;
    }

    public function verifyCredentials(string $email, string $password): bool
    {
        $verified = false;

        User::table()->transactionOrThrow(function () use ($email, $password, &$verified) {
            $user = User::findByMail($email);
            if (!$user) {
                throw new FailedProcessingException('Compte introuvable!');
            }

            $verified = $this->hasher->verify($password, $user->getAttribute('password'));
        });

        return $verified;
    }

    public function clear(): void
    {
        User::table()->transactionOrThrow(function () {
            $role = Role::getIdBySlug(self::SUPER_ADMIN_SLUG);
            if (!$role) {
                throw new FailedProcessingException('Les rôles sont introuvables');
            }

            $users = $role->usedBy();
            if (!$users) {
                throw new FailedProcessingException('Aucun compte administrateur est trouvé!');
            }

            $deleted = true;
            foreach ($users as $user) {
                RoleUser::where('user_id', '=', $user->id)
                    ->where('role_id', '=', $role->id)
                    ->delete();
                $deleted &= $user->delete();
            }

            if (!$deleted) {
                throw new FailedProcessingException('Impossible de supprimer tous les comptes administrateurs! veuillez contactez votre administrateur système.');
            }
        });
    }
}
