<?php

declare(strict_types=1);

namespace Core\Http\Session;

/**
 * Abstraction du stockage persistant des sessions "gérables", découplée de
 * tout ORM concret. Implémentée côté App (voir UserSessionRememberMeStore,
 * qui s'appuie sur App\Models\UserSession), et injectée dans Session via
 * setRememberMeStore().
 *
 * Ce store sert deux usages qui partagent le même mécanisme :
 *
 *  1. "Remember me" classique : jeton posé dans un cookie longue durée,
 *     permettant de rouvrir une session après la fermeture du navigateur.
 *  2. Session gérable : à CHAQUE connexion (même sans "remember me"),
 *     Session::login() émet un jeton via issue() et le garde en session
 *     PHP (_auth.session_token). Il permet de lister (listForUser) et
 *     révoquer à distance (revoke / revokeAllForUser) une session en cours.
 *
 * Contrat de rotation (obligatoire pour la sécurité du remember-me) :
 *  - validate() vérifie un jeton sans le consommer, contrôle que le compte
 *    est toujours actif et que la session n'a pas été invalidée globalement,
 *    puis rafraîchit la dernière activité ;
 *  - rotate() invalide l'ancien jeton et en émet un nouveau pour le même
 *    utilisateur, de façon ATOMIQUE (deux requêtes parallèles ne peuvent pas
 *    toutes deux le consommer) — à appeler à CHAQUE usage réussi du cookie ;
 *  - si un jeton déjà tourné est présenté à nouveau, c'est un signal de vol
 *    probable : l'appelant doit appeler revokeIfReplayed(), qui retrouve le
 *    propriétaire DEPUIS LA BASE. L'identifiant utilisateur lu dans le cookie
 *    ne doit jamais servir à révoquer quoi que ce soit : il est contrôlé par
 *    le client.
 */
interface RememberMeStoreInterface
{
    /**
     * Crée un enregistrement de session et retourne son jeton en clair.
     *
     * @param bool $remember Détermine la durée de vie de l'enregistrement
     *   (longue si vrai, alignée sur une session normale sinon) et marque la
     *   session comme "remember me" — pas si le jeton doit être mis en cookie,
     *   ça reste décidé par l'appelant.
     */
    public function issue(int|string $userId, ?string $ip, ?string $userAgent, bool $remember = true): string;

    /**
     * Retourne l'ID utilisateur si le jeton est valide, sinon null.
     * "Valide" = session existante, non révoquée, non expirée, compte actif
     * et non déconnecté de force. Met à jour l'activité (throttlée) et l'IP.
     */
    public function validate(string $plainToken, ?string $ip = null): int|string|null;

    /** Invalide l'ancien jeton et en émet un nouveau. Null si l'ancien était invalide ou déjà consommé. */
    public function rotate(string $oldPlainToken): ?string;

    /** @param string $reason logout | user_revoked | admin | password_changed | account_deactivated | security */
    public function revoke(string $plainToken, string $reason = 'logout'): void;

    /**
     * Révoque toutes les sessions actives d'un utilisateur.
     *
     * @param mixed $exceptToken Jeton en clair de la session à épargner
     *   (typiquement la session courante), ou null pour tout révoquer.
     */
    public function revokeAllForUser(int|string $userId, mixed $exceptToken = null, string $reason = 'user_revoked'): void;

    /**
     * Détecte le rejeu d'un jeton déjà tourné. Si $plainToken appartient à une
     * session précédemment remplacée par rotate() (hors courte tolérance pour
     * deux requêtes simultanées), toutes les sessions de SON propriétaire (lu
     * en base) sont révoquées et true est retourné. Sinon (jeton inconnu,
     * expiré, ou course bénigne), ne révoque rien et retourne false.
     */
    public function revokeIfReplayed(string $plainToken): bool;

    /**
     * Sessions actives d'un utilisateur, pour affichage ("mes appareils
     * connectés"). Chaque entrée est marquée 'current' si elle correspond
     * à $currentToken.
     *
     * ATTENTION : 'id' contient l'identifiant OPAQUE (public_id) de la session,
     * jamais la clé primaire interne. C'est cette valeur que le front renvoie
     * pour révoquer / supprimer.
     *
     * @return list<array{
     *   id: string,
     *   ip_address: string|null,
     *   last_ip_address: string|null,
     *   user_agent: string|null,
     *   device_name: string|null,
     *   device_type: string|null,
     *   browser: string|null,
     *   platform: string|null,
     *   is_remembered: bool,
     *   created_at: string,
     *   last_activity_at: string,
     *   expires_at: string,
     *   current: bool,
     * }>
     */
    public function listForUser(int|string $userId, ?string $currentToken = null): array;
}